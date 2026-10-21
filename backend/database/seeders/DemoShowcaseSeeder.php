<?php

namespace Database\Seeders;

use App\Enums\AppTarget;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\GuardianRelation;
use App\Enums\PrayerAnchor;
use App\Enums\ProgressStatus;
use App\Enums\TeacherRole;
use App\Models\AppInstall;
use App\Models\AppRelease;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\CourseCircleTeacher;
use App\Models\Device;
use App\Models\Enrollment;
use App\Models\GuardianStudent;
use App\Models\Institute;
use App\Models\JuzExam;
use App\Models\Shift;
use App\Models\ShiftDay;
use App\Models\Student;
use App\Models\StudentCurriculumProgress;
use App\Models\SyncConflict;
use App\Models\SyncDevice;
use App\Models\User;
use App\Support\Demo;
use App\Support\ShiftSchedule;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * ما ينقص المعهدَ التجريبيَّ ليمتلئ كلُّ صفحةٍ في نسخة العرض — فوق DemoInstituteSeeder:
 * دورةٌ سابقة وأخرى قادمة، ودوامٌ بعد العشاء بمواقيت الصلاة، واختباراتُ سبر، وأجهزةٌ مزامِنة،
 * وتعارضات، وتحديثاتُ تطبيقات، وحساباتُ العرض بأسمائها الثابتة (App\Support\Demo).
 */
class DemoShowcaseSeeder extends Seeder
{
    public function run(Institute $institute): void
    {
        App::make(PermissionRegistrar::class)->setPermissionsTeamId($institute->id);

        $admin = User::where('username', 'admin1000')->firstOrFail();

        $this->seedCourses($institute);
        $this->seedPrayerShift($institute);
        $this->seedJuzExams($institute, $admin);
        $this->seedDevices($institute);
        $this->seedConflicts($institute, $admin);
        $this->seedAppReleases(User::where('username', 'dev1000')->firstOrFail());
        $this->seedShowcaseAccounts($institute);
    }

    /** «الدورات» بحالاتها الثلاث: المؤرشفة قبلها، والجارية، والمسوّدة القادمة. */
    private function seedCourses(Institute $institute): void
    {
        $year = Carbon::today()->year;

        Course::factory()->create([
            'institute_id' => $institute->id,
            'name' => 'الدورة الصيفية '.($year - 1),
            'starts_on' => Carbon::today()->subYear()->startOfMonth(),
            'ends_on' => Carbon::today()->subMonths(9)->endOfMonth(),
            'status' => CourseStatus::Archived,
            'is_current' => false,
            'notes' => 'دورةٌ مكثّفة في العطلة الصيفية، ختم فيها ثلاثة طلاب.',
        ]);

        Course::factory()->create([
            'institute_id' => $institute->id,
            'name' => 'الدورة الصيفية '.$year,
            'starts_on' => Carbon::today()->addMonths(3)->startOfMonth(),
            'ends_on' => Carbon::today()->addMonths(5)->endOfMonth(),
            'status' => CourseStatus::Draft,
            'is_current' => false,
        ]);
    }

    /** دوامٌ يتبع الصلاة: بعد العشاء بربع ساعة ولمدّة ساعة، الجمعة والسبت. */
    private function seedPrayerShift(Institute $institute): void
    {
        $course = $institute->courses()->current()->firstOrFail();

        $shift = new Shift([
            'course_id' => $course->id,
            'name' => 'دوام ما بعد العشاء',
            'starts_anchor' => PrayerAnchor::Isha,
            'starts_offset' => 15,
            'ends_anchor' => ShiftSchedule::DURATION,
            'ends_offset' => 60,
            'sort_order' => 2,
            'is_active' => true,
        ]);
        // الساعتان تقريبُ اليوم لمن لم يُحدَّث بعد، كما يكتبهما SaveShift.
        ShiftSchedule::stampTimes($shift);
        $shift->save();

        foreach ([5, 6] as $weekday) {
            ShiftDay::factory()->create(['shift_id' => $shift->id, 'weekday' => $weekday]);
        }
    }

