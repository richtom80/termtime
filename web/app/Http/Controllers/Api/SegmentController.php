<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SegmentIngest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SegmentController extends Controller
{
    public function store(Request $request, SegmentIngest $ingest): JsonResponse
    {
        $data = $request->validate([
            'segments' => ['required', 'array', 'max:500'],
        ]);

        return response()->json(['results' => $ingest->ingest($request->user(), $data['segments'])]);
    }
}
