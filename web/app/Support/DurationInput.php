<?php

namespace App\Support;

use InvalidArgumentException;

/** Parses "90", "45m", "2h", "1h30m", with an optional leading + or -, into signed minutes. */
final class DurationInput
{
    public static function minutes(string $text): int
    {
        $t = strtolower(trim($text));
        if (! preg_match('/^([+-]?)(?:(\d+)h(?:(\d+)m?)?|(\d+)m?)$/', $t, $m)) {
            throw new InvalidArgumentException("Could not read \"{$text}\" as a duration. Use something like 90, 45m, 2h or 1h30m.");
        }
        $minutes = isset($m[4]) && $m[4] !== '' ? (int) $m[4] : ((int) $m[2]) * 60 + (int) ($m[3] ?? 0);
        if ($minutes === 0) {
            throw new InvalidArgumentException('A duration cannot be zero.');
        }

        return $m[1] === '-' ? -$minutes : $minutes;
    }
}
