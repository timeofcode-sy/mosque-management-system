<?php

namespace App\Support;

use App\Enums\PrayerAnchor;
use App\Models\Institute;
use DateTimeInterface;

/**
 * مواقيتُ الصلاة ليومٍ في منطقة — حسابٌ فلكيّ معايَرٌ على مواقيت وزارة الأوقاف (config/prayer.php).
 *
 * المعادلةُ معادلةُ PrayerTimes.org: ميلُ الشمس ومعادلةُ الزمن من اليوم اليولياني، والزوالُ منهما،
 * ثم كلُّ وقتٍ زاويةٌ للشمس تحت الأفق (الفجر والعشاء بزاويتَي المنطقة، والشروق والمغرب بـ0.833°
 * لانكسار الضوء ونصف قرص الشمس)، والعصرُ بظلّ المثل (الشافعي) من ميل الشمس عند الزوال. ثم تُضاف إزاحاتُ
 * المنطقة ويُقرَّب إلى أقرب دقيقة.
 *
 * ⚠️ **نظيرُها في العميل** `PrayerTimes` في packages/mousqe_core نقلٌ حرفيّ لها خطوةً بخطوة، فالجهازُ بلا
 * شبكة يحسب الدقيقةَ نفسَها التي يحسبها الخادم؛ وأيُّ تعديلٍ هنا يُعاد هناك.
 */
class PrayerTimes
{
    private const HORIZON = 0.833;

    /**
     * @param  array{latitude: float, longitude: float, utc_offset: float, fajr_angle: float, isha_angle: float, asr_factor: float, adjustments: array<string, float>}  $zone
     */
    public function __construct(private readonly array $zone) {}

    public static function for(?Institute $institute = null): self
    {
        return new self(self::zone($institute));
    }

    /**
     * إعداداتُ منطقة المعهد — ومعهدٌ لم يختر منطقةً على الافتراضية (دمشق وريفها).
     *
     * @return array<string, mixed>
     */
    public static function zone(?Institute $institute = null): array
    {
        $key = (string) (data_get($institute?->settings, 'prayer_zone') ?: config('prayer.default'));

        return (array) (config("prayer.zones.{$key}") ?? config('prayer.zones.'.config('prayer.default')));
    }

    /**
     * أوقاتُ اليوم الستة بدقائق منذ منتصف الليل (بالتوقيت المحلّي للمنطقة).
     *
     * @return array<string, int> fajr · sunrise · dhuhr · asr · maghrib · isha
     */
    public function minutesOn(DateTimeInterface|string $date): array
    {
        [$year, $month, $day] = array_map('intval', explode('-', is_string($date) ? substr($date, 0, 10) : $date->format('Y-m-d')));

        $lat = (float) $this->zone['latitude'];
        $lng = (float) $this->zone['longitude'];
        $jd = self::julian($year, $month, $day) - $lng / 360;

        $noon = function (float $hours) use ($jd): float {
            [, $eqt] = self::sun($jd + $hours / 24);

            return self::fixHour(12 - $eqt);
        };

        $angleTime = function (float $angle, float $hours, bool $beforeNoon) use ($jd, $lat, $noon): float {
            [$decl] = self::sun($jd + $hours / 24);
            $t = self::arcHours($angle, $decl, $lat);

            return $noon($hours) + ($beforeNoon ? -$t : $t);
        };

        $times = ['fajr' => 5.0, 'sunrise' => 6.0, 'dhuhr' => 12.0, 'maghrib' => 18.0, 'isha' => 18.0];

        // مرّتان كما في PrayerTimes: الأولى بتقديرٍ تقريبيّ لساعة كل وقت، والثانيةُ بما خرج منها.
        for ($pass = 0; $pass < 2; $pass++) {
            $times = [
                'fajr' => $angleTime((float) $this->zone['fajr_angle'], $times['fajr'], true),
                'sunrise' => $angleTime(self::HORIZON, $times['sunrise'], true),
                'dhuhr' => $noon($times['dhuhr']),
                'maghrib' => $angleTime(self::HORIZON, $times['maghrib'], false),
                'isha' => $angleTime((float) $this->zone['isha_angle'], $times['isha'], false),
            ];
        }

        // العصرُ بميل الشمس عند الزوال — به طابق الحسابُ مواقيتَ الوزارة.
        [$noonDecl] = self::sun($jd + $noon(12) / 24);
        $angle = -rad2deg(atan(1 / ((float) $this->zone['asr_factor'] + tan(deg2rad(abs($lat - $noonDecl))))));
        $asr = 15.0;

        for ($pass = 0; $pass < 3; $pass++) {
            $asr = $noon($asr) + self::arcHours($angle, $noonDecl, $lat);
        }

        $times['asr'] = $asr;

        $shift = (float) $this->zone['utc_offset'] - $lng / 15;
        $minutes = [];

        foreach (['fajr', 'sunrise', 'dhuhr', 'asr', 'maghrib', 'isha'] as $name) {
            $value = ($times[$name] + $shift) * 60 + (float) ($this->zone['adjustments'][$name] ?? 0);
            $minutes[$name] = (int) floor($value + 0.5);
        }

        return $minutes;
    }

