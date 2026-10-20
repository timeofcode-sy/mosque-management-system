import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_core/mousqe_core.dart';

/// المواقيتُ على الجهاز هي مواقيتُ الخادم: الملفُّ نفسُه الذي يختبر به الخادمُ معايرتَه
/// (`backend/tests/Fixtures/awqaf-damascus.json` — 111 يوماً من وزارة الأوقاف) بالهامش نفسِه.
void main() {
  const times = PrayerTimes(PrayerZone.damascus);

  test('Damascus times match the Ministry of Awqaf within a minute (asr within two)', () {
    final fixture = jsonDecode(
      File('../../backend/tests/Fixtures/awqaf-damascus.json').readAsStringSync(),
    ) as Map<String, dynamic>;
    final days = (fixture['days'] as List).cast<Map<String, dynamic>>();
    final worst = <PrayerAnchor, int>{};

    for (final day in days) {
      final computed = times.minutesOn(DateTime.parse(day['date'] as String));

      for (final anchor in PrayerAnchor.values) {
        final parts = (day[anchor.name] as String).split(':').map(int.parse).toList();
        final error = (computed[anchor]! - (parts[0] * 60 + parts[1])).abs();
        worst[anchor] = error > (worst[anchor] ?? 0) ? error : (worst[anchor] ?? 0);
      }
    }

    expect(days, hasLength(111));
    expect(worst, {
      PrayerAnchor.fajr: 1,
      PrayerAnchor.sunrise: 1,
      PrayerAnchor.dhuhr: 1,
      PrayerAnchor.asr: 2,
      PrayerAnchor.maghrib: 1,
      PrayerAnchor.isha: 1,
    });
  });

  group('ShiftSchedule', () {
    const afterIsha = ShiftRule(
      startsAt: '19:00:00',
      endsAt: '20:00:00',
      startsAnchor: 'isha',
      startsOffset: 15,
      endsAnchor: ShiftRule.duration,
      endsOffset: 60,
    );

    test('after isha for an hour moves with the prayer, day by day', () {
      for (final day in [DateTime(2027, 1, 16), DateTime(2027, 8, 25)]) {
        final start = times.minutesOf(PrayerAnchor.isha, day) + 15;

        expect(ShiftSchedule.startsOn(afterIsha, day, PrayerZone.damascus), PrayerTimes.clock(start));
        expect(ShiftSchedule.endsOn(afterIsha, day, PrayerZone.damascus), PrayerTimes.clock(start + 60));
      }

      expect(ShiftSchedule.describe(afterIsha), 'بعد العشاء بـ15 دقيقة ← لمدة 60 دقيقة');
    });

    test('a fixed shift keeps its clock', () {
      const fixed = ShiftRule(startsAt: '08:00:00', endsAt: '11:00:00');

      expect(ShiftSchedule.startsOn(fixed, DateTime(2027, 8, 25), PrayerZone.damascus), '08:00');
      expect(fixed.followsPrayer, isFalse);
      expect(ShiftSchedule.describe(fixed), '08:00 ← 11:00');
    });

    test('late minutes are measured from that day\'s prayer', () {
      final day = DateTime(2027, 8, 25);
      final start = times.minutesOf(PrayerAnchor.isha, day) + 15;
      final arrival = DateTime(2027, 8, 25, (start + 12) ~/ 60, (start + 12) % 60);

      expect(
        LateMinutes.forSession(
          shiftStartsAt: ShiftSchedule.startsOn(afterIsha, day, PrayerZone.damascus),
          sessionDate: day,
          recordedAt: arrival,
        ),
        12,
      );
    });
  });

  test('the zone arrives in the bootstrap snapshot, and an older server falls back to Damascus', () {
    expect(PrayerZone.fromJson(const {'latitude': 33.5138}).adjustments['maghrib'], 2.4);
    expect(PrayerZone.fromJson(PrayerZone.damascus.toJson()).ishaAngle, 16.7);
  });
}
