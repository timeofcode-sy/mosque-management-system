<?php

namespace App\Observers;

use App\Models\CourseCircleTeacher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * حسابُ الدخول تابعٌ لسجلّ الأستاذ — والسلوك كلّه في GeneratesAccount.
 *
 * وحذفُ الأستاذ يُنهي إسناداته الجارية في الحلقات (`left_on` اليوم): كان الإسنادُ يبقى قائماً لأستاذٍ محذوف، فتسقط
 * صفحةُ الحلقة على اسمٍ لا صاحبَ له. والإنهاءُ بالنموذج لا باستعلامٍ جماعي، فيصل التطبيقاتِ في المزامنة.
 */
class TeacherObserver
{
    use GeneratesAccount {
        deleted as deleteAccount;
    }

    public function deleted(Model $record): void
    {
        $this->deleteAccount($record);

        CourseCircleTeacher::query()
            ->where('teacher_id', $record->getKey())
            ->whereNull('left_on')
            ->get()
            ->each(fn (CourseCircleTeacher $assignment) => $assignment->update(['left_on' => Carbon::today()->toDateString()]));
    }
}
