<?php

namespace Tests\Feature\Support;

use App\Enums\PrayerAnchor;
use App\Models\Shift;
use App\Support\PrayerTimes;
use App\Support\ShiftForm;
use App\Support\ShiftSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * وقتا الدوام ليومٍ بعينه: ثابتان، أو مربوطان بالصلاة فيتبدّلان كل يوم.
 */
class ShiftScheduleTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    public function test_a_fixed_shift_keeps_its_clock(): void
    {
        $this->buildInstitute();

        $this->assertSame('08:00', ShiftSchedule::startsOn($this->shift, '2027-08-25'));
        $this->assertSame('08:00 ← 11:00', ShiftSchedule::describe($this->shift));
        $this->assertFalse(ShiftSchedule::followsPrayer($this->shift));
    }

    public function test_after_isha_for_an_hour_moves_with_the_prayer(): void
    {
        $this->buildInstitute();
        $shift = $this->anchored(['starts_anchor' => PrayerAnchor::Isha, 'starts_offset' => 15, 'ends_anchor' => ShiftSchedule::DURATION, 'ends_offset' => 60]);
        $isha = PrayerTimes::for(null);

        foreach (['2027-01-16', '2027-08-25'] as $day) {
            $start = $isha->minutesOf(PrayerAnchor::Isha, $day) + 15;

            $this->assertSame(PrayerTimes::clock($start), ShiftSchedule::startsOn($shift, $day));
            $this->assertSame(PrayerTimes::clock($start + 60), ShiftSchedule::endsOn($shift, $day));
        }

        // عشاءُ الشتاء أبكر من عشاء الصيف بأكثر من ساعة — فالدوامُ تبدّل فعلاً.
        $this->assertNotSame(ShiftSchedule::startsOn($shift, '2027-01-16'), ShiftSchedule::startsOn($shift, '2027-08-25'));
        $this->assertSame('بعد العشاء بـ15 دقيقة ← لمدة 60 دقيقة', ShiftSchedule::describe($shift));
    }

    public function test_from_asr_to_maghrib(): void
    {
        $this->buildInstitute();
        $shift = $this->anchored(['starts_anchor' => PrayerAnchor::Asr, 'ends_anchor' => PrayerAnchor::Maghrib->value]);
        $times = PrayerTimes::for(null)->minutesOn('2027-08-25');

        $this->assertSame(PrayerTimes::clock($times['asr']), ShiftSchedule::startsOn($shift, '2027-08-25'));
        $this->assertSame(PrayerTimes::clock($times['maghrib']), ShiftSchedule::endsOn($shift, '2027-08-25'));
        $this->assertSame('العصر ← المغرب', ShiftSchedule::describe($shift));
    }

    public function test_an_end_that_falls_before_the_start_on_some_day_of_the_year_is_refused(): void
    {
        $this->buildInstitute();

        // من العصر إلى 18:00 ثابتةً: يصحّ شتاءً، وفي حزيران… العصرُ 16:20 فيصحّ أيضاً؛ أمّا من المغرب إلى 19:00
        // فينقلب صيفاً حين يتأخّر المغرب إلى 19:50.
        $this->expectException(ValidationException::class);

        ShiftForm::assertEndsAfterStart(
            ShiftForm::attributesFor(['name' => 'مسائي', 'starts_anchor' => 'maghrib', 'starts_offset' => 0, 'ends_at' => '19:00']),
            $this->course,
        );
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function anchored(array $rule): Shift
    {
        $this->shift->update($rule);

        return $this->shift->fresh();
    }
}
