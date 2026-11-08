<?php

declare(strict_types=1);

/**
 * Creates a disposable database; TEST_DB_USER needs CREATE and DROP privileges.
 * Configure TEST_DB_HOST, TEST_DB_PORT, TEST_DB_USER and TEST_DB_PASSWORD.
 */
function testDatabase(): PDO
{
    $user = getenv('TEST_DB_USER');
    if ($user === false || $user === '') {
        throw new RuntimeException('Set TEST_DB_USER and TEST_DB_PASSWORD for a disposable MariaDB test database.');
    }
    $host = getenv('TEST_DB_HOST') ?: '127.0.0.1';
    $port = getenv('TEST_DB_PORT') ?: '3306';
    $password = getenv('TEST_DB_PASSWORD') ?: '';
    $admin = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $name = 'club_test_' . bin2hex(random_bytes(12));
    $admin->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    register_shutdown_function(static function () use ($admin, $name): void {
        register_shutdown_function(static function () use ($admin, $name): void {
            $admin->exec("DROP DATABASE `$name`");
        });
    });
    return connectTestDatabase($name);
}

function connectTestDatabase(string $name): PDO
{
    if (!preg_match('/\Aclub_test_[a-f0-9]{24}\z/', $name)) {
        throw new RuntimeException('Invalid disposable test database name.');
    }
    $user = getenv('TEST_DB_USER');
    if ($user === false || $user === '') {
        throw new RuntimeException('Set TEST_DB_USER for a disposable MariaDB test database.');
    }
    $host = getenv('TEST_DB_HOST') ?: '127.0.0.1';
    $port = getenv('TEST_DB_PORT') ?: '3306';
    $password = getenv('TEST_DB_PASSWORD') ?: '';
    $db = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $db->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES'");
    return $db;
}

function useTestDatabase(PDO $db): void
{
    (new ReflectionProperty(\Clubmanager\Core\Database::class, 'instance'))->setValue(null, $db);
    (new ReflectionProperty(\Clubmanager\Core\Database::class, 'driver'))->setValue(null, 'mysql');
}