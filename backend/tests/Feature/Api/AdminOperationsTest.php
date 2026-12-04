<?php

namespace Tests\Feature\Api;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\ExcuseStatus;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\TeacherRole;
use App\Models\AbsenceExcuse;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Institute;
use App\Models\PersonalTrait;
use App\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * أنواعُ عملياتِ الإدارة اليومية في `sync/push` — ✅ م.6.2.
 *
 * هذه هي الأربعةُ التي تُكتب **في المسجد بلا شبكة**، ولذلك مرّت بالطابور لا بـREST
 * ([PHASE-6-STAGES.MD §3.1]): تسجيلُ طالب، والتسجيلُ في حلقة، والنقلُ بينها،
 * ومراجعةُ إذن الغياب — والأخيرةُ هي الفجوةُ المسمّاة في [APPS-FEATURES.md §4.2]
 * البند 4: كان في الأنواع `excuse.submit` (تقديمٌ) بلا مراجعة.
 */
class AdminOperationsTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    private CourseCircle $courseCircle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
        $this->courseCircle = $this->makeCourseCircle('حلقة الفرقان');
    }

    public function test_a_supervisor_registers_a_student_offline_and_enrolls_them_in_one_batch(): void
    {
        $this->actingAsAdministrator($this->institute, 'supervisor');

        // معرّفُ الطالب يولّده الجهاز، فيصفّ التسجيلَ ثم التسجيلَ في حلقة معاً بلا
        // انتظار معرّفٍ من الخادم — نفسُ قاعدة الجلسة في م.5.3.
        $studentUuid = (string) Str::uuid7();

        $response = $this->postJson('/api/v1/sync/push', [
            'operations' => [
                [
                    'op_uuid' => (string) Str::uuid7(),
                    'type' => 'student.save',
                    'uuid' => $studentUuid,
                    'student' => [
                        'first_name' => 'محمد',
                        'father_name' => 'خالد',
                        'family_name' => 'المصري',
                        'gender' => 'male',
                        'status' => 'active',
                        'registration_no' => '1042',
                    ],
                    'guardians' => [
                        // نسخةٌ أقدم من التطبيق ترسل الاسم كاملاً، فيُقسم على أول فراغ.
                        'father' => ['full_name' => 'خالد المصري', 'phone' => '0900000000'],
                        'mother' => ['full_name' => 'هنادي الشيخ حسن', 'is_alive' => false],
                    ],
                ],
                [
                    'op_uuid' => (string) Str::uuid7(),
                    'type' => 'enrollment.save',
                    'student_uuid' => $studentUuid,
                    'course_circle_uuid' => $this->courseCircle->uuid,
                ],
            ],
        ])->assertOk();

        $this->assertCount(2, $response->json('applied'));
        $this->assertSame([], $response->json('conflicts'));

        $student = Student::query()->where('uuid', $studentUuid)->firstOrFail();

        $this->assertSame($this->institute->id, $student->institute_id);
        $this->assertSame('محمد', $student->first_name);
        // نسخةٌ قديمة من التطبيق ترسل معرّفاً ('1042')، والمعرّفُ رقمُ اسم المستخدم.
        $this->assertSame('student'.$student->registration_no, $student->user?->username);
        $this->assertNotSame('1042', $student->registration_no);
        $this->assertSame('خالد المصري', $student->father()?->full_name);
        $this->assertSame(['هنادي', 'الشيخ حسن'], [$student->mother()?->first_name, $student->mother()?->family_name]);
        // «الأم متوفاة» من استمارة التطبيق، والأبُ بلا المفتاح يبقى على حاله (حيّاً).
        $this->assertFalse($student->mother()->is_alive);
        $this->assertTrue($student->father()->is_alive);

        $this->assertDatabaseHas('enrollments', [
            'student_id' => $student->id,
            'course_circle_id' => $this->courseCircle->id,
            'status' => EnrollmentStatus::Active->value,
        ]);
    }

    public function test_a_sibling_confirmed_on_the_device_shares_the_registered_brother_guardians(): void
    {
        $this->actingAsAdministrator($this->institute, 'supervisor');

        $save = fn (string $firstName, array $extra = []): array => [
            'op_uuid' => (string) Str::uuid7(),
            'type' => 'student.save',
            'uuid' => (string) Str::uuid7(),
            'student' => [
                'first_name' => $firstName, 'father_name' => 'حسان',
                'family_name' => 'الأحمد', 'gender' => 'male', 'status' => 'active',
            ],
            'guardians' => [
                'father' => ['first_name' => 'حسان', 'family_name' => 'الأحمد', 'phone' => null],
                'mother' => ['first_name' => 'عائشة', 'family_name' => 'العلي'],
            ],
            ...$extra,
        ];

        $this->postJson('/api/v1/sync/push', ['operations' => [$save('محمد')]])->assertOk();

        $brother = Student::query()->where('first_name', 'محمد')->sole();
        $brother->father()->update(['phone' => '0951018624']);

        $outsider = Guardian::factory()->create();

        $this->postJson('/api/v1/sync/push', ['operations' => [$save('إبراهيم', [
            'sibling_guardian_uuids' => [
                'father' => $brother->father()->uuid,
                // وليٌّ من معهدٍ آخر لا يُربط، فتُنشأ للطالب أمٌّ جديدة.
                'mother' => $outsider->uuid,
            ],
        ])]])->assertOk()->assertJsonPath('conflicts', []);

        $ibrahim = Student::query()->where('first_name', 'إبراهيم')->sole();

        $this->assertTrue($ibrahim->father()->is($brother->father()));
        $this->assertSame('0951018624', $ibrahim->father()->phone);
        $this->assertFalse($ibrahim->mother()->is($brother->mother()));
        $this->assertFalse($ibrahim->mother()->is($outsider));
    }

    public function test_resending_student_save_with_the_same_uuid_edits_in_place(): void
    {
        $this->actingAsAdministrator($this->institute, 'supervisor');

        $studentUuid = (string) Str::uuid7();

        $save = fn (string $familyName): array => [
            'op_uuid' => (string) Str::uuid7(),
            'type' => 'student.save',
            'uuid' => $studentUuid,
            'student' => [
                'first_name' => 'محمد', 'father_name' => 'خالد',
                'family_name' => $familyName, 'gender' => 'male', 'status' => 'active',
            ],
        ];

        $this->postJson('/api/v1/sync/push', ['operations' => [$save('المصري')]])->assertOk();
        $this->postJson('/api/v1/sync/push', ['operations' => [$save('الحلبي')]])->assertOk();

        $this->assertSame(1, Student::query()->where('uuid', $studentUuid)->count());
        $this->assertSame('الحلبي', Student::query()->where('uuid', $studentUuid)->firstOrFail()->family_name);
    }

    /**
     * تطبيقُ الإدارة قبل 1.0.3 يرسل `left` و`suspended` و`graduated`: كانت تُكتب كما وصلت، و`left` ليست
     * حالةً فيُسقط الطالبُ كلَّ صفحةٍ تقرؤه. الآن تُقابَل بالحالات الثلاث، والمجهولةُ لا تمسّ الحالة.
     */
    public function test_student_save_maps_the_statuses_of_older_app_versions(): void
    {
        $this->actingAsAdministrator($this->institute, 'supervisor');

        $studentUuid = (string) Str::uuid7();

        $save = fn (string $status): array => [
            'op_uuid' => (string) Str::uuid7(),
            'type' => 'student.save',
            'uuid' => $studentUuid,
            'student' => [
                'first_name' => 'محمد', 'father_name' => 'خالد',
                'family_name' => 'المصري', 'gender' => 'male', 'status' => $status,
            ],
        ];

        $statusAfter = function (string $sent) use ($save, $studentUuid): StudentStatus {
            $this->postJson('/api/v1/sync/push', ['operations' => [$save($sent)]])->assertOk()->assertJsonPath('conflicts', []);

            return Student::query()->where('uuid', $studentUuid)->sole()->status;
        };

        $this->assertSame(StudentStatus::Withdrawn, $statusAfter('left'));
        $this->assertSame(StudentStatus::Dismissed, $statusAfter('suspended'));
        $this->assertSame(StudentStatus::Withdrawn, $statusAfter('graduated'));
        $this->assertSame(StudentStatus::Active, $statusAfter('active'));
        $this->assertSame(StudentStatus::Active, $statusAfter('expelled'));
        $this->assertSame(StudentStatus::Dismissed, $statusAfter('dismissed'));
    }

    public function test_student_save_resolves_traits_by_uuid_not_by_primary_key(): void
    {
        // الجهازُ لا يعرف المفاتيح الأساسية أصلاً: ما يصله في sync/pull معرّفاتٌ
        // عالمية وحدها.
        $trait = PersonalTrait::factory()->create(['institute_id' => $this->institute->id]);

        $this->actingAsAdministrator($this->institute, 'supervisor');

        $studentUuid = (string) Str::uuid7();

        $this->postJson('/api/v1/sync/push', [
            'operations' => [[
                'op_uuid' => (string) Str::uuid7(),
                'type' => 'student.save',
                'uuid' => $studentUuid,
                'student' => ['first_name' => 'أنس', 'father_name' => 'سعيد', 'family_name' => 'الدمشقي', 'gender' => 'male', 'status' => 'active'],
                'trait_uuids' => [$trait->uuid],
            ]],
        ])->assertOk()->assertJsonPath('conflicts', []);

        $student = Student::query()->where('uuid', $studentUuid)->firstOrFail();

        $this->assertDatabaseHas('student_trait', ['student_id' => $student->id, 'trait_id' => $trait->id]);
    }

    public function test_a_transfer_closes_the_old_enrollment_without_deleting_it(): void
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        Enrollment::factory()->create(['course_circle_id' => $this->courseCircle->id, 'student_id' => $student->id]);

        $destination = $this->makeCourseCircle('حلقة النور');

        $this->actingAsAdministrator($this->institute, 'supervisor');

        $this->postJson('/api/v1/sync/push', [
            'operations' => [[
                'op_uuid' => (string) Str::uuid7(),
                'type' => 'student.transfer',
                'student_uuid' => $student->uuid,
                'to_course_circle_uuid' => $destination->uuid,
                'reason' => 'مستواه تقدّم',
            ]],
        ])->assertOk()->assertJsonPath('conflicts', []);

        $this->assertDatabaseHas('enrollments', [
            'student_id' => $student->id,
            'course_circle_id' => $this->courseCircle->id,
            'status' => EnrollmentStatus::Transferred->value,
        ]);
        $this->assertDatabaseHas('enrollments', [
            'student_id' => $student->id,
            'course_circle_id' => $destination->id,
            'status' => EnrollmentStatus::Active->value,
        ]);
        $this->assertDatabaseHas('student_transfers', ['student_id' => $student->id, 'reason' => 'مستواه تقدّم']);
    }

    /**
     * 🔄 1.6.5 — نقلٌ وصل بعد أن خرج الطالبُ من الدورة، أو بعد أن نُقل من غير هذا الجهاز: ما قصده الجهازُ أن
     * يكون في الحلقة الجديدة. كانا رفضاً يبقى معزولاً في طابوره («لا يوجد تسجيل جارٍ للطالب في هذه الدورة»).
     */
    public function test_a_transfer_without_a_running_enrollment_enrolls_and_a_repeated_one_does_nothing(): void
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        $destination = $this->makeCourseCircle('حلقة النور');
        $transfer = fn () => [
            'op_uuid' => (string) Str::uuid7(),
            'type' => 'student.transfer',
            'student_uuid' => $student->uuid,
            'to_course_circle_uuid' => $destination->uuid,
        ];

        $this->actingAsAdministrator($this->institute, 'supervisor');

        $this->postJson('/api/v1/sync/push', ['operations' => [$transfer(), $transfer()]])
            ->assertOk()
            ->assertJsonCount(2, 'applied')
            ->assertJsonPath('conflicts', []);

        $this->assertSame(1, Enrollment::query()->where('student_id', $student->id)->count());
        $this->assertDatabaseHas('enrollments', [
            'student_id' => $student->id,
            'course_circle_id' => $destination->id,
            'status' => EnrollmentStatus::Active->value,
        ]);
    }

    public function test_a_dismissed_student_is_not_transferred_and_the_refusal_waits_as_a_conflict(): void
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id, 'status' => StudentStatus::Dismissed]);

        $this->actingAsAdministrator($this->institute, 'supervisor');

        $this->postJson('/api/v1/sync/push', ['operations' => [[
            'op_uuid' => (string) Str::uuid7(),
            'type' => 'student.transfer',
            'student_uuid' => $student->uuid,
            'to_course_circle_uuid' => $this->courseCircle->uuid,
        ]]])->assertOk()->assertJsonCount(1, 'conflicts')->assertJsonCount(1, 'skipped');

        $this->assertDatabaseMissing('enrollments', ['student_id' => $student->id]);
        $this->assertDatabaseHas('sync_conflicts', ['table_name' => 'enrollments', 'row_uuid' => $student->uuid, 'resolution' => 'rejected']);
    }

    /**
     * 🔄 1.6.5 — تطبيقٌ أقدم كان يقبل «بلا تحديد» في الجنس، والعمودُ يرفضه (NOT NULL): يأخذ جنسَ المعهد الافتراضي.
     */
    public function test_a_student_saved_without_a_gender_takes_the_institute_default(): void
    {
        $this->institute->update(['settings' => [...(array) $this->institute->settings, 'students' => ['default_gender' => 'female']]]);
        $this->actingAsAdministrator($this->institute, 'supervisor');
        $uuid = (string) Str::uuid7();

        $this->postJson('/api/v1/sync/push', ['operations' => [[
            'op_uuid' => (string) Str::uuid7(),
            'type' => 'student.save',
            'uuid' => $uuid,
            'student' => ['first_name' => 'محمد', 'father_name' => 'بلال', 'family_name' => 'عطايا', 'gender' => null],
        ]]])->assertOk()->assertJsonPath('conflicts', [])->assertJsonCount(1, 'applied');

        $this->assertSame(Gender::Female, Student::query()->where('uuid', $uuid)->sole()->gender);
    }

    public function test_approving_an_excuse_offline_turns_open_absences_into_excused(): void
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        Enrollment::factory()->create(['course_circle_id' => $this->courseCircle->id, 'student_id' => $student->id]);

        $session = AttendanceSession::factory()->create([
            'course_circle_id' => $this->courseCircle->id,
            'session_date' => '2026-09-09',
        ]);
        Attendance::factory()->create([
            'attendance_session_id' => $session->id,
            'student_id' => $student->id,
            'status' => AttendanceStatus::Absent,
        ]);

        $excuse = AbsenceExcuse::factory()->create([
            'student_id' => $student->id,
            'from_date' => '2026-09-08',
            'to_date' => '2026-09-10',
            'status' => ExcuseStatus::Pending,
        ]);

        $this->actingAsAdministrator($this->institute, 'supervisor');

        $this->postJson('/api/v1/sync/push', [
            'operations' => [[
                'op_uuid' => (string) Str::uuid7(),
                'type' => 'excuse.review',
                'excuse_uuid' => $excuse->uuid,
                'decision' => 'approved',
                'note' => 'سفرٌ موثَّق',
            ]],
        ])->assertOk()->assertJsonPath('conflicts', []);

        $this->assertSame(ExcuseStatus::Approved, $excuse->refresh()->status);
        $this->assertSame(AttendanceStatus::Excused, Attendance::query()
            ->where('student_id', $student->id)
            ->firstOrFail()->status);
    }

    public function test_a_teacher_cannot_queue_an_administrative_operation(): void
    {
        // الطابور كان مفتوحاً لكل حاملِ sync.push، والأستاذُ يملكها ليتفقّد. فصار
        // لكل نوعٍ صلاحيتُه، والرفضُ يقع في failed[] لا على الدفعة كلِّها.
        $this->actingAsTeacher($this->institute);

        $opUuid = (string) Str::uuid7();

        $this->postJson('/api/v1/sync/push', [
            'operations' => [[
                'op_uuid' => $opUuid,
                'type' => 'student.save',
                'uuid' => (string) Str::uuid7(),
                'student' => ['first_name' => 'طالب', 'father_name' => 'أب', 'family_name' => 'عائلة', 'gender' => 'male', 'status' => 'active'],
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('conflicts.0.op_uuid', $opUuid);

        $this->assertDatabaseCount('students', 0);
    }

    public function test_amending_a_closed_session_needs_the_permission_that_sets_the_desktop_apart(): void
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        Enrollment::factory()->create(['course_circle_id' => $this->courseCircle->id, 'student_id' => $student->id]);

        $teacher = $this->actingAsTeacher($this->institute);
        // 🔄 1.3.0 — الأستاذُ يكتب في حلقاته وحدها (TeacherCircleScopeTest): التصحيحُ وحده ما يُرفض هنا.
        CourseCircleTeacher::create([
            'course_circle_id' => $this->courseCircle->id,
            'teacher_id' => $teacher->id,
            'role' => TeacherRole::Main,
        ]);

        $take = fn (): array => [
            'op_uuid' => (string) Str::uuid7(),
            'type' => 'attendance.take',
            'course_circle_uuid' => $this->courseCircle->uuid,
            'session_date' => '2026-09-09',
            'amend' => true,
            'attendances' => [['student_uuid' => $student->uuid, 'status' => 'present', 'recorded_at' => '2026-09-09 08:00:00']],
        ];

        $this->postJson('/api/v1/sync/push', ['operations' => [
            ['op_uuid' => (string) Str::uuid7(), 'type' => 'attendance.session.open', 'course_circle_uuid' => $this->courseCircle->uuid, 'session_date' => '2026-09-09'],
            $take(),
        ]])
            ->assertOk()
            ->assertJsonCount(1, 'conflicts');

        $this->actingAsAdministrator($this->institute, 'supervisor');

        $this->postJson('/api/v1/sync/push', ['operations' => [$take()]])
            ->assertOk()
            ->assertJsonPath('conflicts', []);
    }

    public function test_an_administrative_operation_never_crosses_the_institute_boundary(): void
    {
        $other = Institute::factory()->create();
        $foreign = Student::factory()->create(['institute_id' => $other->id]);

        $this->actingAsAdministrator($this->institute, 'supervisor');

        $opUuid = (string) Str::uuid7();

        $this->postJson('/api/v1/sync/push', [
            'operations' => [[
                'op_uuid' => $opUuid,
                'type' => 'student.save',
                'uuid' => $foreign->uuid,
                'student' => ['first_name' => 'اختطاف', 'father_name' => 'أب', 'family_name' => 'عائلة', 'gender' => 'male', 'status' => 'active'],
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('conflicts.0.op_uuid', $opUuid);

        $this->assertNotSame('اختطاف', $foreign->refresh()->first_name);
    }
}
