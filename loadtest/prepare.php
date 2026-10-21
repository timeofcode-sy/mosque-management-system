<?php

/**
 * يجهّز نسخةَ العرض لاختبار الحمل: حساباتُ لوحةٍ ورموزُ تطبيقاتٍ لكل دور، في ملفّ JSON يقرؤه k6.
 *
 *   php loadtest/prepare.php <مسار الباك إند> <ملف الإخراج>
 *
 * 🔴 لا يعمل إلا على نسخة عرض (NUZULN_DEMO=true): يُنشئ مئات الحسابات ويصدر رموزاً.
 *
 * لماذا حساباتٌ إضافية؟ لأن السقوف تعمل: دخولُ اللوحة خمسٌ في الدقيقة لكل اسم، والـ API ستّمئة
 * طلبٍ في الدقيقة لكل حساب. ألفُ مستخدمٍ وهميٍّ على ثلاثة عشر أستاذاً يصطدمون بالسقف لا بحدود
 * الخادم — والاختبارُ يقيس الخادم. فلكل مستخدمٍ وهميٍّ حسابُه كما في الواقع.
 */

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
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

[$script, $backend, $output] = $argv + [null, null, null];

if ($backend === null || $output === null) {
    fwrite(STDERR, "usage: php loadtest/prepare.php <backend> <out.json>\n");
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

$password = Demo::password();
$hash = Hash::make($password);
$registrar = App::make(PermissionRegistrar::class);

DB::table('personal_access_tokens')->where('name', 'k6')->delete();

$institutes = Institute::query()->orderBy('id')->get();

// حساباتُ اللوحة: مديرو معاهد موزَّعون على المعاهد الثلاثة.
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

// أساتذةٌ مساعدون على الحلقات الجارية: حساباتُهم تولد مع سجلّاتهم (GenerateAccount).
$circles = CourseCircle::query()->whereHas('course', fn ($query) => $query->where('is_current', true))->with('circle')->get();
$existing = Teacher::query()->where('notes', 'k6')->count();
for ($i = $existing; $i < EXTRA_TEACHERS; $i++) {
    $circle = $circles[$i % $circles->count()];
    $teacher = Teacher::factory()->create(['institute_id' => $circle->circle->institute_id, 'notes' => 'k6']);
    CourseCircleTeacher::create([
        'course_circle_id' => $circle->id, 'teacher_id' => $teacher->id,
        'role' => TeacherRole::Assistant, 'joined_on' => now()->subMonth()->toDateString(),
    ]);
}

$token = fn (?User $user): ?string => $user?->createToken('k6')->plainTextToken;

$teachers = Teacher::query()->whereNotNull('user_id')->with('user')->get()
    ->map(fn (Teacher $teacher) => ['token' => $token($teacher->user)])->values()->all();

$guardians = Guardian::query()->whereNotNull('user_id')->with(['user', 'students'])->get()
    ->filter(fn (Guardian $guardian) => $guardian->students->isNotEmpty())
    ->map(fn (Guardian $guardian) => ['token' => $token($guardian->user), 'child' => $guardian->students->first()->uuid])
    ->values()->all();

$students = Student::query()->whereNotNull('user_id')->with('user')->get()
    ->map(fn (Student $student) => ['token' => $token($student->user)])->values()->all();

$admins = User::query()->whereIn('username', ['admin1000', 'admin2000', 'admin3000'])->get()
    ->map(fn (User $user) => ['token' => $token($user)])->values()->all();

$data = [
    'generated_at' => now()->toIso8601String(),
    'since' => max(0, (int) ChangeLog::query()->max('id') - 300),
    'web' => $web,
    'teachers' => $teachers,
    'guardians' => $guardians,
    'students' => $students,
    'admins' => $admins,
];

file_put_contents($output, json_encode($data, JSON_UNESCAPED_UNICODE));

printf("web %d · teachers %d · guardians %d · students %d · admins %d -> %s\n",
    count($web), count($teachers), count($guardians), count($students), count($admins), $output);
