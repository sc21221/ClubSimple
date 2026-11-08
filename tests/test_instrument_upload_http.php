<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/mariadb.php';

use Clubmanager\Core\Database;
use Clubmanager\Core\Logger;
use Clubmanager\Core\Session;
use Clubmanager\Database\DatabaseInitializer;

if (PHP_SAPI === 'cli-server') {
    $db = connectTestDatabase(getenv('TEST_HTTP_DB_NAME') ?: '');
    useTestDatabase($db);
    session_save_path(dirname(__DIR__) . '/storage');
    Session::start();
    $_SESSION = ['_csrf_token' => 'valid-token'];
    if (($_SERVER['HTTP_X_TEST_AUTH'] ?? '') === 'yes') {
        $_SESSION['user_id'] = (int) $db->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
    }
    require __DIR__ . '/../public/index.php';
    return;
}

$check = static function (bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};
$root = __DIR__ . '/.instrument-http-' . bin2hex(random_bytes(12));
if (!mkdir($root, 0700)) { throw new RuntimeException('Testverzeichnis konnte nicht erstellt werden.'); }
$server = null;
try {
    foreach (['src', 'database', 'config', 'views', 'lang', 'public', 'vendor'] as $directory) {
        $source = dirname(__DIR__) . '/' . $directory;
        mkdir($root . '/' . $directory, 0700);
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $item) {
            if ($item->isLink()) { throw new RuntimeException('Symlink in Testquelle: ' . $item->getPathname()); }
            $target = $root . '/' . $directory . '/' . $iterator->getSubPathName();
            if ($item->isDir()) { mkdir($target, 0700); } else { copy($item->getPathname(), $target); }
        }
    }
    mkdir($root . '/tests', 0700);
    mkdir($root . '/storage', 0700);
    copy(__FILE__, $root . '/tests/test_instrument_upload_http.php');
    copy(__DIR__ . '/mariadb.php', $root . '/tests/mariadb.php');
    $db = testDatabase();
    putenv('TEST_HTTP_DB_NAME=' . $db->query('SELECT DATABASE()')->fetchColumn());
    Logger::init($root . '/storage/test.log');
    DatabaseInitializer::initialize($db);
    $db->exec("INSERT INTO instruments (id, name, ownership_type) VALUES (101, 'Testinstrument', 'club')");
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($socket === false) { throw new RuntimeException('Kein Testserver-Port verfügbar.'); }
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    putenv('LOG_PATH=storage/logs/test.log');
    $server = proc_open([PHP_BINARY, '-S', $address, $root . '/tests/test_instrument_upload_http.php'], [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a']], $pipes, $root);
    if (!is_resource($server)) { throw new RuntimeException('Testserver konnte nicht gestartet werden.'); }
    fclose($pipes[0]);
    $ready = false;
    for ($i = 0; $i < 100; $i++) {
        $connection = @stream_socket_client('tcp://' . $address, $errno, $errstr, 0.1);
        if ($connection !== false) { fclose($connection); $ready = true; break; }
        usleep(20000);
    }
    $check($ready, 'Testserver nicht erreichbar');
    $request = static function (string $method, string $path, string $body = '', string $contentType = '', bool $auth = true) use ($address): array {
        $headers = "X-Test-Auth: " . ($auth ? 'yes' : 'no') . "\r\n";
        if ($contentType !== '') { $headers .= "Content-Type: $contentType\r\n"; }
        $context = stream_context_create(['http' => ['method' => $method, 'header' => $headers, 'content' => $body, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10]]);
        $response = file_get_contents('http://' . $address . $path, false, $context);
        if ($response === false) { throw new RuntimeException('HTTP-Anfrage fehlgeschlagen: ' . $path); }
        return [(int) explode(' ', $http_response_header[0])[1], $response, $http_response_header];
    };
    $upload = static function (string $content, ?string $token) use ($request): array {
        $boundary = 'test' . bin2hex(random_bytes(12));
        $fields = ['type' => 'insurance', 'title' => 'Police', 'document_date' => '2024-01-02', 'description' => 'HTTP-Test'];
        if ($token !== null) { $fields['_csrf_token'] = $token; }
        $body = '';
        foreach ($fields as $name => $value) { $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n"; }
        $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"file\"; filename=\"test.pdf\"\r\nContent-Type: application/pdf\r\n\r\n$content\r\n--$boundary--\r\n";
        return $request('POST', '/instruments/101/documents', $body, 'multipart/form-data; boundary=' . $boundary);
    };
    $pdf = "%PDF-1.4\n%%EOF\n";
    foreach ([['kein PDF', 'valid-token'], ['', 'valid-token'], [$pdf, 'wrong-token'], [$pdf, null]] as [$content, $token]) {
        [$status] = $upload($content, $token);
        $check($status < 500 && $status !== 404, 'Ungültiger Upload: Handler nicht erreichbar');
        $check((int) $db->query('SELECT COUNT(*) FROM instrument_documents')->fetchColumn() === 0, 'Ungültiger Upload darf keinen Datensatz erzeugen');
        $files = glob($root . '/storage/instrument-documents/*');
        $check($files === [] || $files === false, 'Ungültiger Upload darf keine Datei hinterlassen');
    }
    [$status] = $upload($pdf, 'valid-token');
    $row = $db->query('SELECT * FROM instrument_documents')->fetch(PDO::FETCH_ASSOC);
    $check($status >= 200 && $status < 400 && is_array($row), 'Gültiger Upload muss gespeichert werden');
    $check($row['type'] === 'insurance' && $row['title'] === 'Police' && $row['file_name'] === 'test.pdf' && $row['mime_type'] === 'application/pdf' && (int) $row['file_size'] === strlen($pdf), 'Upload-Metadaten falsch');
    $path = $root . '/storage/instrument-documents/' . $row['storage_key'];
    $check(is_file($path) && file_get_contents($path) === $pdf, 'Upload-Datei nicht dauerhaft gespeichert');
    $url = '/instruments/101/documents/' . (int) $row['id'];
    [$status, $content, $headers] = $request('GET', $url . '/download');
    $check($status === 200 && $content === $pdf && in_array('Content-Type: application/pdf', $headers, true), 'Authentifizierter Download muss Originalinhalt und MIME liefern');
    $check((bool) array_filter($headers, static fn($header) => str_starts_with($header, 'Content-Disposition: attachment;')), 'Download muss attachment verwenden');
    [$status, $content, $headers] = $request('GET', $url . '/preview');
    $check($status === 200 && $content === $pdf && in_array('Content-Type: application/pdf', $headers, true), 'Vorschau muss Originalinhalt und MIME liefern');
    $check((bool) array_filter($headers, static fn($header) => str_starts_with($header, 'Content-Disposition: inline;')), 'Vorschau muss inline verwenden');
    $check(in_array('X-Content-Type-Options: nosniff', $headers, true), 'Vorschau muss MIME-Sniffing verhindern');
    [$status, $content] = $request('GET', $url . '/preview', '', '', false);
    $check(in_array($status, [302, 303, 401, 403], true) && $content !== $pdf, 'Anonyme Vorschau muss abgelehnt werden');
    [$status] = $request('GET', '/instruments/999/documents/' . (int) $row['id'] . '/preview');
    $check($status === 404, 'Vorschau fremder Dokumente muss abgelehnt werden');
    [$status, $content] = $request('GET', '/instruments/101');
    $check($status === 200 && str_contains($content, $url . '/preview') && str_contains($content, 'target="_blank"') && str_contains($content, $url . '/download'), 'Detailansicht muss Vorschau und Download anbieten');
    [$status, $content] = $request('GET', $url . '/download', '', '', false);
    $check(in_array($status, [302, 303, 401, 403], true) && $content !== $pdf, 'Anonymer Download muss abgelehnt werden');
    [$status] = $request('POST', $url . '/delete', '_csrf_token=wrong-token', 'application/x-www-form-urlencoded');
    $check($status < 500 && (int) $db->query('SELECT COUNT(*) FROM instrument_documents')->fetchColumn() === 1 && is_file($path), 'Löschung mit ungültigem CSRF darf nichts verändern');
    [$status] = $request('POST', $url . '/delete', '_csrf_token=valid-token', 'application/x-www-form-urlencoded');
    $check($status >= 200 && $status < 400 && (int) $db->query('SELECT COUNT(*) FROM instrument_documents')->fetchColumn() === 0 && !file_exists($path), 'Löschung muss Datensatz und Datei entfernen');
    [$status] = $request('GET', $url . '/download');
    $check($status === 404, 'Gelöschtes Dokument darf nicht heruntergeladen werden');
    echo "Instrument HTTP upload tests passed.\n";
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) {
        if ($item->isDir() && !$item->isLink()) { rmdir($item->getPathname()); } else { unlink($item->getPathname()); }
    }
    rmdir($root);
}