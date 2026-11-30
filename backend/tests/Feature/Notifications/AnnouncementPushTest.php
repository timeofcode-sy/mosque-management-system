<?php

namespace Tests\Feature\Notifications;

use App\Actions\PublishAnnouncement;
use App\Contracts\PushNotifier;
use App\Enums\GuardianRelation;
use App\Models\Announcement;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Device;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\PushMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * ✅ 2026-11-30 — إشعارُ الإعلان لجمهوره: الطلابُ وأولياءُ الأمور والأساتذة، كلٌّ في صفته، وبقواعد من يرى الإعلانَ نفسِها
 * (الفئة، والمعهدُ كلُّه أو حلقاتٌ بعينها). مرّةً واحدة، والمسودّةُ والمجدولُ لا يُرسلان قبل وقتهما.
 */
class AnnouncementPushTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    /** @var list<array{tokens: list<string>, message: PushMessage}> */
    private array $sent = [];

    private CourseCircle $circle;

    private CourseCircle $otherCircle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        $this->circle = $this->makeCourseCircle('النووي');
        $this->otherCircle = $this->makeCourseCircle('الفارسي');

        $test = $this;
        $this->app->instance(PushNotifier::class, new class($test) implements PushNotifier
        {
            public function __construct(private AnnouncementPushTest $test) {}

            public function send(array $tokens, PushMessage $message): int
            {
                $this->test->record($tokens, $message);

                return count($tokens);
            }
        });
    }

    /**
     * @param  array<int, string>  $tokens
     */
    public function record(array $tokens, PushMessage $message): void
    {
        $this->sent[] = ['tokens' => array_values($tokens), 'message' => $message];
    }

    public function test_an_institute_wide_announcement_reaches_each_audience_on_its_own_app(): void
    {
        $this->studentIn($this->circle, 'tok-student', 'tok-guardian');
        $this->teacherOf($this->circle, 'tok-teacher');

        $this->publish(['audience' => ['students', 'teachers']]);

        $this->assertCount(1, $this->sent);
        $this->assertEqualsCanonicalizing(['tok-student', 'tok-teacher'], $this->sent[0]['tokens']);
        $this->assertSame('announcement', $this->sent[0]['message']->data['type']);
        $this->assertStringContainsString('اجتماع أولياء الأمور', $this->sent[0]['message']->title);
    }

    public function test_a_circle_announcement_reaches_only_that_circle(): void
    {
        $this->studentIn($this->circle, 'tok-in', 'tok-in-guardian');
        $this->studentIn($this->otherCircle, 'tok-out', 'tok-out-guardian');
        $this->teacherOf($this->circle, 'tok-teacher-in');
        $this->teacherOf($this->otherCircle, 'tok-teacher-out');

        $this->publish([
            'scope' => 'circle',
            'scope_ids' => [$this->circle->id],
            'audience' => ['students', 'guardians', 'teachers'],
        ]);

        $this->assertEqualsCanonicalizing(['tok-in', 'tok-in-guardian', 'tok-teacher-in'], $this->sent[0]['tokens']);
    }

    public function test_it_is_sent_once_and_not_for_a_draft(): void
    {
        $this->studentIn($this->circle, 'tok-student', null);

        $draft = $this->publish(['published_at' => null]);
        $this->assertSame([], $this->sent);

        $published = app(PublishAnnouncement::class)->handle($this->institute, $this->attributes(['published_at' => now()->toDateTimeString()]), $this->admin, $draft);
        app(PublishAnnouncement::class)->handle($this->institute, $this->attributes(['title' => 'عنوان معدّل', 'published_at' => now()->toDateTimeString()]), $this->admin, $published);

        $this->assertCount(1, $this->sent, 'التعديلُ بعد النشر لا يعيد الإرسال');
    }

    public function test_a_scheduled_announcement_is_sent_when_its_time_comes(): void
    {
        $this->studentIn($this->circle, 'tok-student', null);
        $this->publish(['published_at' => now()->addMinutes(30)->toDateTimeString()]);

        $this->artisan('announcements:notify-due')->assertSuccessful();
        $this->assertSame([], $this->sent, 'لم يحن بعد');

        $this->travel(31)->minutes();
        $this->artisan('announcements:notify-due')->assertSuccessful();
        $this->artisan('announcements:notify-due')->assertSuccessful();

        $this->assertCount(1, $this->sent);
    }

    public function test_announcements_published_long_ago_are_not_sent_when_this_goes_live(): void
    {
        $this->studentIn($this->circle, 'tok-student', null);
        $this->publish(['published_at' => now()->subDays(3)->toDateTimeString()]);

        $this->artisan('announcements:notify-due')->assertSuccessful();

        $this->assertSame([], $this->sent);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function publish(array $overrides = []): Announcement
    {
        return app(PublishAnnouncement::class)->handle($this->institute, $this->attributes($overrides), $this->admin);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function attributes(array $overrides): array
    {
        return [
            'title' => 'اجتماع أولياء الأمور',
            'body' => 'يوم الخميس بعد العصر في المسجد.',
            'scope' => 'all',
            'audience' => ['students'],
            'published_at' => now()->toDateTimeString(),
            ...$overrides,
        ];
    }

    private function studentIn(CourseCircle $circle, ?string $studentToken, ?string $guardianToken): Student
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        Enrollment::factory()->create(['course_circle_id' => $circle->id, 'student_id' => $student->id]);

        if ($studentToken !== null) {
            $this->device($student->user_id ?? $this->accountFor($student), 'student', $studentToken);
        }

        if ($guardianToken !== null) {
            $guardian = Guardian::factory()->create(['institute_id' => $this->institute->id]);
            GuardianStudent::create([
                'guardian_id' => $guardian->id,
                'student_id' => $student->id,
                'relation' => GuardianRelation::Father,
                'is_primary' => true,
                'can_view_reports' => true,
                'can_submit_excuses' => true,
            ]);
            $this->device($guardian->user_id, 'guardian', $guardianToken);
        }

        return $student;
    }

    private function teacherOf(CourseCircle $circle, string $token): Teacher
    {
        $teacher = Teacher::factory()->create(['institute_id' => $this->institute->id]);
        CourseCircleTeacher::factory()->create(['course_circle_id' => $circle->id, 'teacher_id' => $teacher->id]);
        $this->device($teacher->user_id, 'teacher', $token);

        return $teacher;
    }

    private function accountFor(Student $student): int
    {
        $user = User::factory()->create();
        $student->forceFill(['user_id' => $user->id])->saveQuietly();

        return $user->id;
    }

    private function device(int $userId, string $app, string $token): void
    {
        Device::create(['user_id' => $userId, 'app' => $app, 'fcm_token' => $token, 'platform' => 'android']);
    }
}
