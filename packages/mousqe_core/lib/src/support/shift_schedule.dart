import '../models/prayer_zone.dart';
import 'prayer_times.dart';

/// قاعدةُ دوامٍ كما في صفّ `shifts`: طرفاه ساعتان ثابتتان، أو صلاةٌ بإزاحة، والنهايةُ قد تكون مدّة.
class ShiftRule {
  const ShiftRule({
    required this.startsAt,
    required this.endsAt,
    this.startsAnchor,
    this.startsOffset = 0,
    this.endsAnchor,
    this.endsOffset = 0,
  });

  /// `duration` في [endsAnchor]: النهايةُ = البداية + [endsOffset] دقيقة.
  static const duration = 'duration';

  /// `HH:MM[:SS]` — للدوام المربوط بالصلاة وقتُ يوم الحفظ (تقريب)، والصحيحُ يُحسب من القاعدة.
  final String startsAt;
  final String endsAt;
  final String? startsAnchor;
  final int startsOffset;
  final String? endsAnchor;
  final int endsOffset;

  bool get followsPrayer =>
      PrayerAnchor.tryParse(startsAnchor) != null || PrayerAnchor.tryParse(endsAnchor) != null;
}

/// وقتا الدوام ليومٍ بعينه — نظيرُ `App\Support\ShiftSchedule` بالقاعدة نفسِها.
class ShiftSchedule {
  const ShiftSchedule._();

  static int startMinutes(ShiftRule rule, DateTime date, PrayerZone zone) {
    final anchor = PrayerAnchor.tryParse(rule.startsAnchor);

    return anchor == null
        ? _clockMinutes(rule.startsAt)
        : PrayerTimes(zone).minutesOf(anchor, date) + rule.startsOffset;
  }

  static int endMinutes(ShiftRule rule, DateTime date, PrayerZone zone) {
    if (rule.endsAnchor == ShiftRule.duration) {
      return startMinutes(rule, date, zone) + rule.endsOffset;
    }

    final anchor = PrayerAnchor.tryParse(rule.endsAnchor);

    return anchor == null
        ? _clockMinutes(rule.endsAt)
        : PrayerTimes(zone).minutesOf(anchor, date) + rule.endsOffset;
  }

  static String startsOn(ShiftRule rule, DateTime date, PrayerZone zone) =>
      PrayerTimes.clock(startMinutes(rule, date, zone));

  static String endsOn(ShiftRule rule, DateTime date, PrayerZone zone) =>
      PrayerTimes.clock(endMinutes(rule, date, zone));

  /// القاعدةُ بالعربية: «بعد العشاء بـ15 دقيقة ← لمدة 60 دقيقة» — كما تكتبها اللوحة.
  static String describe(ShiftRule rule) {
    String relative(String prayer, int offset) => switch (offset) {
          0 => prayer,
          > 0 => 'بعد $prayer بـ$offset دقيقة',
          _ => 'قبل $prayer بـ${-offset} دقيقة',
        };

    final startAnchor = PrayerAnchor.tryParse(rule.startsAnchor);
    final endAnchor = PrayerAnchor.tryParse(rule.endsAnchor);

    final start = startAnchor == null ? _hhmm(rule.startsAt) : relative(startAnchor.label, rule.startsOffset);
    final end = rule.endsAnchor == ShiftRule.duration
        ? 'لمدة ${rule.endsOffset} دقيقة'
        : endAnchor == null
            ? _hhmm(rule.endsAt)
            : relative(endAnchor.label, rule.endsOffset);

    return '$start ← $end';
  }

  static String _hhmm(String time) => time.split(':').take(2).join(':');

  static int _clockMinutes(String time) {
    final parts = time.split(':');

    return int.parse(parts[0]) * 60 + (parts.length > 1 ? int.parse(parts[1]) : 0);
  }
}
