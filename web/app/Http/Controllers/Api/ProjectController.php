<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->user_id;

        $projects = Project::with('client')
            ->whereNull('archived_at')
            ->whereIn('id', fn ($q) => $q->select('project_id')->from('project_user')
                ->where('user_id', $userId)->whereNull('removed_at'))
            ->orderBy('name')
            ->get()
            ->map(fn (Project $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'client' => $p->client ? ['id' => $p->client->id, 'name' => $p->client->name] : null,
            ]);

        return response()->json($projects->values());
    }
}
