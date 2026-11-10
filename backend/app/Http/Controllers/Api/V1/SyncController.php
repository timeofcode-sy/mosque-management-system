<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\SyncPull;
use App\Actions\SyncPush;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ChangeLogResource;
use App\Models\SyncDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SyncController extends Controller
{
    public function pull(Request $request, SyncPull $sync): JsonResponse
    {
        $validated = $request->validate([
            'since' => ['nullable', 'integer', 'min:0'],
            'app' => ['required', 'string', Rule::in(array_keys(SyncDevice::APP_LABELS))],
            'device_uuid' => ['nullable', 'uuid'],
        ]);

        $result = $sync->handle(
            $request->user(),
            (int) ($validated['since'] ?? 0),
            $validated['app'],
            $validated['device_uuid'] ?? null,
        );

        return response()->json([
            'server_seq' => $result['server_seq'],
            'sync_epoch' => $result['sync_epoch'],
            'resync' => $result['resync'],
            'changes' => ChangeLogResource::collection($result['changes']),
        ]);
    }

    public function push(Request $request, SyncPush $sync): JsonResponse
    {
        $request->validate([
            'device_uuid' => ['nullable', 'uuid'],
            'operations' => ['required', 'array', 'min:1'],
            'operations.*.op_uuid' => ['required', 'uuid'],
            'operations.*.type' => ['required', 'string'],
            'sent_at' => ['nullable', 'date'],
            'queue.pending' => ['nullable', 'integer', 'min:0'],
            'queue.failed' => ['nullable', 'integer', 'min:0'],
        ]);

        $result = $sync->handle(
            $request->user(),
            $request->input('operations'),
            $request->input('device_uuid'),
            $request->input('sent_at'),
            $request->input('queue'),
        );

        return response()->json($result);
    }
}
