<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\SetRegistrationStatus;
use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Models\MosqueRegistration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * «طلبات التسجيل» في برنامج الإدارة — ما وصل من «سجّل مسجدك»، خلف `institutes.manage`.
 *
 * جدولٌ لا يُزامَن ولا يخصّ معهداً، فيُقرأ من الشبكة كالإعلانات. والطلبُ يسبق المعهدَ، فلا نطاقَ
 * معهدٍ عليه: من يُنشئ المعاهد يرى الطلبات كلَّها.
 */
class RegistrationAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = RegistrationStatus::tryFrom((string) $request->query('status'));

        return response()->json([
            'data' => MosqueRegistration::query()
                ->with('reviewer:id,first_name,last_name')
                ->when($status, fn ($query, RegistrationStatus $status) => $query->where('status', $status->value))
                ->latest()
                ->latest('id')
                ->limit(500)
                ->get()
                ->map(fn (MosqueRegistration $registration): array => self::payload($registration))
                ->all(),
        ]);
    }

    public function update(Request $request, MosqueRegistration $registration, SetRegistrationStatus $setStatus): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::enum(RegistrationStatus::class)],
        ]);

        $setStatus->handle($registration, RegistrationStatus::from($validated['status']), $request->user());

        return response()->json(['data' => self::payload($registration->refresh()->load('reviewer:id,first_name,last_name'))]);
    }

    public function destroy(MosqueRegistration $registration): JsonResponse
    {
        $registration->delete();

        return response()->json(status: 204);
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(MosqueRegistration $registration): array
    {
        return [
            'id' => $registration->id,
            'mosque_name' => $registration->mosque_name,
            'manager_name' => $registration->manager_name,
            'whatsapp' => $registration->whatsapp,
            'whatsapp_url' => $registration->whatsappUrl(),
            'governorate' => $registration->governorate->value,
            'governorate_label' => $registration->governorate->label(),
            'area' => $registration->area,
            'audience' => $registration->audience->value,
            'audience_label' => $registration->audience->label(),
            'notes' => $registration->notes,
            'status' => $registration->status->value,
            'status_label' => $registration->status->label(),
            'reviewer' => $registration->reviewer?->name,
            'reviewed_at' => $registration->reviewed_at?->toIso8601String(),
            'created_at' => $registration->created_at?->toIso8601String(),
        ];
    }
}
