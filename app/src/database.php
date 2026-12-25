<?php

declare(strict_types=1);

namespace Flimmer;

use PDO;

/**
 * PDO connection with the session settings the app relies on. The server
 * defaults differ (latin1, non-strict sql_mode, CET), see the wiki page
 * "Server und Hosting".
 */
final class Database
{
    public const string CHARSET = 'utf8mb4';
    public const string COLLATION = 'utf8mb4_0900_ai_ci';

    private const string SQL_MODE = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,'
        . 'ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION,ONLY_FULL_GROUP_BY';

    /** @param array{host: string, port: int, name: string, user: string, pass: string} $db */
    public static function connect(array $db): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'],
            $db['port'],
            $db['name'],
            self::CHARSET,
        );

        $pdo = new PDO($dsn, $db['user'], $db['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);

        $pdo->exec(sprintf(
            "SET NAMES %s COLLATE %s, time_zone = '+00:00', sql_mode = '%s'",
            self::CHARSET,
            self::COLLATION,
            self::SQL_MODE,
        ));

        return $pdo;
    }
}
