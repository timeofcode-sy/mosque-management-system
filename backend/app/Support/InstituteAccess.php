<?php

namespace App\Support;

use App\Models\Institute;
use App\Models\User;

/**
 * ✅ م.11.5 — هل يدخل صاحبُ الحساب وكلُّ معاهده موقوفة؟
 *
 * حاملُ الدور العابر (الفريق) يدخل دائماً، والحسابُ بلا معهد يدخل ثم يُردّ عند أوّل نقطة بيانات كما كان. ومن له معهدٌ
 * واحدٌ يعمل يدخل — وتنقله اللوحةُ إليه (EnsureInstituteIsOperational).
 */
class InstituteAccess
{
    /**
     * رسالةُ المنع، أو null إن لم يُمنع.
     */
    public static function loginBlockedMessage(User $user): ?string
    {
        if ($user->hasGlobalRole()) {
            return null;
        }

        $ids = $user->instituteIds();

        if ($ids === []) {
            return null;
        }

        $institutes = Institute::query()->whereIn('id', $ids)->orderBy('id')->get();

        if ($institutes->isEmpty() || $institutes->contains(fn (Institute $institute): bool => $institute->isOperational())) {
            return null;
        }

        return $institutes->first()->blockedMessage();
    }
}
