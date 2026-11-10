<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\RegisterDevice;
use App\Http\Controllers\Controller;
use App\Models\SyncDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeviceController extends Controller
{
    public function register(Request $request, RegisterDevice $register): JsonResponse
    {
        $validated = $request->validate([
            'device_uuid' => ['required', 'uuid'],
            // 🔄 1.3.0 — قيمةٌ من تطبيقاتنا لا نصٌّ حرّ: بها تُرسل الإشعارات (`NotifyGuardians`) وتُعرض الأجهزة.
            'app' => ['required', 'string', Rule::in(array_keys(SyncDevice::APP_LABELS))],
            'platform' => ['nullable', 'string', 'max:32'],
            'app_version' => ['nullable', 'string', 'max:32'],
            'fcm_token' => ['nullable', 'string', 'max:512'],
            ...RegisterDevice::detailRules(),
        ]);

        $syncDevice = $register->handle($request->user(), $validated);

        return response()->json([
            'device_uuid' => $syncDevice->device_uuid,
            'last_pulled_seq' => $syncDevice->last_pulled_seq,
        ], 201);
    }
}
