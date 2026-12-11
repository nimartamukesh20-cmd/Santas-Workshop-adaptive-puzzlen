<?php
declare(strict_types=1);

final class DatabaseUnavailableException extends RuntimeException
{
}

final class Database
{
    public static function connect(): PDO
    {
        if (!class_exists(PDO::class) || !in_array('mysql', PDO::getAvailableDrivers(), true)) {
            throw new DatabaseUnavailableException('The PDO MySQL driver is not installed.');
        }

        $host = getenv('PUZZLE_DB_HOST');
        $port = getenv('PUZZLE_DB_PORT');
        $name = getenv('PUZZLE_DB_NAME');
        $user = getenv('PUZZLE_DB_USER');
        $password = getenv('PUZZLE_DB_PASS');

        if (!is_string($host) || trim($host) === '' ||
            !is_string($port) || trim($port) === '' ||
            !is_string($name) || trim($name) === '' ||
            !is_string($user) || trim($user) === '' ||
            $password === false) {
            throw new DatabaseUnavailableException('Database environment is not configured.');
        }

        if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
            throw new DatabaseUnavailableException('Database port must be between 1 and 65535.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $host,
            (int) $port,
            $name
        );

        return new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
