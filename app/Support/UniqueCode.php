<?php

namespace App\Support;

final class UniqueCode
{
    /**
     * Build a unique uppercase code from a name.
     *
     * @param  callable(string): bool  $exists
     */
    public static function fromName(string $name, callable $exists, int $maxLen = 10, string $fallback = 'CODE'): string
    {
        $base = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '', $name));
        $base = substr($base !== '' ? $base : $fallback, 0, $maxLen);

        $code = $base;
        $n = 2;
        while ($exists($code)) {
            $suffix = (string) $n;
            $code = substr($base, 0, max(1, $maxLen - strlen($suffix))).$suffix;
            $n++;
            if ($n > 9999) {
                break;
            }
        }

        return $code;
    }
}
