<?php

namespace Tests\Feature\Database;

use App\Enums\StudentStatus;
use App\Models\ChangeLog;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * الحالاتُ السابقة تصير إحدى الثلاث، ويُكتب كلُّ صفٍّ تغيّر في change_log فتصل التطبيقاتِ.
 */
class ReduceStudentStatusesMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_statuses_become_dismissed_or_withdrawn_and_reach_the_apps(): void
    {
        $students = collect(['suspended', 'graduated', 'left', 'active', 'withdrawn'])->mapWithKeys(function (string $status): array {
            $student = Student::factory()->create();
            DB::table('students')->where('id', $student->id)->update(['status' => $status]);

            return [$status => $student];
        });
        ChangeLog::query()->delete();

        $migration = require database_path('migrations/2026_10_26_090000_reduce_student_statuses.php');
        $migration->up();

        $statusOf = fn (string $was): string => DB::table('students')->where('id', $students[$was]->id)->value('status');

        $this->assertSame(StudentStatus::Dismissed->value, $statusOf('suspended'));
        $this->assertSame(StudentStatus::Withdrawn->value, $statusOf('graduated'));
        $this->assertSame(StudentStatus::Withdrawn->value, $statusOf('left'));
        $this->assertSame(StudentStatus::Active->value, $statusOf('active'));
        $this->assertSame(StudentStatus::Withdrawn->value, $statusOf('withdrawn'));

        $this->assertEqualsCanonicalizing(
            [$students['suspended']->uuid, $students['graduated']->uuid, $students['left']->uuid],
            ChangeLog::query()->where('table_name', 'students')->pluck('row_uuid')->all(),
        );
    }
}
