<?php

namespace App\Support;

use App\Models\Device;
use App\Models\User;

/** Billing rounding: round a day's time up to whole blocks ("round up by each block"). */
final class Billing
{
    /** billable = ceil(real / block) * block; no/invalid block means no rounding; nothing real bills nothing. */
    public static function billable(int $realSeconds, mixed $blockMinutes): int
    {
        if ($realSeconds <= 0) {
            return 0;
        }
        $block = self::sanitize($blockMinutes);
        if ($block === 0) {
            return $realSeconds;
        }
        $step = $block * 60;

        return intdiv($realSeconds + $step - 1, $step) * $step;
    }

    /** The person's rounding setting: from the settings snapshot of their most recently seen device. */
    public static function blockMinutesFor(User $user): int
    {
        $device = Device::where('user_id', $user->id)->orderByDesc('last_seen_at')->orderByDesc('id')->first();

        return self::sanitize(($device?->settings ?? [])['round_minutes'] ?? null);
    }

    private static function sanitize(mixed $value): int
    {
        if (! is_int($value) && ! (is_string($value) && is_numeric($value))) {
            return 0;
        }

        return max(0, (int) $value);
    }
}
