<?php

namespace App\Core;

/**
 * Simple configuration store with dot-notation access.
 */
class Config
{
    /** @var array<string, array> */
    private static array $data = [];

    public static function load(string $section, array $values): void
    {
        self::$data[$section] = $values;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        [$section, $rest] = array_pad(explode('.', $key, 2), 2, null);
        if (!isset(self::$data[$section])) {
            return $default;
        }
        $value = self::$data[$section];
        if ($rest === null) {
            return $value;
        }
        foreach (explode('.', $rest) as $segment) {
            if (is_array($value) && array_key_exists($segment, $value)) {
                $value = $value[$segment];
            } else {
                return $default;
            }
        }
        return $value;
    }
}
