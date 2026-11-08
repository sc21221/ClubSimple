<?php

declare(strict_types=1);

namespace Clubmanager\Repositories;

use Clubmanager\Core\Database;
use InvalidArgumentException;

class InstrumentRepository
{
    /** @return array<int, array<string, mixed>> */
    public function getAll(): array
    {
        return Database::fetchAll('SELECT * FROM `instruments` ORDER BY `name`, `id`');
    }

    public function findById(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM `instruments` WHERE `id` = ?', [$id]);
    }

    /** @return array<int, array<string, mixed>> */
    public function getForMember(int $memberId): array
    {
        return Database::fetchAll('SELECT * FROM `instruments` WHERE `member_id` = ? ORDER BY `name`, `id`', [$memberId]);
    }

    public function create(array $data): int
    {
        Database::execute('INSERT INTO `instruments` (`name`, `serial_number`, `manufacture_year`, `condition`, `ownership_type`, `member_id`) VALUES (?, ?, ?, ?, ?, ?)', [
            $data['name'], $data['serial_number'] ?? null, $data['manufacture_year'] ?? null,
            $data['condition'] ?? null, $data['ownership_type'], $data['member_id'] ?? null,
        ]);
        return (int) Database::lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        return Database::execute('UPDATE `instruments` SET `name` = ?, `serial_number` = ?, `manufacture_year` = ?, `condition` = ?, `ownership_type` = ?, `member_id` = ? WHERE `id` = ?', [
            $data['name'], $data['serial_number'] ?? null, $data['manufacture_year'] ?? null,
            $data['condition'] ?? null, $data['ownership_type'], $data['member_id'] ?? null, $id,
        ]) > 0;
    }

    public function delete(int $id): bool
    {
        return Database::execute('DELETE FROM `instruments` WHERE `id` = ? AND NOT EXISTS (SELECT 1 FROM `instrument_documents` WHERE `instrument_id` = ?)', [$id, $id]) === 1;
    }

    /** @return array<int, array<string, mixed>> */
    public function getDocuments(int $instrumentId): array
    {
        return Database::fetchAll('SELECT * FROM `instrument_documents` WHERE `instrument_id` = ? ORDER BY `document_date`, `id`', [$instrumentId]);
    }

    public function addDocument(int $instrumentId, array $data): int
    {
        $file = $this->fileMetadata($data);
        Database::execute('INSERT INTO `instrument_documents` (`instrument_id`, `type`, `title`, `document_date`, `description`, `storage_key`, `file_name`, `mime_type`, `file_size`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $instrumentId, $data['type'], $data['title'], $data['document_date'] ?? null,
            $data['description'] ?? null, ...$file,
        ]);
        return (int) Database::lastInsertId();
    }

    public function updateDocument(int $instrumentId, int $documentId, array $data): bool
    {
        $file = $this->fileMetadata($data);
        return Database::execute('UPDATE `instrument_documents` SET `type` = ?, `title` = ?, `document_date` = ?, `description` = ?, `storage_key` = ?, `file_name` = ?, `mime_type` = ?, `file_size` = ? WHERE `instrument_id` = ? AND `id` = ?', [
            $data['type'], $data['title'], $data['document_date'] ?? null, $data['description'] ?? null,
            ...$file, $instrumentId, $documentId,
        ]) > 0;
    }

    private function fileMetadata(array $data): array
    {
        $key = $data['storage_key'] ?? null;
        $name = $data['file_name'] ?? null;
        $mime = $data['mime_type'] ?? null;
        $size = $data['file_size'] ?? null;
        if ($key === null && $name === null && $mime === null && $size === null) {
            return [null, null, null, null];
        }
        if (!is_string($key) || !preg_match('/\A[a-f0-9]{64}\z/', $key)
            || !is_string($name) || $name === '' || mb_strlen($name) > 255
            || !is_string($mime) || $mime === '' || mb_strlen($mime) > 255
            || !is_int($size) || $size < 0) {
            throw new InvalidArgumentException('Invalid document file metadata');
        }
        return [$key, $name, $mime, $size];
    }

    public function deleteDocument(int $instrumentId, int $documentId): bool
    {
        return Database::execute('DELETE FROM `instrument_documents` WHERE `instrument_id` = ? AND `id` = ?', [$instrumentId, $documentId]) === 1;
    }
}