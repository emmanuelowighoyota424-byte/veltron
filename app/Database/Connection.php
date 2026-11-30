<?php
declare(strict_types=1);
namespace Veltron\Database;

use PDO;
use PDOException;

final class Connection
{
    public static function fromEnvironment(): PDO
    {
        $driver = getenv('DB_CONNECTION') ?: 'mysql';
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $database = getenv('DB_DATABASE') ?: 'veltron';
        $username = getenv('DB_USERNAME') ?: '';
        $password = getenv('DB_PASSWORD') ?: '';
        if ($driver === 'sqlite') {
            $path = getenv('DB_DATABASE') ?: dirname(__DIR__, 2) . '/storage/veltron.sqlite';
            $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } elseif ($driver === 'mysql') {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $database);
            $pdo = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } else {
            throw new \RuntimeException('Unsupported database driver.');
        }
        if ($driver === 'mysql') { $pdo->exec("SET time_zone = '+00:00'"); }
        return $pdo;
    }
}
