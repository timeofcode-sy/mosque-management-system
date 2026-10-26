<?php

use App\Enums\StudentStatus;
use App\Enums\SyncOperation;
use App\Models\Student;
use App\Support\SyncRecorder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * حالاتُ الطالب ثلاث: نشط ومفصول ومنسحب.
 *
 * الموقوفُ يصير مفصولاً، والمتخرّجُ منسحباً، و`left` (حالةُ «منقطع» في تطبيق الإدارة، ولم تكن حالةً في
 * الخادم) منسحباً. التحديثُ جماعيٌّ لأن النموذج لا يقرأ القيمَ السابقة، ثم يُكتب كلُّ صفٍّ في change_log
 * فتصل التطبيقاتِ قيمتُه الجديدة.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = collect();

        foreach (StudentStatus::LEGACY as $legacy => $status) {
            $rows = DB::table('students')->where('status', $legacy)->pluck('id');
            DB::table('students')->whereIn('id', $rows)->update(['status' => $status->value]);
            $ids = $ids->merge($rows);
        }

        Student::withTrashed()->whereIn('id', $ids)->lazyById()->each(
            fn (Student $student) => app(SyncRecorder::class)->record($student, SyncOperation::Update),
        );
    }

    public function down(): void
    {
        // لا رجعة: لا يُعرف أيُّ المنسحبين كان متخرّجاً.
    }
};