    /** سجلُّ السبر: لكل جزءٍ حفظه الطالب اختبارٌ بدرجة، وبعضُها دون حدّ النجاح. */
    private function seedJuzExams(Institute $institute, User $admin): void
    {
        $memorized = StudentCurriculumProgress::query()
            ->whereIn('status', [ProgressStatus::Memorized, ProgressStatus::Mastered])
            ->whereHas('student', fn ($query) => $query->where('institute_id', $institute->id))
            ->whereHas('curriculumItem', fn ($query) => $query->where('code', 'like', 'juz-%'))
            ->with('curriculumItem')
            ->inRandomOrder()
            ->limit(60)
            ->get();

        foreach ($memorized as $progress) {
            $enrollment = Enrollment::query()
                ->where('student_id', $progress->student_id)
                ->where('status', EnrollmentStatus::Active)
                ->first();
            $teacher = $enrollment === null ? null : CourseCircleTeacher::query()
                ->where('course_circle_id', $enrollment->course_circle_id)
                ->where('role', TeacherRole::Main)
                ->with('teacher')
                ->first()?->teacher;

            JuzExam::create([
                'student_id' => $progress->student_id,
                'curriculum_item_id' => $progress->curriculum_item_id,
                'juz' => (int) Str::after((string) $progress->curriculumItem->code, 'juz-'),
                'score' => fake()->randomElement([98, 95, 92, 90, 88, 85, 82, 78, 74, 65, 58]),
                'examined_on' => Carbon::today()->subDays(fake()->numberBetween(1, 40)),
                'course_circle_id' => $enrollment?->course_circle_id,
                'teacher_id' => $teacher?->id,
                'recorded_by' => $teacher?->user_id ?? $admin->id,
                'notes' => fake()->boolean(30) ? fake()->randomElement(['أتقن المتشابهات.', 'يحتاج مراجعة الربع الأخير.', 'تجويدٌ حسن وحفظٌ متين.']) : null,
            ]);
        }
    }

    /** شاشة الأجهزة: أجهزةُ الأساتذة والإدارة وأولياء الأمور والطلاب التي زامنت مؤخّراً. */
    private function seedDevices(Institute $institute): void
    {
        $phones = [
            ['Samsung', 'samsung', 'SM-A546E', '14', 34], ['Xiaomi', 'Redmi', 'Redmi Note 12', '13', 33],
            ['OPPO', 'OPPO', 'CPH2471', '13', 33], ['Samsung', 'samsung', 'SM-A155F', '14', 34],
            ['realme', 'realme', 'RMX3710', '14', 34], ['Huawei', 'HUAWEI', 'MAR-LX1A', '10', 29],
        ];

        $users = collect()
            ->merge($institute->teachers()->whereNotNull('user_id')->limit(6)->get()->map(fn ($teacher) => [$teacher->user_id, 'teacher']))
            ->merge($institute->guardians()->whereNotNull('user_id')->limit(6)->get()->map(fn ($guardian) => [$guardian->user_id, 'guardian']))
            ->merge(Student::query()->where('institute_id', $institute->id)->whereNotNull('user_id')->limit(4)->get()->map(fn ($student) => [$student->user_id, 'student']))
            ->push([User::where('username', 'admin1000')->value('id'), 'admin_desktop'])
            ->push([User::where('username', 'admin1000')->value('id'), 'admin_mobile']);

        foreach ($users as $index => [$userId, $app]) {
            $desktop = $app === 'admin_desktop';
            [$manufacturer, $brand, $model, $os, $sdk] = $phones[$index % count($phones)];
            $uuid = (string) Str::uuid();
            $seen = Carbon::now()->subMinutes(fake()->numberBetween(3, 60 * 72));

            SyncDevice::create([
                'device_uuid' => $uuid,
                'user_id' => $userId,
                'app' => $app,
                'last_pulled_seq' => fake()->numberBetween(1500, 4000),
                'last_pushed_at' => in_array($app, ['teacher', 'admin_desktop', 'admin_mobile'], true) ? $seen : null,
                'last_pulled_at' => $seen,
                'app_version' => '1.0.0-beta.10',
                'platform' => $desktop ? 'windows' : 'android',
                'app_build' => 10,
                'device_type' => $desktop ? 'desktop' : 'phone',
                'manufacturer' => $desktop ? 'Dell' : $manufacturer,
                'brand' => $desktop ? 'Dell' : $brand,
                'model' => $desktop ? 'OptiPlex 3080' : $model,
                'os_version' => $desktop ? 'Windows 11 23H2' : "Android {$os}",
                'sdk_int' => $desktop ? null : $sdk,
                'screen' => $desktop ? '1920x1080' : '1080x2400',
                'locale' => 'ar_SY',
                'memory_mb' => $desktop ? 16384 : fake()->randomElement([4096, 6144, 8192]),
                'is_physical' => true,
            ]);

            if (! $desktop) {
                Device::create([
                    'user_id' => $userId,
                    'fcm_token' => 'demo-'.Str::random(40),
                    'app' => $app,
                    'platform' => 'android',
                    'last_seen_at' => $seen,
                ]);
            }

            AppInstall::create([
                'device_uuid' => $uuid,
                'target' => match ($app) {
                    'admin_desktop' => AppTarget::AdminDesktop,
                    'admin_mobile' => AppTarget::AdminAndroid,
                    default => AppTarget::Mobile,
                },
                'build_number' => fake()->randomElement([9, 10, 10, 10]),
                'version' => '1.0.0-beta.10',
                'last_checked_at' => $seen,
            ]);
        }
    }

