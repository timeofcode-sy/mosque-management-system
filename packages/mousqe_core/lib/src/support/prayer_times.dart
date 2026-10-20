import 'dart:math' as math;

import '../models/prayer_zone.dart';

/// أوقاتُ الصلاة التي يُربط بها طرفُ الدوام — نظيرُ `App\Enums\PrayerAnchor`.
enum PrayerAnchor {
  fajr('الفجر'),
  sunrise('الشروق'),
  dhuhr('الظهر'),
  asr('العصر'),
  maghrib('المغرب'),
  isha('العشاء');

  const PrayerAnchor(this.label);

  final String label;

  static PrayerAnchor? tryParse(String? value) =>
      PrayerAnchor.values.where((anchor) => anchor.name == value).firstOrNull;
}

/// مواقيتُ الصلاة ليومٍ في منطقة — **نقلٌ حرفيّ** لـ`backend/app/Support/PrayerTimes.php` خطوةً بخطوة،
/// فالجهازُ بلا شبكة يحسب الدقيقةَ نفسَها التي يحسبها الخادم. أيُّ تعديلٍ هناك يُعاد هنا.
class PrayerTimes {
  const PrayerTimes(this.zone);

  final PrayerZone zone;

  static const double _horizon = 0.833;
  static const double _d2r = math.pi / 180;

  /// أوقاتُ اليوم الستة بدقائق منذ منتصف الليل (بالتوقيت المحلّي للمنطقة).
  Map<PrayerAnchor, int> minutesOn(DateTime date) {
    final lat = zone.latitude;
    final lng = zone.longitude;
    final jd = _julian(date.year, date.month, date.day) - lng / 360;

    double noon(double hours) => _fixHour(12 - _sun(jd + hours / 24).$2);

    double angleTime(double angle, double hours, bool beforeNoon) {
      final decl = _sun(jd + hours / 24).$1;
      final t = _arcHours(angle, decl, lat);

      return noon(hours) + (beforeNoon ? -t : t);
    }

    var fajr = 5.0, sunrise = 6.0, dhuhr = 12.0, maghrib = 18.0, isha = 18.0;

    // مرّتان كما في الخادم: الأولى بتقديرٍ تقريبيّ لساعة كل وقت، والثانيةُ بما خرج منها.
    for (var pass = 0; pass < 2; pass++) {
      final next = (
        angleTime(zone.fajrAngle, fajr, true),
        angleTime(_horizon, sunrise, true),
        noon(dhuhr),
        angleTime(_horizon, maghrib, false),
        angleTime(zone.ishaAngle, isha, false),
      );
      (fajr, sunrise, dhuhr, maghrib, isha) = next;
    }

    // العصرُ بميل الشمس عند الزوال — به طابق الحسابُ مواقيتَ الوزارة.
    final noonDecl = _sun(jd + noon(12) / 24).$1;
    final angle = -math.atan(1 / (zone.asrFactor + math.tan((lat - noonDecl).abs() * _d2r))) / _d2r;
    var asr = 15.0;

    for (var pass = 0; pass < 3; pass++) {
      asr = noon(asr) + _arcHours(angle, noonDecl, lat);
    }

    final shift = zone.utcOffset - lng / 15;

    int finish(PrayerAnchor anchor, double hours) {
      final value = (hours + shift) * 60 + (zone.adjustments[anchor.name] ?? 0);

      return (value + 0.5).floor();
    }

    return {
      PrayerAnchor.fajr: finish(PrayerAnchor.fajr, fajr),
      PrayerAnchor.sunrise: finish(PrayerAnchor.sunrise, sunrise),
      PrayerAnchor.dhuhr: finish(PrayerAnchor.dhuhr, dhuhr),
      PrayerAnchor.asr: finish(PrayerAnchor.asr, asr),
      PrayerAnchor.maghrib: finish(PrayerAnchor.maghrib, maghrib),
      PrayerAnchor.isha: finish(PrayerAnchor.isha, isha),
    };
  }

  int minutesOf(PrayerAnchor anchor, DateTime date) => minutesOn(date)[anchor]!;

  /// `HH:MM` من دقائق منذ منتصف الليل.
  static String clock(int minutes) {
    final value = ((minutes % 1440) + 1440) % 1440;

    return '${(value ~/ 60).toString().padLeft(2, '0')}:${(value % 60).toString().padLeft(2, '0')}';
  }

  static double _julian(int year, int month, int day) {
    if (month <= 2) {
      year--;
      month += 12;
    }

    final a = year ~/ 100;
    final b = 2 - a + a ~/ 4;

    return (365.25 * (year + 4716)).floorToDouble() + (30.6001 * (month + 1)).floorToDouble() + day + b - 1524.5;
  }

  /// ميلُ الشمس (درجات) ومعادلةُ الزمن (ساعات).
  static (double, double) _sun(double jd) {
    final d = jd - 2451545.0;
    final g = _fix(357.529 + 0.98560028 * d, 360);
    final q = _fix(280.459 + 0.98564736 * d, 360);
    final l = _fix(q + 1.915 * math.sin(g * _d2r) + 0.020 * math.sin(2 * g * _d2r), 360);
    final e = 23.439 - 0.00000036 * d;

    final ra = _fixHour(math.atan2(math.cos(e * _d2r) * math.sin(l * _d2r), math.cos(l * _d2r)) / _d2r / 15);
    final eqt = _fix(q / 15 - ra + 12, 24) - 12;
    final decl = math.asin(math.sin(e * _d2r) * math.sin(l * _d2r)) / _d2r;

    return (decl, eqt);
  }

  static double _arcHours(double angle, double decl, double lat) {
    final x = (-math.sin(angle * _d2r) - math.sin(decl * _d2r) * math.sin(lat * _d2r)) /
        (math.cos(decl * _d2r) * math.cos(lat * _d2r));

    return math.acos(x.clamp(-1.0, 1.0)) / _d2r / 15;
  }

  static double _fixHour(double value) => _fix(value, 24);

  /// باقي القسمة موجباً دائماً — كـ`%` في دارت، ونظيرُه `fmod` المصحَّح في الخادم.
  static double _fix(double value, double by) => value % by;
}
