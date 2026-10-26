<?php

namespace Tests\Feature\Database;

use App\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * المعرّفاتُ اليدوية القديمة تُستبدل برقم اسم المستخدم، ولو ساوى معرّفٌ جديدٌ معرّفاً قديماً لطالبٍ آخر،
 * ويُحسب الهجريُّ من تاريخ التسجيل.
 */
class TakeStudentIdsFromUsernamesMigrationTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    public function test_every_student_takes_the_number_of_its_username(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();

        $first = Student::factory()->create(['institute_id' => $this->institute->id]);
        $second = Student::factory()->create(['institute_id' => $this->institute->id]);
        $secondNumber = $second->registration_no;

        // الأوّلُ يحمل رقمَ الثاني يدوياً — المحوُ قبل الكتابة يمنع تصادمَ القيد الفريد.
        DB::table('students')->where('id', $second->id)->update(['registration_no' => 'A-7']);
        DB::table('students')->where('id', $first->id)->update(['registration_no' => $secondNumber, 'registration_date' => '2026-09-01', 'registration_date_hijri' => '1447/03/12']);

        $migration = require database_path('migrations/2026_10_26_120000_take_student_ids_from_usernames.php');
        $migration->up();

        foreach ([$first, $second] as $student) {
            $student->refresh();
            $this->assertSame('student'.$student->registration_no, $student->user->username);
        }

        $this->assertSame('1448/03/19', $first->registration_date_hijri);
    }
}