    /**
     * وقتُ صلاةٍ بعينها بدقائق منذ منتصف الليل.
     */
    public function minutesOf(PrayerAnchor $anchor, DateTimeInterface|string $date): int
    {
        return $this->minutesOn($date)[$anchor->value];
    }

    /**
     * `HH:MM` من دقائق منذ منتصف الليل.
     */
    public static function clock(int $minutes): string
    {
        $minutes = (($minutes % 1440) + 1440) % 1440;

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private static function julian(int $year, int $month, int $day): float
    {
        if ($month <= 2) {
            $year--;
            $month += 12;
        }

        $a = intdiv($year, 100);
        $b = 2 - $a + intdiv($a, 4);

        return floor(365.25 * ($year + 4716)) + floor(30.6001 * ($month + 1)) + $day + $b - 1524.5;
    }

    /**
     * ميلُ الشمس (درجات) ومعادلةُ الزمن (ساعات) ليومٍ يوليانيّ.
     *
     * @return array{float, float}
     */
    private static function sun(float $jd): array
    {
        $d = $jd - 2451545.0;
        $g = self::fixAngle(357.529 + 0.98560028 * $d);
        $q = self::fixAngle(280.459 + 0.98564736 * $d);
        $l = self::fixAngle($q + 1.915 * sin(deg2rad($g)) + 0.020 * sin(deg2rad(2 * $g)));
        $e = 23.439 - 0.00000036 * $d;

        $ra = self::fixHour(rad2deg(atan2(cos(deg2rad($e)) * sin(deg2rad($l)), cos(deg2rad($l)))) / 15);
        $eqt = $q / 15 - $ra;
        $eqt = self::fmod($eqt + 12, 24) - 12;
        $decl = rad2deg(asin(sin(deg2rad($e)) * sin(deg2rad($l))));

        return [$decl, $eqt];
    }

    /**
     * الساعاتُ بين الزوال ولحظةِ بلوغ الشمس [$angle] تحت الأفق.
     */
    private static function arcHours(float $angle, float $decl, float $lat): float
    {
        $x = (-sin(deg2rad($angle)) - sin(deg2rad($decl)) * sin(deg2rad($lat)))
            / (cos(deg2rad($decl)) * cos(deg2rad($lat)));

        return rad2deg(acos(max(-1.0, min(1.0, $x)))) / 15;
    }

    private static function fixAngle(float $value): float
    {
        return self::fmod($value, 360);
    }

    private static function fixHour(float $value): float
    {
        return self::fmod($value, 24);
    }

    /**
     * باقي القسمة موجباً دائماً — كـ`%` في بايثون ودارت لا كـ`fmod` في PHP.
     */
    private static function fmod(float $value, float $by): float
    {
        $result = fmod($value, $by);

        return $result < 0 ? $result + $by : $result;
    }
}