    /** التعارضات: تفقّدٌ كتبه جهازان، فأبقى الخادمُ قيمتَه — بعضُها روجع وبعضُها ينتظر. */
    private function seedConflicts(Institute $institute, User $admin): void
    {
        $attendances = Attendance::query()
            ->whereHas('attendanceSession.courseCircle.circle', fn ($query) => $query->where('institute_id', $institute->id))
            ->inRandomOrder()
            ->limit(6)
            ->get();

        foreach ($attendances as $index => $attendance) {
            $server = $attendance->toArray();
            $client = [...$server, 'status' => $attendance->status->value === 'present' ? 'absent' : 'present', 'note' => null];
            $reviewed = $index < 2;

            SyncConflict::create([
                'institute_id' => $institute->id,
                'table_name' => 'attendances',
                'row_uuid' => $attendance->uuid,
                'server_payload' => $server,
                'client_payload' => $client,
                'resolution' => 'server_wins',
                'device_uuid' => SyncDevice::query()->where('app', 'teacher')->inRandomOrder()->value('device_uuid'),
                'reviewed_by' => $reviewed ? $admin->id : null,
                'resolved_at' => $reviewed ? Carbon::now()->subDays(2) : null,
            ]);
        }
    }

    /** «تحديثات التطبيقات»: النسخُ المنشورة لكل تطبيق، وآخرُها مسوّدة لم تُنشر. */
    private function seedAppReleases(User $developer): void
    {
        $notes = "تصدير تقرير التفقّد من تطبيق الإدارة بشكل الموقع.\nصور الطلاب في التطبيقات كلها.\nالدوام المرتبط بأوقات الصلاة.";

        foreach ([AppTarget::Mobile, AppTarget::AdminAndroid, AppTarget::AdminDesktop] as $target) {
            foreach ([9 => Carbon::now()->subDays(3), 10 => Carbon::now()->subDay(), 11 => null] as $build => $published) {
                AppRelease::create([
                    'target' => $target,
                    'version' => $target === AppTarget::AdminDesktop ? '1.0.0' : "1.0.0-beta.{$build}",
                    'build_number' => $build,
                    'title' => $published === null ? 'قيد التجربة' : null,
                    'notes' => $notes,
                    'is_mandatory' => $build === 10 && $target === AppTarget::Mobile,
                    'external_url' => 'https://'.config('nuzuln.domain')."/downloads/{$target->value}-{$build}",
                    'published_at' => $published,
                    'created_by' => $developer->id,
                ]);
            }
        }
    }

    /**
     * حساباتُ العرض بأسمائها الثابتة وكلمةٍ واحدة (App\Support\Demo::ACCOUNTS): الإداريةُ مبذورةٌ
     * بأسمائها، ومشرفٌ يُنشأ ههنا، والأستاذُ ووليُّ الأمر والطالبُ تُعاد تسميةُ حساباتهم المولَّدة
     * من أوّل حلقة — فيُفتح كلُّ تطبيقٍ ولوحةٍ على بياناتٍ حقيقيةِ الشكل.
     */
    private function seedShowcaseAccounts(Institute $institute): void
    {
        $password = Demo::password();

        User::factory()->create([
            'username' => 'supervisor1000',
            'first_name' => 'مشرف',
            'last_name' => 'الحلقات',
        ])->assignRole('supervisor');

        $firstCircle = $institute->courses()->current()->firstOrFail()->courseCircles()->orderBy('id')->firstOrFail();
        $teacher = CourseCircleTeacher::query()
            ->where('course_circle_id', $firstCircle->id)
            ->where('role', TeacherRole::Main)
            ->firstOrFail()
            ->teacher;
        $student = Student::query()
            ->whereHas('enrollments', fn ($query) => $query->where('course_circle_id', $firstCircle->id)->where('status', EnrollmentStatus::Active))
            ->whereNotNull('user_id')
            ->orderBy('id')
            ->firstOrFail();
        $guardian = GuardianStudent::query()
            ->where('student_id', $student->id)
            ->where('relation', GuardianRelation::Father)
            ->firstOrFail()
            ->guardian;

        foreach (['teacher1000' => $teacher->user, 'student1000' => $student->user, 'guardian1000' => $guardian->user] as $username => $user) {
            $user?->forceFill(['username' => $username, 'password' => $password, 'generated_password' => $password])->save();
        }

        User::query()
            ->whereIn('username', ['dev1000', 'sadmin1000', 'rsupervisor1000', 'admin1000', 'admin2000', 'admin3000', 'supervisor1000'])
            ->get()
            ->each(fn (User $user) => $user->forceFill(['password' => $password])->save());
    }
}
