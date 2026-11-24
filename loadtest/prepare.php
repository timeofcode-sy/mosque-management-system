<?php

/**
 * يجهّز نسخةَ العرض لاختبار الحمل: حساباتُ لوحةٍ ورموزُ تطبيقاتٍ لكل دور، في ملفّ JSON يقرؤه k6.
 *
 *   php loadtest/prepare.php <مسار الباك إند> <ملف الإخراج> [عدد المعاهد]
 *
 * 🔴 لا يعمل إلا على نسخة عرض (NUZULN_DEMO=true): يُنشئ مئات الحسابات ويصدر رموزاً.
 *
 * لماذا حساباتٌ إضافية؟ لأن السقوف تعمل: دخولُ اللوحة خمسٌ في الدقيقة لكل اسم، والـ API ستّمئة
 * طلبٍ في الدقيقة لكل حساب. ألفُ مستخدمٍ وهميٍّ على ثلاثة عشر أستاذاً يصطدمون بالسقف لا بحدود
 * الخادم — والاختبارُ يقيس الخادم. فلكل مستخدمٍ وهميٍّ حسابُه كما في الواقع.
 *
 * ✅ م.11.9c — **عددُ المعاهد** (الوسيطُ الثالث): يُكمل نسخةَ العرض إلى هذا العدد بمعاهدَ مصطنعة بحجم المعهد
 * النموذجي في الخطة (10 حلقات، 20 أستاذاً، 200 طالب بأوليائهم) عبر مصنّف استيراد — فيُنشأ لكلٍّ ملفُّه في
 * `per_institute`. ثم تُجمع الرموزُ من ملف كل معهد، ولكل حساب برنامج إدارةٍ موضعُ سحبه في تيّار معهده.
 */

use App\Actions\ImportInstitute;
use App\Enums\TeacherRole;
use App\Models\ChangeLog;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Guardian;
use App\Models\Institute;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Support\Demo;
use App\Support\InstituteDatabase;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

[$script, $backend, $output, $targetInstitutes] = $argv + [null, null, null, null];

if ($backend === null || $output === null) {
    fwrite(STDERR, "usage: php loadtest/prepare.php <backend> <out.json> [institutes]\n");
    exit(2);
}

require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! Demo::enabled()) {
    fwrite(STDERR, "Refusing: this is not a demo installation (NUZULN_DEMO is off).\n");
    exit(1);
}

const WEB_USERS = 400;
const EXTRA_TEACHERS = 250;
// ما يُجمع من كل معهد: يكفي k6 ليوزّع مستخدميه على المعاهد كلِّها، ولا يُضخّم ملفَّ الرموز.
const STUDENTS_PER_INSTITUTE = 15;
const GUARDIANS_PER_INSTITUTE = 15;

$password = Demo::password();
$hash = Hash::make($password);
$registrar = App::make(PermissionRegistrar::class);
$databases = App::make(InstituteDatabase::class);

/**
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
$inFile = fn (Institute $institute, Closure $callback): mixed => InstituteDatabase::isPerInstitute()
    ? $databases->run($institute, $callback)
    : $callback();

/**
 * مصنّفُ معهدٍ مصطنع بحجم الخطة: 10 حلقات، و20 أستاذاً، و200 طالب (كلُّ أخوين بوليّ أمرٍ واحد).
 *
 * @return array<string, list<list<?string>>>
 */
$syntheticWorkbook = function (int $number): array {
    $teachers = [['الاسم', 'الجوال']];
    $circles = [['الحلقة', 'الدوام', 'الأستاذ', 'الطاقة', 'مفعّلة', 'الترتيب']];
    $students = [['المرجع', 'الاسم', 'اسم الأب', 'الكنية', 'رمز الأب', 'الحلقة']];

    for ($t = 1; $t <= 20; $t++) {
        $teachers[] = ["أستاذ {$t}", sprintf('09%08d', $number * 100 + $t)];
    }

    for ($c = 1; $c <= 10; $c++) {
        $circles[] = ["حلقة {$c}", 'المسائي', "أستاذ {$c}", '25', 'نعم', (string) $c];
    }

    for ($s = 1; $s <= 200; $s++) {
        $family = intdiv($s + 1, 2);
        $students[] = [sprintf('ط%03d', $s), "طالب {$s}", "أب {$family}", 'الاختبار', "أ{$family}", 'حلقة '.(($s - 1) % 10 + 1)];
    }

    return [
        'المعهد' => [
            ['البند', 'القيمة'],
            ['الاسم', sprintf('معهد الحمل %03d', $number)],
            ['الدورة', 'دورة الحمل'],
            ['بداية الدورة', now()->subMonth()->toDateString()],
            ['نهاية الدورة', now()->addMonths(2)->toDateString()],
        ],
        'الدوامات' => [
            ['الدوام', 'البداية', 'النهاية', 'الأيام'],
            ['المسائي', '16:00', '18:00', 'السبت، الأحد، الإثنين، الثلاثاء، الأربعاء، الخميس'],
        ],
        'الأساتذة' => $teachers,
        'الحلقات' => $circles,
        'الطلاب' => $students,
    ];
};

$existing = Institute::query()->count();

