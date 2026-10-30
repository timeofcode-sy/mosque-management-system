<?php

namespace App\Actions;

use App\Models\User;
use App\Support\AccountAdministration;
use App\Support\Demo;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 🔄 1.1.0 — حذفُ حسابٍ إداري من «المستخدمون والأدوار»، بقاعدة AccountAdministration: من يديره وحده، ولا نفسَه، ولا
 * الحسابَ الأساسيّ للمبرمج.
 *
 * حذفٌ حقيقي: كلُّ ما يشير إلى `users` يصير `null` عند الحذف (`nullOnDelete`)، فيبقى ما كتبه الحسابُ في السجلّ بلا
 * اسمه. وحساباتُ الأستاذ وولي الأمر والطالب لا تُحذف من هنا: تتبع سجلّاتها.
 */
class DeleteUser
{
    public function handle(User $actor, User $user): void
    {
        if ($actor->is($user)) {
            throw new RuntimeException('لا يمكنك حذف حسابك.');
        }

        if (AccountAdministration::isPrimary($user)) {
            throw new RuntimeException('الحسابُ الأساسيّ للمبرمج لا يُحذف.');
        }

        if (! $user->isAdministrative()) {
            throw new RuntimeException('حسابُ الأستاذ أو ولي الأمر أو الطالب يتبع سجلَّه ولا يُحذف من هنا.');
        }

        AccountAdministration::assertManages($actor, $user);

        if (Demo::protects($user)) {
            throw new RuntimeException(Demo::LOCKED);
        }

        DB::transaction(function () use ($user): void {
            // إسناداتُه في المعاهد كلّها لا في المعهد العامل وحده (علاقةُ spatie مقيّدةٌ بالفريق).
            DB::table(config('permission.table_names.model_has_roles'))
                ->where('model_type', $user->getMorphClass())
                ->where(config('permission.column_names.model_morph_key'), $user->getKey())
                ->delete();

            $user->tokens()->delete();
            $user->delete();
        });
    }
}
