<?php

declare(strict_types=1);

namespace Clubmanager\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Database Manager & PDO Wrapper
 *
 * Provides a lightweight MySQL/MariaDB database interface with transaction
 * support and prepared statements.
 *
 * @package Clubmanager\Core
 * @author  Reinhard Schiessl
 */
class Database
{
    /**
     * @var PDO|null Singleton PDO instance
     */
    protected static ?PDO $instance = null;

    /**
     * @var string Active driver name
     */
    protected static string $driver = 'mysql';

    /**
     * Get or create the singleton PDO connection instance.
     *
     * @return PDO
     * @throws RuntimeException
     */
    public static function getConnection(): PDO
    {
        if (static::$instance !== null) {
            return static::$instance;
        }

        $config = require dirname(__DIR__, 2) . '/config/database.php';
        $default = $config['default'] ?? 'mysql';
        if ($default !== 'mysql') {
            throw new RuntimeException("Unsupported database driver: {$default}");
        }
        $connConfig = $config['connections'][$default] ?? [];

        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $connConfig['host'],
                $connConfig['port'],
                $connConfig['database'],
                $connConfig['charset'] ?? 'utf8mb4'
            );

            static::$instance = new PDO(
                $dsn,
                $connConfig['username'],
                $connConfig['password'],
                $connConfig['options'] ?? []
            );

            static::$driver = $default;

            Logger::debug("Database connected successfully using driver [{$default}].");
            return static::$instance;
        } catch (PDOException $e) {
            Logger::error("Database connection failure: " . $e->getMessage(), [
                'driver' => $default,
                'code' => $e->getCode(),
            ]);


            throw new RuntimeException("Database connection error: " . $e->getMessage(), (int)$e->getCode(), $e);
        }
    }

    /**
     * Get the active driver name ('mysql').
     *
     * @return string
     */
    public static function getDriver(): string
    {
        return static::$driver;
    }

    /**
     * Execute a SQL query with parameters and return all rows.
     *
     * @param string $sql
     * @param array<int|string, mixed> $params
     * @return array<int, array<string, mixed>>
     */
    public static function fetchAll(string $sql, array $params = []): array
    {
        $stmt = static::getConnection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Execute a SQL query with parameters and return a single row.
     *
     * @param string $sql
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = static::getConnection()->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: null;
    }

    /**
     * Execute a SQL statement (INSERT, UPDATE, DELETE) with parameters.
     *
     * @param string $sql
     * @param array<int|string, mixed> $params
     * @return int Affected rows
     */
    public static function execute(string $sql, array $params = []): int
    {
        $stmt = static::getConnection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /**
     * Get the last inserted auto-increment ID.
     *
     * @param string|null $sequenceName
     * @return string
     */
    public static function lastInsertId(?string $sequenceName = null): string
    {
        return static::getConnection()->lastInsertId($sequenceName);
    }

    /**
     * Begin a database transaction.
     *
     * @return bool
     */
    public static function beginTransaction(): bool
    {
        return static::getConnection()->beginTransaction();
    }

    /**
     * Commit the active database transaction.
     *
     * @return bool
     */
    public static function commit(): bool
    {
        return static::getConnection()->commit();
    }

    /**
     * Roll back the active database transaction.
     *
     * @return bool
     */
    public static function rollBack(): bool
    {
        return static::getConnection()->rollBack();
    }
}
