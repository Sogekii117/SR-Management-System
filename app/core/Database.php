<?php

namespace App\Core;

use PDO;

/**
 * PDO connection singleton plus a transaction helper.
 */
class Database
{
    private static ?PDO $pdo = null;
    private static int $transactionDepth = 0;

    public static function connection(): PDO
    {
        if (self::$pdo === null) {
            $cfg = Config::get('database');
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                $cfg['host'], $cfg['port'], $cfg['name'], $cfg['charset']
            );
            self::$pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        }
        return self::$pdo;
    }

    /**
     * Run a callback inside a database transaction.
     * Nested calls use savepoints so services can safely compose.
     */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::connection();
        $depth = self::$transactionDepth;

        if ($depth === 0) {
            $pdo->beginTransaction();
        } else {
            $pdo->exec('SAVEPOINT sr_trans_' . $depth);
        }
        self::$transactionDepth = $depth + 1;

        try {
            $result = $callback($pdo);
            self::$transactionDepth = $depth;
            if ($depth === 0) {
                $pdo->commit();
            } else {
                $pdo->exec('RELEASE SAVEPOINT sr_trans_' . $depth);
            }
            return $result;
        } catch (\Throwable $e) {
            self::$transactionDepth = $depth;
            if ($depth === 0) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } else {
                $pdo->exec('ROLLBACK TO SAVEPOINT sr_trans_' . $depth);
            }
            throw $e;
        }
    }
}
