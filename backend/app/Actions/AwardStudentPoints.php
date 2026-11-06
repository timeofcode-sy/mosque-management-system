<?php

namespace App\Actions;

use App\Enums\PointReason;
use App\Enums\SessionStatus;
use App\Models\AttendanceSession;
use App\Models\Institute;
use App\Models\Student;
use App\Models\StudentPoint;
use App\Models\User;
use App\Support\PointsSettings;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * منح نقاط تقديرية لطالب — موجبة (مشاركة، مسابقة) أو سالبة (مشاغبة).
 *
 * قد ترتبط بجلسة فتخضع لقفلها، وقد تستقلّ عنها فتُنسب إلى تاريخ وحده.
 *
 * 🔄 1.2.2 — القيمةُ من `PointsSettings::AWARD_VALUES`، وللأستاذ حدٌّ يوميّ. والحكمُ هنا لا في الشاشات:
 * منحةٌ كُتبت بلا شبكة تصل بعد ساعات من جهازٍ لم يرَ ما وزّعه صاحبُه من جهازٍ آخر.
 */
class AwardStudentPoints
{
    /**
     * @param  array{uuid?: string|null, points: float|int|string, reason: string, note?: string|null, awarded_on?: string|null, course_circle_id?: int|null}  $data
     * @param  int|null  $editingId  منحة قائمة تُصحَّح بدل أن تُضاف ثانية
     */
    public function handle(Student $student, array $data, ?User $actor = null, ?AttendanceSession $session = null, ?int $editingId = null): StudentPoint
    {
        if ($session?->status === SessionStatus::Locked) {
            throw new RuntimeException('الجلسة مقفلة ولا تقبل التعديل.');
        }

        if ($session?->isAbsent($student)) {
            throw new RuntimeException('الطالب غائب في هذه الجلسة — لا تُمنح له نقاطٌ فيها.');
        }

        $reason = PointReason::tryFrom((string) $data['reason']);

        if ($reason === null) {
            throw new RuntimeException('سبب النقاط غير معروف.');
        }

        $points = round((float) $data['points'], 2);

        if ($points === 0.0) {
            throw new RuntimeException('لا معنى لمنح صفر نقطة.');
        }

        // 🔄 نظير ما في SaveRecitation: العميل أوف-لاين يولّد `uuid` المنحة، فيصحّحها
        // بإعادة إرسالها بنفس المعرّف — لا مفتاحَ أساسياً عنده يشير به إليها.
        $award = $this->resolve($student, $data['uuid'] ?? null, $editingId);
        $awardedOn = $data['awarded_on']
            ?? $session?->session_date?->toDateString()
            ?? Carbon::today()->toDateString();

        // تصحيحُ ملاحظةٍ أو سببٍ لا يعيد الحكمَ على قيمةٍ سبق قبولُها (منحةٌ قديمة بـ3 نقاط مثلاً).
        if (! $award->exists || (float) $award->points !== $points) {
            $this->assertAllowed($points);
            $this->assertOwnAward($student->institute, $actor, $award);
            $this->assertWithinDailyLimit($student->institute, $actor, $points, (string) $awardedOn, $award);
        }

        $attributes = [
            'student_id' => $student->id,
            'course_circle_id' => $session?->course_circle_id ?? $data['course_circle_id'] ?? null,
            'attendance_session_id' => $session?->id,
            'points' => $points,
            'reason' => $reason,
            'note' => blank($data['note'] ?? null) ? null : $data['note'],
            'awarded_on' => $awardedOn,
        ];

        // المانح يُثبَّت لحظة المنح: من صحّح القيمة لاحقاً لا يرث نسبتها إليه.
        if (! $award->exists) {
            $attributes['awarded_by'] = $actor?->id;
        }

        $award->fill($attributes)->save();

        return $award;
    }

    /**
     * ما بقي لهذا المستخدم أن يوزّعه في ذلك اليوم — و`null` لمن لا حدَّ عليه. والخصمُ لا يُحسب.
     */
    public function remaining(Institute $institute, ?User $actor, string $date, ?int $exceptAwardId = null): ?float
    {
        $limit = $actor?->dailyPointsLimit($institute);

        if ($limit === null) {
            return null;
        }

        $given = StudentPoint::query()
            ->where('awarded_by', $actor->id)
            ->where('points', '>', 0)
            ->whereDate('awarded_on', $date)
            ->whereHas('student', fn ($student) => $student->where('institute_id', $institute->id))
            ->when($exceptAwardId !== null, fn ($query) => $query->whereKeyNot($exceptAwardId))
            ->sum('points');

        return max(0.0, $limit - (float) $given);
    }

    private function assertAllowed(float $points): void
    {
        if (! in_array(abs($points), array_map('floatval', PointsSettings::AWARD_VALUES), true)) {
            throw new RuntimeException('النقاطُ تُختار من: '.implode(' · ', PointsSettings::AWARD_VALUES).'.');
        }
    }

    /**
     * من عليه حدٌّ لا يغيّر قيمةَ منحة زميله: تُنسب إلى مانحها فلا تُحسب عليه، فكان ذلك بابَ تجاوزٍ للحدّ.
     */
    private function assertOwnAward(Institute $institute, ?User $actor, StudentPoint $award): void
    {
        if ($award->exists && $actor?->dailyPointsLimit($institute) !== null && $award->awarded_by !== $actor->id) {
            throw new RuntimeException('لا تُعدَّل قيمةُ منحةٍ منحها غيرك.');
        }
    }

    private function assertWithinDailyLimit(Institute $institute, ?User $actor, float $points, string $date, StudentPoint $award): void
    {
        if ($points < 0) {
            return;
        }

        $remaining = $this->remaining($institute, $actor, $date, $award->exists ? $award->id : null);

        if ($remaining !== null && $points > $remaining) {
            throw new RuntimeException('تجاوزت حدَّك اليومي من النقاط — بقي لك '.(float) $remaining.' نقطة ليوم '.$date.'.');
        }
    }

    /**
     * المنحة التي يقصدها الحفظ: القائمة بمفتاحها أو بمعرّفها، أو منحةٌ جديدة تحمل
     * المعرّف الذي ولّده العميل.
     */
    private function resolve(Student $student, ?string $uuid, ?int $editingId): StudentPoint
    {
        if ($editingId !== null) {
            return StudentPoint::findOrFail($editingId);
        }

        if (blank($uuid)) {
            return new StudentPoint;
        }

        // `withTrashed`: قيد `unique(uuid)` يشمل المحذوف حذفاً ناعماً.
        $award = StudentPoint::withTrashed()->where('uuid', $uuid)->first();

        // 🔒 المعرّفُ يأتي من الجهاز: معرّفٌ لسجلّ طالبٍ آخر — ولو في معهدٍ آخر — لا يُكتب فوقه.
        if ($award !== null && $award->student_id !== $student->id) {
            throw new RuntimeException('هذا المعرّف لسجلِّ طالبٍ آخر.');
        }

        if ($award !== null) {
            $award->restore();

            return $award;
        }

        $fresh = new StudentPoint;
        $fresh->uuid = $uuid;

        return $fresh;
    }
}
