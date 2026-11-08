<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Clubmanager\Core\Database;
use Clubmanager\Core\Session;

if (($argv[1] ?? '') === '--request') {
    $input = json_decode(base64_decode($argv[2]), true, 512, JSON_THROW_ON_ERROR);
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, password TEXT, phone TEXT, admin INTEGER, role TEXT, locale TEXT, club_id INTEGER, remember_token TEXT, created_at TEXT, updated_at TEXT)');
    $db->exec('CREATE TABLE audit_logs (id INTEGER PRIMARY KEY, timestamp TEXT, user_id INTEGER, action TEXT, entity_type TEXT, entity_id INTEGER, old_values TEXT, new_values TEXT, ip_address TEXT)');
    $insert = $db->prepare('INSERT INTO users (id, name, email, password, admin, role, locale) VALUES (?, ?, ?, ?, 0, ?, ?)');
    $insert->execute([1, 'First', 'first@example.org', $input['hashes'][0], 'user', 'de']);
    $insert->execute([2, 'Second', 'second@example.org', $input['hashes'][1], 'user', 'de']);
    (new ReflectionProperty(Database::class, 'instance'))->setValue(null, $db);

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
    if ($input['authenticated']) {
        $_SESSION['user_id'] = 1;
    }
    $_SERVER['REQUEST_METHOD'] = $input['method'];
    $_SERVER['REQUEST_URI'] = '/account/password';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['HTTP_REFERER'] = '/account/password';
    $_POST = $input['post'];
    $_GET = [];
    putenv('LOG_LEVEL=fatal');
    ob_start();
    register_shutdown_function(static function () use ($db): void {
        while (ob_get_level() > 1) {
            ob_end_flush();
        }
        $body = ob_get_clean();
        $hashes = $db->query('SELECT password FROM users ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        echo json_encode(['status' => http_response_code() ?: 200, 'body' => $body, 'hashes' => $hashes]);
    });
    require __DIR__ . '/../public/index.php';
    exit;
}

$hashes = [password_hash('original-password', PASSWORD_DEFAULT), password_hash('other-password', PASSWORD_DEFAULT)];
$failures = [];
$check = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};
$request = static function (string $method, bool $authenticated, array $post = []) use ($hashes): array {
    $payload = base64_encode(json_encode(compact('method', 'authenticated', 'post', 'hashes'), JSON_THROW_ON_ERROR));
    $process = proc_open([PHP_BINARY, __FILE__, '--request', $payload], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start request process');
    }
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    $result = json_decode($output, true);
    if ($exit !== 0 || !is_array($result)) {
        throw new RuntimeException("Request failed: $errors $output");
    }
    return $result;
};

$form = $request('GET', true);
$check($form['status'] === 200, 'Authenticated regular user must be able to open the password form');
$matched = preg_match('/<form\b(?=[^>]*\baction=["\']\/account\/password["\'])(?=[^>]*\bmethod=["\']post["\'])[^>]*>(.*?)<\/form>/is', $form['body'], $formMatch);
$check((bool) $matched, 'Password form must POST to /account/password');
foreach (['current_password', 'password', 'password_confirmation', '_csrf_token'] as $field) {
    $check((bool) preg_match('/name=["\']' . preg_quote($field, '/') . '["\']/', $formMatch[1] ?? ''), "Password form must include $field");
}

$valid = ['_csrf_token' => 'valid-token', 'current_password' => 'original-password', 'password' => 'new-password', 'password_confirmation' => 'new-password'];
$changed = $request('POST', true, $valid + ['id' => 2, 'user_id' => 2]);
$check($changed['status'] >= 200 && $changed['status'] < 400, 'Valid password change must be accepted');
$check($changed['hashes'][0] !== $hashes[0] && $changed['hashes'][0] !== 'new-password' && password_verify('new-password', $changed['hashes'][0]) && !password_verify('original-password', $changed['hashes'][0]), 'New password must be persisted as a hash for the authenticated user');
$check($changed['hashes'][1] === $hashes[1] && password_verify('other-password', $changed['hashes'][1]), 'Submitted user IDs must not change another user password');

foreach ([
    'wrong current password' => ['current_password' => 'wrong-password'],
    'short password' => ['password' => '1234567', 'password_confirmation' => '1234567'],
    'mismatched confirmation' => ['password_confirmation' => 'different-password'],
    'invalid CSRF token' => ['_csrf_token' => 'invalid'],
    'missing CSRF token' => ['_csrf_token' => ''],
] as $label => $changes) {
    $result = $request('POST', true, array_replace($valid, $changes));
    $check($result['status'] < 500 && $result['status'] !== 404, "$label must reach the password handler without a server error");
    $check($result['hashes'] === $hashes, "$label must leave both stored hashes unchanged");
}

foreach (['GET', 'POST'] as $method) {
    $result = $request($method, false, $valid);
    $check(in_array($result['status'], [302, 303, 401, 403], true), "Unauthenticated $method must be rejected");
    $check($result['hashes'] === $hashes, "Unauthenticated $method must leave both stored hashes unchanged");
}

if ($failures) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}
echo "Password change integration tests passed.\n";