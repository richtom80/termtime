<?php

namespace App\Models;

use App\Enums\EntryKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One manual-time entry, adjustment or reversal. Append-only: rows are never updated or deleted;
 * an undo is a new `reversal` row. (Bulk query-builder deletes bypass these guards, so nothing in
 * the app issues them; the schema has no cascade that would either.)
 */
#[Fillable(['user_id', 'device_id', 'project_id', 'work_date', 'minutes', 'kind', 'uuid', 'reverses_uuid', 'note', 'source', 'client_created_at'])]
class TimeEntry extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['kind' => EntryKind::class, 'work_date' => 'date:Y-m-d', 'client_created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Time entries are append-only.'));
        static::deleting(fn () => throw new LogicException('Time entries are append-only.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
