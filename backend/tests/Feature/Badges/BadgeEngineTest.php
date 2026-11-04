<?php

namespace Tests\Feature\Badges;

use App\Actions\AwardPeriodBadges;
use App\Actions\EvaluateMilestoneBadges;
use App\Actions\SeedDefaultBadges;
use App\Contracts\PushNotifier;
use App\Enums\BadgeMetric;
use App\Enums\BadgePeriod;
use App\Enums\BadgeScope;
use App\Enums\CurriculumType;
use App\Enums\MemorizationType;
use App\Enums\NotePolarity;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Badge;
use App\Models\CourseCircle;
use App\Models\Curriculum;
use App\Models\CurriculumItem;
use App\Models\Device;
use App\Models\Enrollment;
use App\Models\MemorizationLog;
use App\Models\Student;
use App\Models\StudentBadge;
use App\Models\StudentCurriculumProgress;
use App\Models\User;
use App\Notifications\PushMessage;
use App\Support\DefaultBadges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * محرّكُ الشارات — م.10.1: العتبات، وأوائلُ الفترات، والانتظام، والإشعار.
 *
 * التاريخُ المرجعي: السبت 2026-11-07، فالأسبوعُ المغلق (ينتهي الجمعة) من 2026-10-31 إلى 2026-11-06.
 */
class BadgeEngineTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    private CourseCircle $circleA;

    private CourseCircle $circleB;

    /** @var list<PushMessage> */
    private array $pushed = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        $this->circleA = $this->makeCourseCircle('الصدّيق');
        $this->circleB = $this->makeCourseCircle('الفاروق');
        $this->circleA->circle->update(['level' => 'ابتدائي']);
        $this->circleB->circle->update(['level' => 'ابتدائي']);

        $this->app->instance(PushNotifier::class, new class($this->pushed) implements PushNotifier
        {
            /** @param  list<PushMessage>  $sent */
            public function __construct(private array &$sent) {}

            public function send(array $tokens, PushMessage $message): int
            {
                if ($tokens !== []) {
                    $this->sent[] = $message;
                }

                return count($tokens);
            }
        });
    }

    public function test_the_weekly_leader_of_each_circle_is_awarded_once_and_ties_share_the_rank(): void
    {
        $badge = Badge::factory()->leader(BadgeMetric::HifzLines)->create(['institute_id' => $this->institute->id, 'min_value' => 1]);

        [$ahmad, $omar, $zaid] = $this->enrol($this->circleA, 3);
        [$bilal] = $this->enrol($this->circleB, 1);

        $this->recite($ahmad, '2026-11-02', 30);
        $this->recite($omar, '2026-11-03', 30);
        $this->recite($zaid, '2026-11-04', 12);
        $this->recite($bilal, '2026-11-05', 5);
        // خارج الأسبوع المغلق: لا يُحسب.
        $this->recite($zaid, '2026-11-07', 100);

        $awarded = app(AwardPeriodBadges::class)->handle($this->institute, Carbon::parse('2026-11-07'));

        $this->assertSame(3, $awarded);
        $winners = StudentBadge::query()->where('badge_id', $badge->id)->orderBy('student_id')->get();
        $this->assertSame([$ahmad->id, $omar->id, $bilal->id], $winners->pluck('student_id')->all());
        $this->assertSame([1, 1, 1], $winners->pluck('rank')->all());
        $this->assertSame('2026-10-31', $winners->first()->period_start->toDateString());
        $this->assertSame('2026-11-06', $winners->first()->period_end->toDateString());
        $this->assertSame('حلقة الصدّيق', $winners->first()->scope_label);
        $this->assertSame(30.0, (float) $winners->first()->value);

        // ليلةٌ ثانية لا تعيد توزيع أسبوعٍ أُعلن.
        $this->recite($zaid, '2026-11-01', 200);
        $this->assertSame(0, app(AwardPeriodBadges::class)->handle($this->institute, Carbon::parse('2026-11-08')));
    }

    public function test_a_level_scope_ranks_the_whole_level_and_no_one_wins_below_the_minimum(): void
    {
        $badge = Badge::factory()->leader(BadgeMetric::Adab, BadgePeriod::Week, BadgeScope::Level, topN: 2)
            ->create(['institute_id' => $this->institute->id, 'min_value' => 2]);

        [$ahmad] = $this->enrol($this->circleA, 1);
        [$bilal, $hamza] = $this->enrol($this->circleB, 2);

        $this->praise($ahmad, '2026-11-02', 3);
        $this->praise($bilal, '2026-11-03', 2);
        // ثناءٌ واحد دون الحدّ الأدنى (2): لا وسام.
        $this->praise($hamza, '2026-11-04', 1);

        app(AwardPeriodBadges::class)->handle($this->institute, Carbon::parse('2026-11-07'));

        $winners = StudentBadge::query()->where('badge_id', $badge->id)->orderBy('rank')->get();
        $this->assertSame([$ahmad->id, $bilal->id], $winners->pluck('student_id')->all());
        $this->assertSame([1, 2], $winners->pluck('rank')->all());
        $this->assertSame('المستوى ابتدائي', $winners->first()->scope_label);
    }

    public function test_full_attendance_needs_the_minimum_sessions_and_no_absence(): void
    {
        $badge = Badge::factory()->streak(BadgeMetric::AttendanceRate, 100, BadgePeriod::Month, minSessions: 3)
            ->create(['institute_id' => $this->institute->id]);

        [$regular, $once, $absentOnce] = $this->enrol($this->circleA, 3);

        foreach (['2026-10-05', '2026-10-12', '2026-10-19'] as $day) {
            $session = AttendanceSession::factory()->completed()->create(['course_circle_id' => $this->circleA->id, 'session_date' => $day]);
            Attendance::factory()->create(['attendance_session_id' => $session->id, 'student_id' => $regular->id]);
            Attendance::factory()->create([
                'attendance_session_id' => $session->id,
                'student_id' => $absentOnce->id,
                'status' => $day === '2026-10-12' ? 'absent' : 'present',
            ]);

            if ($day === '2026-10-05') {
                Attendance::factory()->create(['attendance_session_id' => $session->id, 'student_id' => $once->id]);
            }
        }

        app(AwardPeriodBadges::class)->handle($this->institute, Carbon::parse('2026-11-03'));

        $this->assertSame([$regular->id], StudentBadge::query()->where('badge_id', $badge->id)->pluck('student_id')->all());
    }

    public function test_a_milestone_is_awarded_once_and_a_revoked_one_does_not_come_back(): void
    {
        $badge = Badge::factory()->milestone(BadgeMetric::JuzMemorized, 2)->create(['institute_id' => $this->institute->id]);
        [$student] = $this->enrol($this->circleA, 1);

        $quran = Curriculum::factory()->create(['institute_id' => $this->institute->id, 'type' => CurriculumType::Quran]);
        $items = collect([1, 2])->map(fn (int $juz) => CurriculumItem::factory()->create(['curriculum_id' => $quran->id, 'code' => 'juz-'.$juz]));

        StudentCurriculumProgress::factory()->memorized()->create(['student_id' => $student->id, 'curriculum_item_id' => $items[0]->id]);
        $this->assertSame(0, StudentBadge::query()->count(), 'جزءٌ واحد دون العتبة (2)');

        // حفظُ الجزء الثاني يُطلق الفحصَ وحده (الطابورُ متزامنٌ في الاختبارات).
        StudentCurriculumProgress::factory()->memorized()->create(['student_id' => $student->id, 'curriculum_item_id' => $items[1]->id]);

        $award = StudentBadge::query()->where('badge_id', $badge->id)->sole();
        $this->assertSame(StudentBadge::LIFETIME, $award->period_start->toDateString());
        $this->assertSame(2.0, (float) $award->value);

        $this->assertSame(0, app(EvaluateMilestoneBadges::class)->forStudent($student));

        $award->delete();
        $this->assertSame(0, app(EvaluateMilestoneBadges::class)->handle($this->institute));
        $this->assertSame(0, StudentBadge::query()->count());
    }

    public function test_the_student_and_the_guardian_are_notified_by_name(): void
    {
        Badge::factory()->milestone(BadgeMetric::Recitations, 1)->create(['institute_id' => $this->institute->id, 'name' => 'أوّل تسميع']);
        [$student] = $this->enrol($this->circleA, 1);

        $user = User::factory()->create();
        $student->update(['user_id' => $user->id, 'first_name' => 'عمر']);
        Device::query()->create(['user_id' => $user->id, 'app' => 'student', 'fcm_token' => 'token-1', 'platform' => 'android']);

        $this->recite($student, '2026-11-02', 15);

        $this->assertCount(1, $this->pushed);
        $this->assertSame('نال عمر وسامَ «أوّل تسميع».', $this->pushed[0]->body);
        $this->assertSame('badge', $this->pushed[0]->data['type']);
    }

    public function test_the_institute_can_turn_notifications_off(): void
    {
        $this->institute->update(['settings' => ['badges' => ['notify' => false]]]);
        Badge::factory()->milestone(BadgeMetric::Recitations, 1)->create(['institute_id' => $this->institute->id]);
        [$student] = $this->enrol($this->circleA, 1);
        $user = User::factory()->create();
        $student->update(['user_id' => $user->id]);
        Device::query()->create(['user_id' => $user->id, 'app' => 'student', 'fcm_token' => 'token-1', 'platform' => 'android']);

        $this->recite($student, '2026-11-02', 15);

        $this->assertSame(1, StudentBadge::query()->count());
        $this->assertSame([], $this->pushed);
    }

    public function test_the_default_catalog_is_seeded_once_and_keeps_the_institute_edits(): void
    {
        $seed = app(SeedDefaultBadges::class);

        $this->assertSame(count(DefaultBadges::all()), $seed->handle($this->institute));

        $volunteer = Badge::query()->where('institute_id', $this->institute->id)->where('key', 'volunteer')->sole();
        $volunteer->update(['name' => 'متطوّع المسجد']);
        Badge::query()->where('key', 'week-hifz')->delete();

        $this->assertSame(0, $seed->handle($this->institute));
        $seed->ensure($this->institute);

        $this->assertSame('متطوّع المسجد', $volunteer->refresh()->name);
        $this->assertNull(Badge::query()->where('key', 'week-hifz')->first());
    }

    public function test_the_nightly_command_seeds_and_awards(): void
    {
        [$student] = $this->enrol($this->circleA, 1);
        $this->recite($student, '2026-11-02', 15);

        $this->artisan('mousqe:award-badges', ['--date' => '2026-11-07'])->assertSuccessful();

        $keys = StudentBadge::query()->with('badge')->get()->pluck('badge.key')->sort()->values()->all();
        $this->assertSame(['week-hifz', 'week-star'], $keys);
    }

    /**
     * @return list<Student>
     */
    private function enrol(CourseCircle $courseCircle, int $count): array
    {
        return collect(range(1, $count))->map(function () use ($courseCircle): Student {
            $student = Student::factory()->create(['institute_id' => $this->institute->id]);
            Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'student_id' => $student->id]);

            return $student;
        })->all();
    }

    private function recite(Student $student, string $date, int $newLines): void
    {
        MemorizationLog::factory()->create([
            'student_id' => $student->id,
            'date' => $date,
            'type' => MemorizationType::Hifz,
            'lines' => $newLines,
            'new_lines' => $newLines,
            'points' => $newLines,
        ]);
    }

    private function praise(Student $student, string $date, int $times): void
    {
        $courseCircle = $student->activeEnrollment()->courseCircle;

        foreach (range(1, $times) as $offset) {
            $day = Carbon::parse($date)->addDays($offset - 1)->toDateString();
            $session = AttendanceSession::query()->where('course_circle_id', $courseCircle->id)->whereDate('session_date', $day)->first()
                ?? AttendanceSession::factory()->create(['course_circle_id' => $courseCircle->id, 'session_date' => $day]);

            Attendance::factory()->create([
                'attendance_session_id' => $session->id,
                'student_id' => $student->id,
                'note' => 'أحسنت',
                'note_polarity' => NotePolarity::Positive,
            ]);
        }
    }
}
