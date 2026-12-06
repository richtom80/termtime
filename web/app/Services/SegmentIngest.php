<?php

namespace App\Services;

use App\Models\Device;
use App\Models\TimeSegment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stores uploaded time segments.
 *
 * Invariant: for one user, at any instant at most one stored segment covers it, so a user's counted
 * time never exceeds wall-clock time. Where two devices overlap, the segment with the later original
 * start wins (ties: higher device id), regardless of upload order. Within one device, the newest
 * upload wins over that device's own older rows for the same span.
 */
class SegmentIngest
{
    private const MAX_SECONDS = 86400;

    private const CLOCK_SKEW_SECONDS = 60;

    /**
     * @param  array<int, mixed>  $items
     * @return list<array{uuid: ?string, status: string, reason?: string}>
     */
    public function ingest(Device $device, array $items): array
    {
        return DB::transaction(fn () => array_map(fn ($item) => $this->one($device, $item), array_values($items)));
    }

    private function one(Device $device, mixed $item): array
    {
        $uuid = is_array($item) && is_string($item['uuid'] ?? null) ? $item['uuid'] : null;
        $fail = fn (string $reason) => ['uuid' => $uuid, 'status' => 'rejected', 'reason' => $reason];

        if ($uuid === null || $uuid === '' || strlen($uuid) > 64) {
            return $fail('invalid');
        }
        $projectId = $item['project_id'] ?? null;
        if ($projectId !== null && ! is_int($projectId)) {
            return $fail('invalid');
        }
        $start = $this->timestamp($item['started_at'] ?? null);
        $end = $this->timestamp($item['ended_at'] ?? null);
        if ($start === null || $end === null) {
            return $fail('invalid_time');
        }
        if ($end <= $start) {
            return $fail('invalid_range');
        }
        if ($end - $start > self::MAX_SECONDS) {
            return $fail('too_long');
        }
        if ($end > now()->getTimestamp() + self::CLOCK_SKEW_SECONDS) {
            return $fail('future');
        }
        if ($device->segments()->where('uuid', $uuid)->exists()) {
            return ['uuid' => $uuid, 'status' => 'duplicate'];
        }
        if ($projectId !== null && ! $this->projectAllowed($device->user_id, $projectId)) {
            return $fail('project_not_allowed');
        }

        $existing = TimeSegment::where('user_id', $device->user_id)
            ->where('started_at', '<', Carbon::createFromTimestampUTC($end))
            ->where('ended_at', '>', Carbon::createFromTimestampUTC($start))
            ->lockForUpdate()->get();

        $pieces = [[$start, $end]];
        foreach ($existing as $other) {
            $otherStart = $other->started_at->getTimestamp();
            $otherEnd = $other->ended_at->getTimestamp();
            // A device is authoritative about its own timeline: a newer upload replaces its older
            // time for the same span (this is how re-linking a folder to a project fixes past time).
            $incomingWins = $other->device_id === $device->id || $this->incomingWins($start, $device->id, $other);

            if ($incomingWins) {
                $this->carve($other, $start, $end);
            } else {
                $pieces = $this->subtract($pieces, $otherStart, $otherEnd);
            }
        }

        foreach (array_values($pieces) as $i => [$from, $to]) {
            TimeSegment::create([
                'user_id' => $device->user_id,
                'device_id' => $device->id,
                'project_id' => $projectId,
                'started_at' => Carbon::createFromTimestampUTC($from),
                'ended_at' => Carbon::createFromTimestampUTC($to),
                'priority_at' => Carbon::createFromTimestampUTC($start),
                'uuid' => $i === 0 ? $uuid : sha1($uuid.'#'.$i),
            ]);
        }

        return $pieces === []
            ? ['uuid' => $uuid, 'status' => 'accepted', 'reason' => 'fully_overlapped']
            : ['uuid' => $uuid, 'status' => 'accepted'];
    }

    private function timestamp(mixed $value): ?int
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return Carbon::parse($value)->getTimestamp();
        } catch (\Throwable) {
            return null;
        }
    }

    private function projectAllowed(int $userId, int $projectId): bool
    {
        return DB::table('projects')->where('id', $projectId)->whereNull('archived_at')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('project_user')
                ->whereColumn('project_user.project_id', 'projects.id')
                ->where('project_user.user_id', $userId)->whereNull('project_user.removed_at'))
            ->exists();
    }

    private function incomingWins(int $start, int $deviceId, TimeSegment $other): bool
    {
        $otherPriority = $other->priority_at->getTimestamp();

        return $start > $otherPriority || ($start === $otherPriority && $deviceId > $other->device_id);
    }

    /** Remove [from, to) from an existing segment, splitting it in two when the cut is in the middle. */
    private function carve(TimeSegment $other, int $from, int $to): void
    {
        $otherStart = $other->started_at->getTimestamp();
        $otherEnd = $other->ended_at->getTimestamp();
        $hasHead = $otherStart < $from;
        $hasTail = $otherEnd > $to;

        if ($hasHead && $hasTail) {
            $tail = $other->replicate();
            $tail->started_at = Carbon::createFromTimestampUTC($to);
            $tail->uuid = (string) Str::uuid();
            $tail->priority_at = $other->priority_at;
            $other->update(['ended_at' => Carbon::createFromTimestampUTC($from)]);
            $tail->save();
        } elseif ($hasHead) {
            $other->update(['ended_at' => Carbon::createFromTimestampUTC($from)]);
        } elseif ($hasTail) {
            $other->update(['started_at' => Carbon::createFromTimestampUTC($to)]);
        } else {
            $other->delete();
        }
    }

    /**
     * @param  list<array{0:int,1:int}>  $pieces
     * @return list<array{0:int,1:int}>
     */
    private function subtract(array $pieces, int $from, int $to): array
    {
        $out = [];
        foreach ($pieces as [$a, $b]) {
            if ($to <= $a || $from >= $b) {
                $out[] = [$a, $b];

                continue;
            }
            if ($a < $from) {
                $out[] = [$a, $from];
            }
            if ($to < $b) {
                $out[] = [$to, $b];
            }
        }

        return $out;
    }
}
