<?php

namespace App\Support;

use App\Models\AttendanceSession;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * دقائق تأخير الطالب — محسوبةً من بداية الدوام لا من لحظة فتح الجلسة.
 *
 * المرجع بدايةُ الدوام ذلك اليوم (ساعةٌ ثابتة أو صلاةٌ بإزاحة — ShiftSchedule) معروفةٌ قبل أن يفتح أحدٌ شيئاً، فالرقم قابل للمقارنة
 * بين حلقةٍ وأخرى وبين جهازٍ وآخر. ولو قِيس من لحظة الفتح لصار «تأخيرُ الطالب» تابعاً
 * لتأخير أستاذه في فتح الجلسة، ولاختلف الرقمُ نفسه باختلاف من فتح.
 *
 * القرار مسجَّل في PHASE-5-STAGES.MD §0 البند 1، ونظيره في العميل
 * (packages/mousqe_core) يطبّق **نفس** هذه الصيغة ليعرض الأستاذ الرقم فوراً أوف-لاين
 * قبل أن يؤكّده الخادم.
 */
class LateMinutes
{
    /**
     * الدقائق، أو null حين لا مرجع يُقاس عليه.
     *
     * ثلاث حالات تعود null قصداً، فيكتبها الأستاذُ بيده:
     * 1. لا دوام للحلقة (بيانات ناقصة) — لا مرجع أصلاً.
     * 2. زمن التسجيل من **يوم غير يوم الجلسة**: التفقّد الرجعي لتاريخٍ ماضٍ يُسجَّل اليوم،
     *    فالفرق بينه وبين بداية دوام ذلك اليوم أيامٌ لا دقائق. رقمٌ بلا معنى، وتركُه
     *    فارغاً أصدق من ملئه بعددٍ خيالي.
     * 3. سُجّل بعد انتهاء الدوام: الأستاذُ يُدخل تفقّدَه متأخراً لا الطالبُ جاء بعد انصراف الحلقة —
     *    كان الفرقُ يُكتب تأخيراً بمئات الدقائق.
     *
     * والطالب وصل قبل بداية الدوام أو معها ⇒ صفر لا سالب.
     */
    public static function forSession(AttendanceSession $session, ?CarbonInterface $recordedAt = null): ?int
    {
        $shift = $session->courseCircle?->shift;

        if ($shift === null || blank($shift->starts_at)) {
            return null;
        }

        $recordedAt = $recordedAt ?? now();

        $sessionDate = $session->session_date instanceof CarbonInterface
            ? $session->session_date->toDateString()
            : (string) $session->session_date;

        if ($recordedAt->toDateString() !== $sessionDate) {
            return null;
        }

        $end = ShiftSchedule::endMinutes($shift, $sessionDate);
        $begin = ShiftSchedule::startMinutes($shift, $sessionDate);

        // بدايةُ دوام **ذلك اليوم**: ساعةٌ ثابتة، أو صلاةٌ تتبدّل كل يوم (ShiftSchedule).
        $start = Carbon::parse($sessionDate)->startOfDay()->addMinutes($begin);
        $minutes = max(0, (int) floor($start->diffInMinutes($recordedAt, absolute: false)));

        return $end > $begin && $minutes > $end - $begin ? null : $minutes;
    }

    /**
     * الدقائق بعد خصم فترة السماح المضبوطة في إعدادات المعهد.
     *
     * فترة السماح صفرٌ افتراضاً، فيكون الرقمُ حرفياً «كم دقيقة بعد بداية الدوام». معهدٌ
     * يريد تسامحاً يضبطها فيصير الرقم «كم دقيقة تأخيرٍ غير مقبول».
     */
    public static function afterGrace(?int $minutes, int $graceMinutes): ?int
    {
        if ($minutes === null) {
            return null;
        }

        return max(0, $minutes - $graceMinutes);
    }
}
