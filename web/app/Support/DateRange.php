<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** A half-open range [start, end) of instants, aligned to local midnights in $tz. */
final class DateRange
{
    public const MAX_DAYS = 366;

    public function __construct(
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
        public readonly string $tz,
        public readonly string $key,
    ) {}

    public static function fromKey(string $key, ?string $from, ?string $to, string $tz): self
    {
        $today = CarbonImmutable::now($tz)->startOfDay();

        [$start, $end] = match ($key) {
            'today' => [$today, $today->addDay()],
            'yesterday' => [$today->subDay(), $today],
            'week' => [$today->startOfWeek(CarbonImmutable::MONDAY), $today->startOfWeek(CarbonImmutable::MONDAY)->addWeek()],
            'last-week' => [$today->startOfWeek(CarbonImmutable::MONDAY)->subWeek(), $today->startOfWeek(CarbonImmutable::MONDAY)],
            'month' => [$today->startOfMonth(), $today->startOfMonth()->addMonth()],
            'last-month' => [$today->startOfMonth()->subMonth(), $today->startOfMonth()],
            'custom' => self::custom($from, $to, $tz),
            default => throw new InvalidArgumentException("Unknown range [{$key}]"),
        };

        if ($start->diffInDays($end, true) > self::MAX_DAYS) {
            throw new InvalidArgumentException('Range is longer than '.self::MAX_DAYS.' days');
        }

        return new self($start->utc(), $end->utc(), $tz, $key);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private static function custom(?string $from, ?string $to, string $tz): array
    {
        $parse = function (?string $value) use ($tz): CarbonImmutable {
            if ($value === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                throw new InvalidArgumentException('Custom ranges need from and to dates (YYYY-MM-DD).');
            }

            return CarbonImmutable::createFromFormat('!Y-m-d', $value, $tz)
                ?: throw new InvalidArgumentException('Invalid date.');
        };

        $start = $parse($from);
        $end = $parse($to)->addDay();

        if ($end <= $start) {
            throw new InvalidArgumentException('The end date is before the start date.');
        }

        return [$start, $end];
    }

    /**
     * Local days in the range with their UTC bounds.
     *
     * @return list<array{date: string, start: CarbonImmutable, end: CarbonImmutable}>
     */
    public function days(): array
    {
        $days = [];
        $cursor = $this->start->setTimezone($this->tz)->startOfDay();
        $last = $this->end->setTimezone($this->tz);

        while ($cursor < $last) {
            $next = $cursor->addDay()->startOfDay();
            $days[] = ['date' => $cursor->format('Y-m-d'), 'start' => $cursor->utc(), 'end' => $next->utc()];
            $cursor = $next;
        }

        return $days;
    }

    public function label(): string
    {
        $from = $this->start->setTimezone($this->tz);
        $to = $this->end->setTimezone($this->tz)->subDay();

        return $from->isSameDay($to) ? $from->format('D j M Y') : $from->format('j M Y').' – '.$to->format('j M Y');
    }
}
