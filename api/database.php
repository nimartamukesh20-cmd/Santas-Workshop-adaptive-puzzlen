<?php
declare(strict_types=1);

final class DatabaseUnavailableException extends RuntimeException
{
}

final class Database
{
    private static function privateConfiguration(): array
    {
        // On Codd the API is deployed under ~/public_html/WP/project3/api.
        $configPath = dirname(__DIR__, 4) . DIRECTORY_SEPARATOR .
            '.config' . DIRECTORY_SEPARATOR . 'santas-workshop' . DIRECTORY_SEPARATOR .
            'db-config.php';
        $resolvedPath = realpath($configPath);

        if ($resolvedPath === false) {
            if (file_exists($configPath)) {
                throw new DatabaseUnavailableException('Private database configuration cannot be accessed.');
            }
            return [];
        }
        if (!is_file($resolvedPath) || !is_readable($resolvedPath)) {
            throw new DatabaseUnavailableException('Private database configuration cannot be accessed.');
        }

        $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
        $resolvedDocumentRoot = is_string($documentRoot) && $documentRoot !== ''
            ? realpath($documentRoot)
            : false;
        if ($resolvedDocumentRoot !== false) {
            $documentRootPrefix = rtrim($resolvedDocumentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            if ($resolvedPath === $resolvedDocumentRoot ||
                str_starts_with($resolvedPath, $documentRootPrefix)) {
                throw new DatabaseUnavailableException('Private database configuration must be outside the document root.');
            }
        }

        $configuration = require $resolvedPath;
        if (!is_array($configuration)) {
            throw new DatabaseUnavailableException('Private database configuration must return an array.');
        }
        return $configuration;
    }

    public static function connect(): PDO
    {
        if (!class_exists(PDO::class) || !in_array('mysql', PDO::getAvailableDrivers(), true)) {
            throw new DatabaseUnavailableException('The PDO MySQL driver is not installed.');
        }

        $environment = [];
        $needsPrivateConfiguration = false;
        foreach ([
            'PUZZLE_DB_HOST',
            'PUZZLE_DB_PORT',
            'PUZZLE_DB_NAME',
            'PUZZLE_DB_USER',
            'PUZZLE_DB_PASS',
        ] as $key) {
            $environment[$key] = getenv($key);
            if ($environment[$key] === false) {
                $needsPrivateConfiguration = true;
            }
        }
        $privateConfiguration = $needsPrivateConfiguration ? self::privateConfiguration() : [];
        $setting = static function (string $key) use ($environment, $privateConfiguration) {
            return $environment[$key] === false
                ? ($privateConfiguration[$key] ?? false)
                : $environment[$key];
        };

        $host = $setting('PUZZLE_DB_HOST');
        $port = $setting('PUZZLE_DB_PORT');
        $name = $setting('PUZZLE_DB_NAME');
        $user = $setting('PUZZLE_DB_USER');
        $password = $setting('PUZZLE_DB_PASS');

        if (!is_string($host) || trim($host) === '' ||
            !is_string($port) || trim($port) === '' ||
            !is_string($name) || trim($name) === '' ||
            !is_string($user) || trim($user) === '' ||
            !is_string($password) || $password === '') {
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
