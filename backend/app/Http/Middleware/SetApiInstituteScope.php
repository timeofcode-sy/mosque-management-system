<?php

namespace App\Http\Middleware;

use App\Support\ApiScope;
use App\Support\InstituteGuard;
use Closure;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * يحسم معهد المستخدم المصادَق بتوكن Sanctum ويضبط مفتاح الفريق في Spatie قبل أي
 * فحص صلاحية لاحق (middleware role:/permission:) — بلا هذا يفشل كل فحص صلاحية
 * على مستخدم أُسندت أدواره ضمن معهد بعينه.
 */
class SetApiInstituteScope
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $institute = ApiScope::for($request->user())->institute();
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        // ✅ م.11.5 — المعهدُ الموقوفُ أو المؤرشف لا يدخله أهلُه، والفريقُ يدخله. والتوكنُ يبقى: إن فُعّل المعهدُ عاد
        // الجهازُ إلى عمله بلا دخولٍ جديد.
        if (! $institute->isOperational() && ! $request->user()->hasGlobalRole()) {
            return response()->json([
                'message' => $institute->blockedMessage(),
                'code' => 'institute_'.$institute->status->value,
            ], 403);
        }

        // حاملُ الدور العابر يدير المعاهدَ كلَّها، فلا يُحصر في واحد.
        return InstituteGuard::within(
            $request->user()->hasGlobalRole() ? null : $institute->id,
            fn () => $next($request),
        );
    }
}
