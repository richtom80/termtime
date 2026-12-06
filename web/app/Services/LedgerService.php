<?php

namespace App\Services;

use App\Enums\EntryKind;
use App\Exceptions\LedgerRejected;
use App\Models\Device;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The only writer of time_entries. Entries are append-only; an undo is a new reversal row.
 * A person/project/day total (recorded + ledger) may never go below zero.
 */
class LedgerService
{
    private const MAX_NOTE = 500;

    /**
     * @param  array<string, mixed>  $data  uuid, kind, project_id, work_date, minutes, note, reverses_uuid?, created_at?
     *
     * @throws LedgerRejected
     */
    public function record(User $user, array $data, string $source, ?Device $device = null): TimeEntry
    {
        return DB::transaction(function () use ($user, $data, $source, $device) {
            $uuid = $data['uuid'] ?? null;
            if (! is_string($uuid) || $uuid === '' || strlen($uuid) > 64) {
                throw new LedgerRejected('invalid');
            }
            $kind = EntryKind::tryFrom((string) ($data['kind'] ?? ''))
                ?? throw new LedgerRejected('invalid');
            $note = is_string($data['note'] ?? null) ? trim($data['note']) : '';
            if ($note === '' || mb_strlen($note) > self::MAX_NOTE) {
                throw new LedgerRejected('invalid_note');
            }
            $minutes = $data['minutes'] ?? null;
            if (! is_int($minutes) || $minutes === 0 || ($kind === EntryKind::Manual && $minutes < 0)) {
                throw new LedgerRejected('invalid_minutes');
            }

            if ($kind === EntryKind::Reversal) {
                $original = $this->original($user, $data['reverses_uuid'] ?? null);
                if ($minutes !== -$original->minutes) {
                    throw new LedgerRejected('invalid_minutes');
                }
                $projectId = $original->project_id;
                $date = $original->work_date->format('Y-m-d');
                $reverses = $original->uuid;
            } else {
                $projectId = $data['project_id'] ?? null;
                if (! is_int($projectId)) {
                    throw new LedgerRejected('invalid');
                }
                $date = $this->date($data['work_date'] ?? null);
                if (! ProjectAccess::allowed($user->id, $projectId)) {
                    throw new LedgerRejected('project_not_allowed');
                }
                $reverses = null;
            }

            // Serialise concurrent writers for this person/day, then check the day stays >= 0.
            TimeEntry::where('user_id', $user->id)->where('work_date', $date)->lockForUpdate()->get();
            if ($minutes < 0 && DailyTotals::realSeconds($user->id, $projectId, $date) + $minutes * 60 < 0) {
                throw new LedgerRejected('would_go_negative');
            }

            return TimeEntry::create([
                'user_id' => $user->id, 'device_id' => $device?->id, 'project_id' => $projectId,
                'work_date' => $date, 'minutes' => $minutes, 'kind' => $kind, 'uuid' => $uuid,
                'reverses_uuid' => $reverses, 'note' => $note, 'source' => $source,
                'client_created_at' => $this->timestamp($data['created_at'] ?? null),
            ]);
        });
    }

    /** Append a reversal of one of the person's own entries. @throws LedgerRejected */
    public function undo(User $user, string $uuidToReverse, string $note, string $source, ?Device $device = null): TimeEntry
    {
        $original = $this->original($user, $uuidToReverse);

        return $this->record($user, [
            'uuid' => (string) Str::uuid(), 'kind' => 'reversal', 'reverses_uuid' => $original->uuid,
            'minutes' => -$original->minutes, 'note' => $note,
        ], $source, $device);
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<array{uuid: ?string, status: string, reason?: string}>
     */
    public function ingest(Device $device, array $items): array
    {
        $user = $device->user;

        return array_map(function ($item) use ($device, $user) {
            $uuid = is_array($item) && is_string($item['uuid'] ?? null) ? $item['uuid'] : null;
            if (! is_array($item) || $uuid === null) {
                return ['uuid' => $uuid, 'status' => 'rejected', 'reason' => 'invalid'];
            }
            if (TimeEntry::where('user_id', $user->id)->where('uuid', $uuid)->exists()) {
                return ['uuid' => $uuid, 'status' => 'duplicate'];
            }
            try {
                $this->record($user, $item, 'cli', $device);
            } catch (LedgerRejected $e) {
                return ['uuid' => $uuid, 'status' => 'rejected', 'reason' => $e->reason];
            }

            return ['uuid' => $uuid, 'status' => 'accepted'];
        }, array_values($items));
    }

    /** The person's own, still-undoable (non-reversal, not yet reversed) entry. @throws LedgerRejected */
    private function original(User $user, mixed $uuid): TimeEntry
    {
        $original = is_string($uuid)
            ? TimeEntry::where('user_id', $user->id)->where('uuid', $uuid)->first()
            : null;
        if (! $original) {
            throw new LedgerRejected('reverses_unknown');
        }
        if ($original->kind === EntryKind::Reversal) {
            throw new LedgerRejected('cannot_reverse_reversal');
        }
        if (TimeEntry::where('user_id', $user->id)->where('reverses_uuid', $original->uuid)->exists()) {
            throw new LedgerRejected('already_reversed');
        }

        return $original;
    }

    private function date(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
            || CarbonImmutable::createFromFormat('!Y-m-d', $value)?->format('Y-m-d') !== $value) {
            throw new LedgerRejected('invalid_date');
        }
        // The Mac's "today" can be ahead of the account's timezone setting (which defaults to UTC), and a
        // refusal is final, so only reject dates that are still in the future in the furthest-ahead zone.
        if ($value > CarbonImmutable::now('Pacific/Kiritimati')->format('Y-m-d')) {
            throw new LedgerRejected('future');
        }

        return $value;
    }

    private function timestamp(mixed $value): ?CarbonImmutable
    {
        try {
            return is_string($value) ? CarbonImmutable::parse($value)->utc() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
