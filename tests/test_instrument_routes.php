<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/mariadb.php';

use Clubmanager\Core\Database;
use Clubmanager\Core\Session;
use Clubmanager\Database\DatabaseInitializer;

if (($argv[1] ?? '') === '--request') {
    $input = json_decode(base64_decode($argv[2]), true, 512, JSON_THROW_ON_ERROR);
    $db = testDatabase();
    DatabaseInitializer::initialize($db);
    useTestDatabase($db);
    $memberId = (int) $db->query('SELECT id FROM members ORDER BY id LIMIT 1')->fetchColumn();
    $userId = (int) $db->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
    $db->exec("INSERT INTO instruments (id, name, serial_number, manufacture_year, `condition`, ownership_type, member_id) VALUES (101, 'Trompete', 'S-101', 1995, 'Gut', 'club', $memberId), (102, 'Horn', 'S-102', 2000, 'Alt', 'loan', NULL)");
    $db->exec("INSERT INTO instruments (id, name, ownership_type) VALUES (103, 'Flöte', 'club')");
    $db->exec("INSERT INTO instrument_documents (id, instrument_id, type, title, document_date, description) VALUES (201, 101, 'insurance', 'Police', '2024-01-02', 'Versichert'), (202, 102, 'repair', 'Fremder Nachweis', '2024-02-03', 'Reparatur')");
    session_set_save_handler(new class implements SessionHandlerInterface {
        public function open(string $path, string $name): bool { return true; }
        public function close(): bool { return true; }
        public function read(string $id): string { return ''; }
        public function write(string $id, string $data): bool { return true; }
        public function destroy(string $id): bool { return true; }
        public function gc(int $max_lifetime): int|false { return 0; }
    });
    Session::start();
    $_SESSION = ['_csrf_token' => 'valid-token'];
    if ($input['authenticated']) { $_SESSION['user_id'] = $userId; }
    $_SERVER['REQUEST_METHOD'] = $input['method'];
    $_SERVER['REQUEST_URI'] = $input['path'];
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['HTTP_REFERER'] = '/instruments/101';
    $_POST = $input['post'];
    $_GET = [];
    $_FILES = [];
    putenv('LOG_LEVEL=fatal');
    ob_start();
    register_shutdown_function(static function () use ($db, $memberId): void {
        while (ob_get_level() > 1) { ob_end_flush(); }
        $body = ob_get_clean();
        echo json_encode(['status' => http_response_code() ?: 200, 'body' => $body, 'member_id' => $memberId,
            'instruments' => $db->query('SELECT * FROM instruments ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
            'documents' => $db->query('SELECT * FROM instrument_documents ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)]);
    });
    require __DIR__ . '/../public/index.php';
    exit;
}

$failures = [];
$check = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) { $failures[] = $message; }
};
$request = static function (string $method, string $path, bool $authenticated = true, array $post = []): array {
    $payload = base64_encode(json_encode(compact('method', 'path', 'authenticated', 'post'), JSON_THROW_ON_ERROR));
    $process = proc_open([PHP_BINARY, __FILE__, '--request', $payload], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) { throw new RuntimeException('Request process could not be started'); }
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    $result = json_decode($output, true);
    if ($exit !== 0 || !is_array($result)) { throw new RuntimeException("Request failed: $errors $output"); }
    return $result;
};
$baseline = $request('GET', '/instruments');
$memberId = $baseline['member_id'];
$valid = ['_csrf_token' => 'valid-token', 'name' => 'Klarinette', 'serial_number' => 'S-NEW', 'manufacture_year' => '1985', 'condition' => 'Gepflegt', 'ownership_type' => 'loan', 'member_id' => (string) $memberId];
$doc = ['_csrf_token' => 'valid-token', 'type' => 'repair', 'title' => 'Ventil', 'document_date' => '2024-02-29', 'description' => 'Erneuert'];
$unchanged = static function (array $result, string $label) use ($baseline, $check): void {
    $check($result['status'] < 500 && $result['status'] !== 404, "$label: handler must respond without server error or missing route");
    $check($result['instruments'] === $baseline['instruments'] && $result['documents'] === $baseline['documents'], "$label: data must remain unchanged");
};

foreach (['/instruments' => 'Trompete', '/instruments/create' => 'name', '/instruments/101' => 'Trompete', '/instruments/101/edit' => 'S-101'] as $path => $content) {
    $result = $request('GET', $path);
    $check($result['status'] === 200 && str_contains($result['body'], $content), "GET $path must render expected content");
}
foreach (['/instruments/create' => '/instruments', '/instruments/101/edit' => '/instruments/101/update'] as $path => $action) {
    $form = $request('GET', $path);
    $check((bool) preg_match('~<form\b(?=[^>]*\baction=["\']' . preg_quote($action, '~') . '["\'])(?=[^>]*\bmethod=["\']post["\'])[^>]*>(.*?)</form>~is', $form['body'], $match), "$path must contain its POST form");
    foreach (['name', 'serial_number', 'manufacture_year', 'condition', 'ownership_type', 'member_id', '_csrf_token'] as $field) {
        $check((bool) preg_match('/name=["\']' . preg_quote($field, '/') . '["\']/', $match[1] ?? ''), "$path form must contain $field");
    }
}
$show = $request('GET', '/instruments/101');
$check((bool) preg_match('~<form\b(?=[^>]*action=["\']/instruments/101/documents["\'])(?=[^>]*method=["\']post["\'])(?=[^>]*enctype=["\']multipart/form-data["\'])[^>]*>(.*?)</form>~is', $show['body'], $match), 'Document form must support multipart POST');
foreach (['type', 'title', 'document_date', 'description', 'file', '_csrf_token'] as $field) {
    $check((bool) preg_match('/name=["\']' . preg_quote($field, '/') . '["\']/', $match[1] ?? ''), "Document form must contain $field");
}
foreach (['loan_contract', 'insurance', 'maintenance', 'repair'] as $type) {
    $check(str_contains($match[1] ?? '', 'value="' . $type . '"'), "Document form must offer $type");
    $result = $request('POST', '/instruments/101/documents', true, array_replace($doc, ['type' => $type]));
    $created = $result['documents'][2] ?? [];
    $check($result['status'] >= 200 && $result['status'] < 400 && count($result['documents']) === 3 && ($created['type'] ?? null) === $type && ($created['title'] ?? null) === 'Ventil' && ($created['document_date'] ?? null) === '2024-02-29' && ($created['description'] ?? null) === 'Erneuert' && ($created['storage_key'] ?? null) === null && (int) ($created['instrument_id'] ?? 0) === 101, "Text document $type must be saved for instrument 101");
}
$created = $request('POST', '/instruments', true, $valid);
$row = $created['instruments'][3] ?? [];
$check($created['status'] >= 200 && $created['status'] < 400 && count($created['instruments']) === 4 && ($row['name'] ?? null) === 'Klarinette' && ($row['serial_number'] ?? null) === 'S-NEW' && (int) ($row['manufacture_year'] ?? 0) === 1985 && ($row['condition'] ?? null) === 'Gepflegt' && ($row['ownership_type'] ?? null) === 'loan' && (int) ($row['member_id'] ?? 0) === $memberId, 'Create must persist all fields and member assignment');
$updated = $request('POST', '/instruments/101/update', true, $valid);
$row = $updated['instruments'][0] ?? [];
$check($updated['status'] >= 200 && $updated['status'] < 400 && ($row['name'] ?? null) === 'Klarinette' && ($row['serial_number'] ?? null) === 'S-NEW' && (int) ($row['manufacture_year'] ?? 0) === 1985 && ($row['condition'] ?? null) === 'Gepflegt' && ($row['ownership_type'] ?? null) === 'loan' && (int) ($row['member_id'] ?? 0) === $memberId && ($updated['instruments'][1] ?? null) === ($baseline['instruments'][1] ?? null), 'Update must persist fields without changing another instrument');
$unassigned = $request('POST', '/instruments/101/update', true, array_replace($valid, ['member_id' => '', 'ownership_type' => 'club']));
$check(($unassigned['instruments'][0]['member_id'] ?? null) === null && ($unassigned['instruments'][0]['ownership_type'] ?? null) === 'club', 'Update must allow removing a member assignment');
$deleted = $request('POST', '/instruments/101/documents/201/delete', true, ['_csrf_token' => 'valid-token']);
$check($deleted['status'] >= 200 && $deleted['status'] < 400 && count($deleted['documents']) === 1 && (int) ($deleted['documents'][0]['id'] ?? 0) === 202, 'Document delete must remove only the selected document');
$deleted = $request('POST', '/instruments/102/delete', true, ['_csrf_token' => 'valid-token']);
$check($deleted['instruments'] === $baseline['instruments'], 'Instrument with documents must not be deleted');
$deleted = $request('POST', '/instruments/103/delete', true, ['_csrf_token' => 'valid-token']);
$check($deleted['status'] >= 200 && $deleted['status'] < 400 && $deleted['instruments'] === array_slice($baseline['instruments'], 0, 2) && $deleted['documents'] === $baseline['documents'], 'Unreferenced instrument must be deleted without affecting other data');
$deleted = $request('POST', '/instruments/999/delete', true, ['_csrf_token' => 'valid-token']);
$check($deleted['instruments'] === $baseline['instruments'], 'Deleting a missing instrument must not change existing instruments');
$foreignDelete = $request('POST', '/instruments/101/documents/202/delete', true, ['_csrf_token' => 'valid-token']);
$check($foreignDelete['status'] < 500 && $foreignDelete['instruments'] === $baseline['instruments'] && $foreignDelete['documents'] === $baseline['documents'], 'Foreign document delete must not modify data');
$foreign = $request('GET', '/instruments/101/documents/202/download');
$check($foreign['status'] >= 300 && $foreign['status'] < 500 && !str_contains($foreign['body'], 'Reparatur'), 'Foreign document download must be rejected');

foreach (['/instruments' => $valid, '/instruments/101/update' => $valid, '/instruments/101/delete' => [], '/instruments/101/documents' => $doc, '/instruments/101/documents/201/delete' => []] as $path => $data) {
    foreach (['missing' => null, 'invalid' => 'wrong-token'] as $label => $token) {
        unset($data['_csrf_token']);
        if ($token !== null) { $data['_csrf_token'] = $token; }
        $unchanged($request('POST', $path, true, $data), "$label CSRF on $path");
    }
}
foreach ([['name' => ''], ['ownership_type' => 'invalid'], ['manufacture_year' => 'not-a-year'], ['member_id' => '999999']] as $changes) {
    foreach (['/instruments', '/instruments/101/update'] as $path) {
        $unchanged($request('POST', $path, true, array_replace($valid, $changes)), "Invalid instrument on $path: " . json_encode($changes));
    }
}
foreach ([['type' => 'invalid'], ['title' => ''], ['document_date' => '2023-02-29']] as $changes) {
    $unchanged($request('POST', '/instruments/101/documents', true, array_replace($doc, $changes)), 'Invalid document: ' . json_encode($changes));
}
foreach ([['GET', '/instruments'], ['GET', '/instruments/create'], ['GET', '/instruments/101'], ['GET', '/instruments/101/edit'], ['GET', '/instruments/101/documents/201/download'], ['POST', '/instruments'], ['POST', '/instruments/101/update'], ['POST', '/instruments/101/delete'], ['POST', '/instruments/101/documents'], ['POST', '/instruments/101/documents/201/delete']] as [$method, $path]) {
    $result = $request($method, $path, false, $valid + $doc);
    $check(in_array($result['status'], [302, 303, 401, 403], true), "Unauthenticated $method $path must be rejected");
    $check($result['instruments'] === $baseline['instruments'] && $result['documents'] === $baseline['documents'], "Unauthenticated $method $path must not modify data");
}
if ($failures) { fwrite(STDERR, implode("\n", $failures) . "\n"); exit(1); }
echo "Instrument route integration tests passed.\n";