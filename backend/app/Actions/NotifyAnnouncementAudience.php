<?php

namespace App\Actions;

use App\Contracts\PushNotifier;
use App\Models\Announcement;
use App\Models\Device;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\Teacher;
use App\Notifications\PushMessage;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ✅ 2026-11-30 — إشعارُ الإعلان لجمهوره: الطلابُ وأولياءُ الأمور والأساتذة، كلٌّ على أجهزته في صفته.
 *
 * يصل مَن يرى الإعلانَ في تطبيقه وحده — بقواعد AnnouncementQuery نفسها: الفئةُ المستهدفة، ونطاقُ المعهد كلِّه أو
 * حلقاتٍ بعينها (الطالبُ المسجَّل فيها، ووليُّ أمره، والأستاذُ المسنَدة إليه).
 *
 * **مرّةً واحدة لكل إعلان** (`announcement_notifications`): لا يُعاد عند تعديله، ولا حين يمرّ أمرُ المواعيد على إعلانٍ
 * أُرسل فور نشره. و**الحديثُ وحده**: ما نُشر قبل [RECENT_HOURS] لا يُرسل، فلا تنهال إعلاناتُ الأمس يوم يُفعَّل هذا.
 *
 * يجري في ملف معهد الإعلان (الطلبُ أو `InstituteDatabase::run`)، والأجهزةُ وتوكناتُها في المركزية.
 */
class NotifyAnnouncementAudience
{
    public const int RECENT_HOURS = 6;

    /** فئةُ الإعلان ⇐ قيمةُ `app` التي تُسجَّل بها أجهزةُ تلك الصفة. */
    private const array APPS = ['students' => 'student', 'guardians' => 'guardian', 'teachers' => 'teacher'];

    public function __construct(private readonly PushNotifier $notifier) {}

    /**
     * @return int كم جهازاً وصله، أو 0 إن لم يحن وقتُه أو أُرسل قبلُ
     */
    public function handle(Announcement $announcement): int
    {
        if (! $this->isDue($announcement)) {
            return 0;
        }

        // الحجزُ قبل الإرسال: طلبان معاً (النشرُ وأمرُ المواعيد) لا يُرسلان مرّتين، فالسجلُّ فريد.
        try {
            $record = DB::table('announcement_notifications')->insertGetId([
                'announcement_id' => $announcement->id,
                'notified_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return 0;
        }

        $tokens = $this->tokensFor($announcement);
        $delivered = $this->notifier->send($tokens, new PushMessage(
            'إعلان: '.Str::limit($announcement->title, 80),
            Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $announcement->body)) ?? ''), 150),
            ['type' => 'announcement', 'announcement_uuid' => (string) $announcement->uuid],
        ));

        DB::table('announcement_notifications')->where('id', $record)->update([
            'devices' => count($tokens),
            'delivered' => $delivered,
        ]);

        return $delivered;
    }

    /**
     * منشورٌ (لا مسودّة ولا مجدولٌ لم يحن)، وحديثٌ، ولم يُرسل.
     */
    public function isDue(Announcement $announcement): bool
    {
        $publishedAt = $announcement->published_at;

        return $publishedAt instanceof CarbonInterface
            && $publishedAt->lessThanOrEqualTo(now())
            && $publishedAt->greaterThanOrEqualTo(now()->subHours(self::RECENT_HOURS))
            && ! DB::table('announcement_notifications')->where('announcement_id', $announcement->id)->exists();
    }

    /**
     * @return list<string>
     */
    private function tokensFor(Announcement $announcement): array
    {
        $audiences = $announcement->audience ?: ['students'];
        $circleIds = $announcement->scope === 'circle'
            ? collect($announcement->scope_ids ?? [])->map(fn ($id): int => (int) $id)->filter()->values()
            : null;

        $tokens = [];

        foreach ($audiences as $audience) {
            if (! isset(self::APPS[$audience])) {
                continue;
            }

            $userIds = match ($audience) {
                'students' => $this->students($announcement, $circleIds)->pluck('user_id'),
                'guardians' => $this->guardianUserIds($announcement, $circleIds),
                'teachers' => $this->teacherUserIds($announcement, $circleIds),
            };

            $userIds = $userIds->filter()->unique()->values();

            if ($userIds->isEmpty()) {
                continue;
            }

            array_push($tokens, ...Device::query()
                ->whereIn('user_id', $userIds)
                ->where('app', self::APPS[$audience])
                ->whereNotNull('fcm_token')
                ->pluck('fcm_token')
                ->all());
        }

        return array_values(array_unique($tokens));
    }

    /**
     * طلابُ المعهد، أو المسجَّلون الآن في حلقات الإعلان.
     *
     * @param  Collection<int, int>|null  $circleIds
     * @return Collection<int, Student>
     */
    private function students(Announcement $announcement, ?Collection $circleIds): Collection
    {
        $query = Student::query()->where('institute_id', $announcement->institute_id);

        if ($circleIds !== null) {
            $query->whereIn('id', Enrollment::query()
                ->whereNull('left_on')
                ->whereIn('course_circle_id', $circleIds)
                ->select('student_id'));
        }

        return $query->get(['id', 'user_id']);
    }

    /**
     * @param  Collection<int, int>|null  $circleIds
     * @return Collection<int, int|null>
     */
    private function guardianUserIds(Announcement $announcement, ?Collection $circleIds): Collection
    {
        $query = Guardian::query()->where('institute_id', $announcement->institute_id);

        if ($circleIds !== null) {
            $studentIds = $this->students($announcement, $circleIds)->pluck('id');
            $query->whereHas('students', fn ($students) => $students->whereIn('students.id', $studentIds));
        }

        return $query->pluck('user_id');
    }

    /**
     * @param  Collection<int, int>|null  $circleIds
     * @return Collection<int, int|null>
     */
    private function teacherUserIds(Announcement $announcement, ?Collection $circleIds): Collection
    {
        $query = Teacher::query()->where('institute_id', $announcement->institute_id);

        if ($circleIds !== null) {
            $query->whereHas('courseCircles', fn ($circles) => $circles->whereIn('course_circles.id', $circleIds));
        }

        return $query->pluck('user_id');
    }
}
