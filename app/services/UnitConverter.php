<?php

namespace App\Services;

use App\Core\Database;

/**
 * Converts between measurement units using configured factors only.
 * Conversions are MATERIAL-SPECIFIC: a Pack->Sheet factor for Photo Paper is
 * never used for Sticker Paper. Never guesses: an unconfigured conversion
 * returns null.
 */
class UnitConverter
{
    /** How many $to units are in one $from unit for a given material. */
    public static function factor(int $materialId, int $from, int $to): ?float
    {
        if ($materialId <= 0) {
            return null;
        }
        if ($from === $to) {
            return 1.0;
        }
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT factor FROM unit_conversions
             WHERE material_id = ? AND is_active = 1 AND from_unit_id = ? AND to_unit_id = ?
             LIMIT 1'
        );
        $stmt->execute([$materialId, $from, $to]);
        $factor = $stmt->fetchColumn();
        if ($factor !== false) {
            return (float) $factor;
        }
        // Inverse direction
        $stmt->execute([$materialId, $to, $from]);
        $factor = $stmt->fetchColumn();
        if ($factor !== false && (float) $factor !== 0.0) {
            return 1 / (float) $factor;
        }
        return null;
    }

    public static function convert(float $quantity, int $materialId, int $from, int $to): ?float
    {
        $factor = self::factor($materialId, $from, $to);
        return $factor === null ? null : $quantity * $factor;
    }
}
