<?php

namespace Tests\Feature\Support;

use App\Enums\PrayerAnchor;
use App\Support\PrayerTimes;
use Tests\TestCase;

/**
 * المواقيتُ المحسوبة مطابقةٌ لمواقيت وزارة الأوقاف في دمشق: 111 يوماً من جداولها المطبوعة وتطبيقها «مسجدك».
 *
 * هذا الاختبارُ هو عقدُ المعايرة في config/prayer.php — تغييرُ زاويةٍ أو إزاحةٍ يُسقطه إن أخرج صلاةً عن
 * هامشها: دقيقةٌ لكل صلاة، ودقيقتان للعصر حيث يختلف المصدران الرسميّان نفساهما.
 */
class PrayerTimesTest extends TestCase
{
    public function test_damascus_times_match_the_ministry_of_awqaf_within_a_minute(): void
    {
        $official = json_decode((string) file_get_contents(base_path('tests/Fixtures/awqaf-damascus.json')), true);
        $times = PrayerTimes::for(null);
        $worst = [];

        foreach ($official['days'] as $day) {
            foreach ($times->minutesOn($day['date']) as $prayer => $minutes) {
                [$hours, $mins] = array_map('intval', explode(':', $day[$prayer]));
                $worst[$prayer] = max($worst[$prayer] ?? 0, abs($minutes - ($hours * 60 + $mins)));
            }
        }

        $this->assertCount(111, $official['days']);
        $this->assertSame(
            ['fajr' => 1, 'sunrise' => 1, 'dhuhr' => 1, 'asr' => 2, 'maghrib' => 1, 'isha' => 1],
            $worst,
        );
    }

    public function test_a_single_prayer_and_its_clock(): void
    {
        $times = PrayerTimes::for(null);

        // «مسجدك» يوم 2027-08-25: العشاء 08:32 م — والحسابُ ضمن دقيقة منه.
        $this->assertEqualsWithDelta(20 * 60 + 32, $times->minutesOf(PrayerAnchor::Isha, '2027-08-25'), 1);
        $this->assertSame('20:33', PrayerTimes::clock($times->minutesOf(PrayerAnchor::Isha, '2027-08-25')));
        $this->assertSame('00:05', PrayerTimes::clock(1445));
    }
}
