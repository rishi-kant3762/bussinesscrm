<?php

/** Single shared PDO connection with real prepared statements. */
final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(array $c): PDO
    {
        if (self::$pdo === null) {
            $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4";
            self::$pdo = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            // Keep MySQL's clock in step with PHP's so "today" means the same thing
            self::$pdo->prepare('SET time_zone = ?')->execute([date('P')]);
        }
        return self::$pdo;
    }
}
