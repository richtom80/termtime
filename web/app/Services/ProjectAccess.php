<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ProjectAccess
{
    /** A project the person may record time on: not archived, and they are currently assigned to it. */
    public static function allowed(int $userId, int $projectId): bool
    {
        return DB::table('projects')->where('id', $projectId)->whereNull('archived_at')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('project_user')
                ->whereColumn('project_user.project_id', 'projects.id')
                ->where('project_user.user_id', $userId)->whereNull('project_user.removed_at'))
            ->exists();
    }
}
