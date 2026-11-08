<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Clubmanager\Services\InstrumentDocumentStorage;

if (PHP_SAPI === 'cli-server') {
    try {
        $service = new InstrumentDocumentStorage(1024);
        $key = $service->storeUpload($_FILES['document'] ?? []);
        $result = $service->read($key);
        $service->delete($key);
        header('Content-Type: application/json');
        echo json_encode(['key' => $key, 'content' => base64_encode($result['content']), 'mime' => $result['mime']], JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        http_response_code(400);
        echo $e->getMessage();
    }
    return;
}

$check = static function (bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};
$fails = static function (callable $fn, string $class) use ($check): void {
    try { $fn(); } catch (Throwable $e) {
        $check($e instanceof $class && $e->getMessage() !== '', 'Unerwarteter Fehler: ' . get_class($e));
        return;
    }
    throw new RuntimeException('Erwarteter Fehler fehlt.');
};
$service = new InstrumentDocumentStorage(10);
$fails(static fn() => new InstrumentDocumentStorage(0), InvalidArgumentException::class);
foreach (['', str_repeat('a', 11), "\xff", "a\0b"] as $text) {
    $fails(static fn() => $service->storeText($text), InvalidArgumentException::class);
}
$key = $service->storeText('Vertrag');
$other = $service->storeText('Vertrag');
try {
    $check($key !== $other && (bool) preg_match('/\A[a-f0-9]{64}\z/', $key), 'Zufällige Schlüssel ohne Dateiendung');
    $check($service->read($key) === ['content' => 'Vertrag', 'mime' => 'text/plain; charset=UTF-8'], 'Text lesen');
    foreach (['../' . $key, $key . '/', strtoupper($key), $key . '.txt', str_repeat('a', 63), str_repeat('a', 65)] as $bad) {
        $fails(static fn() => $service->read($bad), InvalidArgumentException::class);
        $fails(static fn() => $service->delete($bad), InvalidArgumentException::class);
    }
    $fails(static fn() => $service->storeUpload(['error' => UPLOAD_ERR_NO_FILE]), RuntimeException::class);
    $fails(static fn() => $service->storeUpload(['error' => UPLOAD_ERR_INI_SIZE]), RuntimeException::class);
    $fails(static fn() => $service->storeUpload(['error' => UPLOAD_ERR_OK, 'tmp_name' => __FILE__]), InvalidArgumentException::class);
} finally {
    $service->delete($key);
    $service->delete($other);
}
$fails(static fn() => $service->read($key), RuntimeException::class);
$fails(static fn() => $service->delete($key), RuntimeException::class);
$linkKey = bin2hex(random_bytes(32));
$link = __DIR__ . '/../storage/instrument-documents/' . $linkKey;
$check(symlink(__FILE__, $link), 'Test-Symlink konnte nicht erstellt werden');
try {
    $fails(static fn() => $service->read($linkKey), RuntimeException::class);
    $fails(static fn() => $service->delete($linkKey), RuntimeException::class);
} finally {
    unlink($link);
}

$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($socket === false) { throw new RuntimeException('Testserver-Port nicht verfügbar.'); }
$address = stream_socket_get_name($socket, false);
fclose($socket);
$server = proc_open([PHP_BINARY, '-S', $address, __FILE__], [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a']], $pipes, dirname(__DIR__));
if (!is_resource($server)) { throw new RuntimeException('Testserver konnte nicht gestartet werden.'); }
fclose($pipes[0]);
try {
    $ready = false;
    for ($i = 0; $i < 50; $i++) {
        $connection = @stream_socket_client('tcp://' . $address, $errno, $errstr, 0.1);
        if ($connection !== false) { fclose($connection); $ready = true; break; }
        usleep(20000);
    }
    $check($ready, 'Testserver nicht erreichbar');
    $upload = static function (string $content, string $name) use ($address): array {
        $boundary = 'test' . bin2hex(random_bytes(8));
        $body = "--$boundary\r\nContent-Disposition: form-data; name=\"document\"; filename=\"$name\"\r\nContent-Type: application/pdf\r\n\r\n" . $content . "\r\n--$boundary--\r\n";
        $context = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: multipart/form-data; boundary=$boundary\r\n", 'content' => $body, 'ignore_errors' => true]]);
        $result = file_get_contents('http://' . $address . '/', false, $context);
        return [$http_response_header[0] ?? '', $result];
    };
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a5kAAAAASUVORK5CYII=', true);
    foreach ([['%PDF-1.4\n%%EOF', 'test.png', 'application/pdf'], [$png, 'test.pdf', 'image/png']] as [$content, $name, $mime]) {
        [$status, $response] = $upload($content, $name);
        $check(str_contains($status, '200'), 'Gültiger Upload abgelehnt: ' . $response);
        $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        $check((bool) preg_match('/\A[a-f0-9]{64}\z/', $data['key']), 'Upload-Schlüssel ohne Dateiendung');
        $check($data['mime'] === $mime && base64_decode($data['content']) === $content, 'Uploadinhalt oder MIME falsch');
    }
    foreach ([['not a PDF', 'test.pdf'], ['', 'empty.pdf'], [str_repeat('x', 1025), 'large.pdf']] as [$content, $name]) {
        [$status] = $upload($content, $name);
        $check(str_contains($status, '400'), 'Ungültiger Upload akzeptiert');
    }
} finally {
    proc_terminate($server);
    proc_close($server);
}
echo "Instrument document storage tests passed.\n";