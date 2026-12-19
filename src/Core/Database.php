<?php

declare(strict_types=1);

namespace GaragePro\Core;

use PDO;
use PDOException;
use GaragePro\Config\Config;
use GaragePro\Exceptions\DatabaseException;

/**
 * Database Connection Manager
 *
 * Manages PDO connection with error handling and logging
 */
class Database
{
    private static ?PDO $connection = null;
    private static ?Logger $logger = null;

    public static function getInstance(): PDO
    {
        if (self::$connection === null) {
            self::connect();
        }
        return self::$connection;
    }

    private static function connect(): void
    {
        try {
            self::$logger = new Logger();
            $config = Config::getInstance();

            $host = $config->get('database.host');
            $port = $config->get('database.port');
            $name = $config->get('database.name');
            $user = $config->get('database.user');
            $password = $config->get('database.password');
            $charset = $config->get('database.charset');

            $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";

            self::$connection = new PDO(
                $dsn,
                $user,
                $password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_PERSISTENT => false,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]
            );

            // Eén tijdzone-conventie: alle DB-timestamps (NOW(),
            // CURRENT_TIMESTAMP, jobs.available_at) zijn UTC.
            // PHP schrijft queue-tijden daarom met gmdate(); alleen
            // zakelijke datums (factuurdatum e.d.) zijn Europe/Brussels.
            // Zo is er geen 1-2u vertraging of DST-ambiguïteit meer
            // tussen PHP (Brussels) en MariaDB (server-UTC).
            self::$connection->exec("SET time_zone = '+00:00'");

            self::$logger->info('Database connected successfully', [
                'host' => $host,
                'database' => $name,
            ]);
        } catch (PDOException $e) {
            self::$logger->error('Database connection failed', [
                'error' => $e->getMessage(),
            ]);
            throw DatabaseException::fromPdoException($e, 'Database verbinding mislukt');
        }
    }

    /**
     * Execute a prepared statement
     */
    public static function execute(string $sql, array $params = []): \PDOStatement
    {
        try {
            $pdo = self::getInstance();
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            self::$logger?->error('Query execution failed', [
                'sql' => $sql,
                'error' => $e->getMessage(),
            ]);
            throw DatabaseException::fromPdoException($e, 'Database query mislukt');
        }
    }

    /**
     * Fetch single row
     */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = self::execute($sql, $params);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Fetch all rows
     */
    public static function fetchAll(string $sql, array $params = []): array
    {
        $stmt = self::execute($sql, $params);
        return $stmt->fetchAll();
    }

    /**
     * Get last inserted ID
     */
    public static function lastInsertId(): string
    {
        return (string) self::getInstance()->lastInsertId();
    }

    /**
     * Begin transaction
     */
    public static function beginTransaction(): void
    {
        self::getInstance()->beginTransaction();
    }

    public static function inTransaction(): bool
    {
        return self::getInstance()->inTransaction();
    }

    /**
     * Commit transaction
     */
    public static function commit(): void
    {
        self::getInstance()->commit();
    }

    /**
     * Rollback transaction
     */
    public static function rollback(): void
    {
        if (self::getInstance()->inTransaction()) {
            self::getInstance()->rollBack();
        }
    }

    /**
     * Close connection
     */
    public static function close(): void
    {
        self::$connection = null;
    }
}
