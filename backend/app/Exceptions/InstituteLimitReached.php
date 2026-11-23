<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * ✅ م.11.5 — بلغ المعهدُ حدَّه (InstituteLimits): لا طالبَ أو أستاذَ أو حلقةَ أو مشرفَ جديد.
 *
 * RuntimeException لأنها لغةُ رفضٍ في المشروع كلِّه: اللوحةُ تعرضها تنبيهاً (Flux::toast)، و SyncPush يعدّها رفضاً
 * دائماً لا عابراً فلا يعيد الجهازُ المحاولةَ عبثاً، والـ API يردّها 422 برسالتها ورمزها.
 */
class InstituteLimitReached extends RuntimeException
{
    public function __construct(public readonly string $limit, string $message)
    {
        parent::__construct($message);
    }

    public function render(Request $request): ?JsonResponse
    {
        if (! $request->expectsJson()) {
            return null;
        }

        return response()->json([
            'message' => $this->getMessage(),
            'code' => 'institute_limit',
            'limit' => $this->limit,
        ], 422);
    }
}
