<?php

declare(strict_types=1);

namespace Clubmanager\Services;

use InvalidArgumentException;
use RuntimeException;

/**
 * Private Dateiablage; die Autorisierung des aufrufenden Benutzers liegt beim Aufrufer.
 *
 * storeText() und storeUpload() liefern einen geheimen, zufälligen Schlüssel zurück.
 * read() liefert ['content' => string, 'mime' => string], delete() löscht die Datei.
 * Das Limit gilt in Bytes für Text und Uploads. Uploads müssen echte PHP-Uploads sein;
 * Dateiname und vom Browser gemeldeter MIME-Typ werden nicht verwendet.
 * Alle Methoden werfen bei ungültigen Eingaben oder Speicherfehlern Ausnahmen.
 */
final class InstrumentDocumentStorage
{
    private const DEFAULT_LIMIT = 10485760;
    private string $directory;

    public function __construct(private readonly int $maxBytes = self::DEFAULT_LIMIT)
    {
        if ($maxBytes < 1 || $maxBytes === PHP_INT_MAX) {
            throw new InvalidArgumentException('Das Größenlimit muss positiv und kleiner als PHP_INT_MAX sein.');
        }
        $this->directory = dirname(__DIR__, 2) . '/storage/instrument-documents';
    }

    public function storeText(string $text): string
    {
        if ($text === '' || strlen($text) > $this->maxBytes || !preg_match('//u', $text) || str_contains($text, "\0")) {
            throw new InvalidArgumentException('Der Text muss gültiges UTF-8 enthalten und innerhalb des Größenlimits liegen.');
        }
        return $this->store($text);
    }

    /** @param array<string, mixed> $upload Ein einzelner Eintrag aus $_FILES. */
    public function storeUpload(array $upload): string
    {
        $error = $upload['error'] ?? null;
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException(match ($error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Die hochgeladene Datei überschreitet das Größenlimit.',
                UPLOAD_ERR_NO_FILE => 'Es wurde keine Datei hochgeladen.',
                default => 'Der Upload ist fehlgeschlagen.',
            });
        }
        $path = $upload['tmp_name'] ?? null;
        if (!is_string($path) || !is_uploaded_file($path)) {
            throw new InvalidArgumentException('Ungültiger PHP-Upload.');
        }
        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Die hochgeladene Datei kann nicht gelesen werden.');
        }
        try {
            $content = stream_get_contents($stream, $this->maxBytes + 1);
        } finally {
            fclose($stream);
        }
        if ($content === false) {
            throw new RuntimeException('Die hochgeladene Datei kann nicht gelesen werden.');
        }
        if ($content === '' || strlen($content) > $this->maxBytes) {
            throw new InvalidArgumentException('Die Datei ist leer oder überschreitet das Größenlimit.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($content);
        if (!$this->isAllowedUpload($content, $mime)) {
            throw new InvalidArgumentException('Nur PDF-, JPEG- und PNG-Dateien sind erlaubt.');
        }
        return $this->store($content);
    }

    /** @return array{content: string, mime: string} */
    public function read(string $key): array
    {
        $path = $this->path($key);
        if (is_link($path) || !is_file($path)) {
            throw new RuntimeException('Das Dokument wurde nicht gefunden.');
        }
        $content = @file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Das Dokument kann nicht gelesen werden.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($content);
        if ($this->isAllowedUpload($content, $mime)) {
            return ['content' => $content, 'mime' => $mime];
        }
        if ($content !== '' && preg_match('//u', $content) && !str_contains($content, "\0")) {
            return ['content' => $content, 'mime' => 'text/plain; charset=UTF-8'];
        }
        throw new RuntimeException('Der Dokumentinhalt ist ungültig.');
    }

    public function delete(string $key): void
    {
        $path = $this->path($key);
        if (is_link($path) || !is_file($path)) {
            throw new RuntimeException('Das Dokument wurde nicht gefunden.');
        }
        if (!@unlink($path)) {
            throw new RuntimeException('Das Dokument kann nicht gelöscht werden.');
        }
    }

    private function isAllowedUpload(string $content, string|false $mime): bool
    {
        return ($mime === 'application/pdf' && str_starts_with($content, '%PDF-'))
            || (in_array($mime, ['image/jpeg', 'image/png'], true) && @getimagesizefromstring($content) !== false);
    }

    private function store(string $content): string
    {
        $this->ensureDirectory();
        $key = bin2hex(random_bytes(32));
        $path = $this->directory . '/' . $key;
        $handle = @fopen($path, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Das Dokument kann nicht gespeichert werden.');
        }
        try {
            if (!@chmod($path, 0600) || fwrite($handle, $content) !== strlen($content) || !fflush($handle)) {
                throw new RuntimeException('Das Dokument kann nicht gespeichert werden.');
            }
        } catch (\Throwable $e) {
            fclose($handle);
            @unlink($path);
            throw $e;
        }
        fclose($handle);
        return $key;
    }

    private function path(string $key): string
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $key)) {
            throw new InvalidArgumentException('Ungültiger Dokumentenschlüssel.');
        }
        $this->ensureDirectory();
        return $this->directory . '/' . $key;
    }

    private function ensureDirectory(): void
    {
        $storage = dirname(__DIR__, 2) . '/storage';
        if (is_link($storage) || is_link($this->directory)) {
            throw new RuntimeException('Das Speicherverzeichnis ist ungültig.');
        }
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700) && !is_dir($this->directory)) {
            throw new RuntimeException('Das Speicherverzeichnis kann nicht erstellt werden.');
        }
        if (!is_dir($this->directory) || !@chmod($this->directory, 0700)) {
            throw new RuntimeException('Das Speicherverzeichnis ist nicht verfügbar.');
        }
    }
}