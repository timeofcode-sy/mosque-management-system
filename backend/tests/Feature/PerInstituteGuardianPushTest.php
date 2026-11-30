<?php

namespace Tests\Feature;

use App\Actions\NotifyGuardians;
use App\Actions\PublishAnnouncement;
use App\Contracts\PushNotifier;
use App\Enums\GuardianRelation;
use App\Models\Device;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\Institute;
use App\Models\Student;
use App\Models\User;
use App\Notifications\PushMessage;
use Tests\Concerns\UsesInstituteFiles;
use Tests\TestCase;

/**
 * ✅ م.11 — إشعارُ وليّ الأمر في `per_institute`: الطالبُ ووليُّه في ملف المعهد، وأجهزتُهم وتوكناتُها في المركزية. يصل
 * الإشعارُ إلى أجهزة أولياء هذا الطالب وحدهم، لا إلى وليّ طالبٍ في معهدٍ آخر.
 */
class PerInstituteGuardianPushTest extends TestCase
{
    use UsesInstituteFiles;

    /** @var list<string> */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpInstituteFiles();
        $test = $this;
        $this->app->instance(PushNotifier::class, new class($test) implements PushNotifier
        {
            public function __construct(private PerInstituteGuardianPushTest $test) {}

            public function send(array $tokens, PushMessage $message): int
            {
                $this->test->recordTokens($tokens);

                return count($tokens);
            }
        });
    }

    protected function tearDown(): void
    {
        $this->tearDownInstituteFiles();

        parent::tearDown();
    }

    public function test_the_guardians_device_in_the_central_database_receives_the_message(): void
    {
        $institute = $this->createInstituteWithFile('معهد النور');
        $neighbour = $this->createInstituteWithFile('معهد الفرقان');

        $student = $this->studentWithGuardianDevice($institute, 'tok-noor');
        $this->studentWithGuardianDevice($neighbour, 'tok-furqan');

        $sent = $this->instituteDatabases()->run($institute, fn (): int => app(NotifyGuardians::class)->handle(
            Student::query()->findOrFail($student->id),
            new PushMessage('تسجيل غياب', 'غاب ابنك اليوم.', ['type' => 'absence']),
        ));

        $this->assertSame(1, $sent);
        $this->assertSame(['tok-noor'], $this->tokens);
        $this->assertNull($this->instituteDatabases()->current(), 'يعود الاتصالُ إلى المركزية');
    }

    /**
     * ✅ 2026-11-30 — إعلانُ معهدٍ في ملفّه يصل أجهزةَ طلابه في المركزية، والمجدولُ يصله حين يحين بأمر المواعيد.
     */
    public function test_an_announcement_in_the_institute_file_reaches_its_students_once(): void
    {
        $institute = $this->createInstituteWithFile('معهد النور');
        $user = User::factory()->create();
        $this->instituteDatabases()->run($institute, fn () => Student::factory()->create(['institute_id' => $institute->id, 'user_id' => $user->id]));
        Device::create(['user_id' => $user->id, 'app' => 'student', 'fcm_token' => 'tok-student', 'platform' => 'android']);

        $this->instituteDatabases()->run($institute, fn () => app(PublishAnnouncement::class)->handle($institute, [
            'title' => 'عطلة الجمعة',
            'body' => 'لا دوام يوم الجمعة.',
            'scope' => 'all',
            'audience' => ['students'],
            'published_at' => now()->addMinutes(10)->toDateTimeString(),
        ]));

        $this->assertSame([], $this->tokens, 'مجدولٌ لم يحن');

        $this->travel(11)->minutes();
        $this->artisan('announcements:notify-due')->assertSuccessful();
        $this->artisan('announcements:notify-due')->assertSuccessful();

        $this->assertSame(['tok-student'], $this->tokens);
    }

    /**
     * @param  array<int, string>  $tokens
     */
    public function recordTokens(array $tokens): void
    {
        array_push($this->tokens, ...$tokens);
    }

    private function studentWithGuardianDevice(Institute $institute, string $token): Student
    {
        $user = User::factory()->create();

        $student = $this->instituteDatabases()->run($institute, function () use ($institute, $user): Student {
            $student = Student::factory()->create(['institute_id' => $institute->id]);
            $guardian = Guardian::factory()->create(['institute_id' => $institute->id, 'user_id' => $user->id]);

            GuardianStudent::create([
                'guardian_id' => $guardian->id,
                'student_id' => $student->id,
                'relation' => GuardianRelation::Father,
                'is_primary' => true,
                'can_view_reports' => true,
                'can_submit_excuses' => true,
            ]);

            return $student;
        });

        Device::create(['user_id' => $user->id, 'app' => 'guardian', 'fcm_token' => $token, 'platform' => 'android']);

        return $student;
    }
}
