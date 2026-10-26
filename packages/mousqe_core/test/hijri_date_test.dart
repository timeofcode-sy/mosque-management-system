import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_core/mousqe_core.dart';

void main() {
  group('HijriDate', () {
    test('matches the dashboard (Umm al-Qura), not the tabular calendar', () {
      // اللوحةُ تطبع هذا اليومَ «9 جمادى الأولى 1448»؛ والتقويمُ الجدوليّ يقول 8.
      expect(HijriDate.long(DateTime(2026, 10, 20)), '9 جمادى الأولى 1448');
    });

    test('the turn of the year, as the dashboard prints it', () {
      expect(HijriDate.long(DateTime(2026, 6, 15)), '29 ذو الحجة 1447');
      expect(HijriDate.long(DateTime(2026, 6, 16)), '1 محرم 1448');
      expect(HijriDate.long(DateTime(2026, 6, 17)), '2 محرم 1448');
    });

    test('a date outside the table is left out rather than guessed', () {
      expect(HijriDate.long(DateTime(1990, 1, 1)), isNull);
      expect(HijriDate.long(DateTime(2200, 1, 1)), isNull);
      expect(HijriDate.slashed(DateTime(1990, 1, 1)), isNull);
    });

    test('the registration form slashes it as the server stores it', () {
      // `HijriDate::slashed` في الخادم يحفظ هذين التاريخين هكذا حرفاً بحرف.
      expect(HijriDate.slashed(DateTime(2026, 9, 1)), '1448/03/19');
      expect(HijriDate.slashed(DateTime(2026, 10, 26)), '1448/05/15');
      expect(HijriDate.slashed(DateTime(2026, 6, 16)), '1448/01/01');
    });
  });
}
