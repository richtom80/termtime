<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LedgerController extends Controller
{
    public function store(Request $request, LedgerService $ledger): JsonResponse
    {
        $data = $request->validate(['entries' => ['required', 'array', 'max:500']]);

        return response()->json(['results' => $ledger->ingest($request->user(), $data['entries'])]);
    }
}
