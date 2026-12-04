<?php

namespace App\Queries;

use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Models\CourseCircle;
use App\Models\Enrollment;
use Illuminate\Support\Collection;

/**
 * كشفُ الحلقة في تاريخٍ بعينه: من كان مسجَّلاً فيها ذلك اليوم.
 *
 * التسجيلُ يدخل الكشفَ من `enrolled_on` إلى `left_on` شاملاً الطرفين — و`left_on` آخرُ يومٍ في الحلقة.
 * والنقلُ يغلق القديم بـ«اليوم السابق للنقل» (TransferStudent)، فلا يكون الطالبُ في حلقتين في يومٍ واحد.
 * وما أُغلق لاحقاً بنقلٍ أو انسحاب يبقى في كشف أيامه الماضية: التفقّدُ الرجعي يرى الحلقة كما كانت.
 *
 * يقرؤه فتحُ الجلسة (OpenAttendanceSession) ليزرع صفوفها، وكتابةُ التفقّد (TakeAttendance) لترفض من
 * ليس في الكشف — ونظيرُه في التطبيقات `_rosterOn` في mousqe_core.
 */
class RosterQuery
{
    /**
     * @return Collection<int, Enrollment>
     */
    public function enrollmentsOn(CourseCircle $courseCircle, string $date): Collection
    {
        return $courseCircle->enrollments()
            ->with('student')
            ->where(fn ($query) => $query->whereNull('enrolled_on')->orWhereDate('enrolled_on', '<=', $date))
            ->where(fn ($query) => $query->whereNull('left_on')->orWhereDate('left_on', '>=', $date))
            // 🔄 1.5.0 — تسجيلٌ أُنهي بلا تاريخ (بياناتٌ أقدم من EndEnrollment) لا يدخل كشفاً: العدّادُ لا يحسبه أصلاً.
            ->where(fn ($query) => $query->where('status', EnrollmentStatus::Active)->orWhereNotNull('left_on'))
            // والطالبُ المحذوف لا كشفَ له، وكان صفُّه بلا طالبٍ يُسقط الترتيبَ بالاسم.
            // 🔄 1.6.5 — ولا المفصولُ، ولا في أيامه الماضية: لا يُعدّ في حضور الحلقة (Attendance::countedInCircle).
            ->whereHas('student', fn ($query) => $query->where('status', '!=', StudentStatus::Dismissed))
            ->get()
            ->sortBy(fn (Enrollment $enrollment) => $enrollment->student->full_name)
            ->values();
    }
}
