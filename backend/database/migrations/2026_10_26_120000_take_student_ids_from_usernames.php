<?php

use App\Models\Student;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * معرّفُ الطالب رقمُ اسم مستخدمه (student1042 ⇒ 1042)، والتاريخُ الهجري للتسجيل محسوبٌ من الميلادي.
 *
 * المعرّفاتُ القديمة كانت تُكتب يدوياً فاختلفت عن أسماء المستخدمين، فتُمحى كلُّها أولاً — `(institute_id,
 * registration_no)` فريد، ومعرّفٌ جديد قد يساوي معرّفاً قديماً لم يُستبدل بعد — ثم يُكتب كلٌّ من حسابه. والكتابةُ
 * بالنموذج لا جماعيّاً، فيُحسب الهجريُّ (Student::saving) ويصل التغييرُ التطبيقاتِ في المزامنة.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('students')->update(['registration_no' => null]);

        Student::withTrashed()->orderBy('id')->each(function (Student $student): void {
            $student->syncRegistrationNo();

            if ($student->registration_no === null && $student->registration_date !== null) {
                $student->save();
            }
        });
    }

    public function down(): void
    {
        // لا رجعة: المعرّفاتُ اليدوية القديمة لم تُحفظ.
    }
};
