<?php

namespace App\Actions;

use App\Models\StudentBadge;
use App\Models\User;
use Illuminate\Validation\UnauthorizedException;

/**
 * سحبُ وسامٍ — م.10.1. حذفٌ ليّن: يصل الأجهزةَ حذفاً، **ولا يُعاد آلياً** بعده (القيدُ الفريد
 * يشمل المحذوف)، فما سحبه المعهد عن خطأٍ في البيانات لا يرجع في المسح الليلي.
 *
 * يسحب حاملُ `badges.manage` أيَّ وسام، ومن منح وساماً يدوياً يسحب ما منحه هو.
 */
class RevokeStudentBadge
{
    public function handle(StudentBadge $award, User $actor): void
    {
        $ownManual = $award->awarded_by !== null && $award->awarded_by === $actor->id && $actor->can('badges.award');

        if (! $actor->can('badges.manage') && ! $ownManual) {
            throw new UnauthorizedException('لا تملك سحب هذا الوسام.');
        }

        $award->delete();
    }
}
