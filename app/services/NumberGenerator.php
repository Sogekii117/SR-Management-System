<?php

namespace App\Services;

use App\Core\Database;

/**
 * Generates human-readable sequential document numbers, e.g. ORD-20260108-0001.
 * Table/column arguments are always internal constants, never user input.
 */
class NumberGenerator
{
    public static function next(string $prefix, string $table, string $column): string
    {
        $stamp = date('Ymd');
        $like = $prefix . '-' . $stamp . '-%';
        $stmt = Database::connection()->prepare(
            "SELECT {$column} FROM {$table} WHERE {$column} LIKE ? ORDER BY {$column} DESC LIMIT 1"
        );
        $stmt->execute([$like]);
        $last = $stmt->fetchColumn();
        $sequence = 1;
        if ($last && preg_match('/-(\d+)$/', (string) $last, $m)) {
            $sequence = (int) $m[1] + 1;
        }
        return $prefix . '-' . $stamp . '-' . str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