for ($number = $existing + 1; $number <= (int) $targetInstitutes; $number++) {
    $result = App::make(ImportInstitute::class)->handle($syntheticWorkbook($number), withoutPasswords: true);

    if ($result['errors'] !== []) {
        fwrite(STDERR, "institute {$number}: ".implode(' | ', $result['errors'])."\n");
        exit(1);
    }

    // الدورةُ المستوردة جارية: عليها يقرأ الأستاذُ حلقاتِه وجلسةَ يومه.
    $inFile($result['institute'], fn () => $result['institute']->courses()->update(['is_current' => true]));
    fwrite(STDOUT, "institute {$number}/{$targetInstitutes}\r");
}

DB::table('personal_access_tokens')->where('name', 'k6')->delete();

$institutes = Institute::query()->orderBy('id')->get();

// حساباتُ اللوحة: مديرو معاهد موزَّعون على المعاهد كلِّها.
$web = [];
for ($i = 1; $i <= WEB_USERS; $i++) {
    $username = sprintf('k6web%04d', $i);
    $institute = $institutes[$i % $institutes->count()];
    $user = User::query()->where('username', $username)->first();

    if ($user === null) {
        $user = User::query()->forceCreate([
            'username' => $username, 'first_name' => 'اختبار', 'last_name' => "لوحة {$i}",
            'password' => $hash, 'is_active' => true,
        ]);
        $registrar->setPermissionsTeamId($institute->id);
        $user->assignRole('admin');
    }

    $web[] = ['username' => $username, 'password' => $password];
}

// أساتذةٌ مساعدون على الحلقات الجارية لمعاهد العرض الأولى: حساباتُهم تولد مع سجلّاتهم (GenerateAccount).
$first = $institutes->first();
$inFile($first, function () use ($first): void {
    $circles = CourseCircle::query()->whereHas('course', fn ($query) => $query->where('is_current', true))->with('circle')->get();
    $existingTeachers = Teacher::query()->where('notes', 'k6')->count();

    for ($i = $existingTeachers; $i < EXTRA_TEACHERS && $circles->isNotEmpty(); $i++) {
        $circle = $circles[$i % $circles->count()];
        $teacher = Teacher::factory()->create(['institute_id' => $circle->circle->institute_id ?? $first->id, 'notes' => 'k6']);
        CourseCircleTeacher::create([
            'course_circle_id' => $circle->id, 'teacher_id' => $teacher->id,
            'role' => TeacherRole::Assistant, 'joined_on' => now()->subMonth()->toDateString(),
        ]);
    }
});

$token = fn (?int $userId): ?string => $userId === null ? null : User::query()->find($userId)?->createToken('k6')->plainTextToken;

$teachers = $guardians = $students = $admins = [];

foreach ($institutes as $institute) {
    // معرّفاتُ الحسابات من ملف المعهد، والرموزُ في المركزية بعد الخروج منه.
    $rows = $inFile($institute, fn (): array => [
        'teachers' => Teacher::query()->whereNotNull('user_id')->pluck('user_id')->all(),
        'guardians' => Guardian::query()->whereNotNull('user_id')->whereHas('students')->with('students')->limit(GUARDIANS_PER_INSTITUTE)->get()
            ->map(fn (Guardian $guardian): array => ['user' => $guardian->user_id, 'child' => $guardian->students->first()->uuid])->all(),
        'students' => Student::query()->whereNotNull('user_id')->limit(STUDENTS_PER_INSTITUTE)->pluck('user_id')->all(),
        'since' => max(0, (int) ChangeLog::query()->max('id') - 300),
    ]);

    foreach ($rows['teachers'] as $userId) {
        $teachers[] = ['token' => $token($userId)];
    }

    foreach ($rows['guardians'] as $guardian) {
        $guardians[] = ['token' => $token($guardian['user']), 'child' => $guardian['child']];
    }

    foreach ($rows['students'] as $userId) {
        $students[] = ['token' => $token($userId)];
    }

    // مديرُ المعهد لبرنامج الإدارة: أوّلُ حسابِ لوحةٍ أُسند إليه.
    $adminId = DB::table('model_has_roles')
        ->where(config('permission.column_names.team_foreign_key'), $institute->id)
        ->where('model_type', (new User)->getMorphClass())
        ->value('model_id');

    if ($adminId !== null) {
        $admins[] = ['token' => $token((int) $adminId), 'since' => $rows['since']];
    }
}

$data = [
    'generated_at' => now()->toIso8601String(),
    'layout' => InstituteDatabase::layout(),
    'institutes' => $institutes->count(),
    'since' => 0,
    'web' => $web,
    'teachers' => array_values(array_filter($teachers, fn (array $row): bool => $row['token'] !== null)),
    'guardians' => array_values(array_filter($guardians, fn (array $row): bool => $row['token'] !== null)),
    'students' => array_values(array_filter($students, fn (array $row): bool => $row['token'] !== null)),
    'admins' => array_values(array_filter($admins, fn (array $row): bool => $row['token'] !== null)),
];

file_put_contents($output, json_encode($data, JSON_UNESCAPED_UNICODE));

printf("%s · institutes %d · web %d · teachers %d · guardians %d · students %d · admins %d -> %s\n",
    $data['layout'], $data['institutes'], count($web), count($data['teachers']), count($data['guardians']),
    count($data['students']), count($data['admins']), $output);
