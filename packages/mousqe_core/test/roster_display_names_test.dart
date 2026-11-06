import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_core/mousqe_core.dart';

RosterEntry _student(int id, String first, String father, String family) => RosterEntry(
      studentId: id,
      studentUuid: 'stu-$id',
      fullName: '$first $father $family',
      shortName: '$first $family',
      status: AttendanceStatus.present,
      origin: AttendanceOrigin.synced,
      lateMinutes: null,
      note: null,
      recordedAt: null,
    );

void main() {
  test('the roll shows the name and the family name, without the father', () {
    final names = RosterEntry.displayNames([
      _student(1, 'علي', 'حسن', 'الشامي'),
      _student(2, 'أحمد', 'محمد', 'بيضون'),
    ]);

    expect(names, {1: 'علي الشامي', 2: 'أحمد بيضون'});
  });

  test('students who share both in one circle get their full names', () {
    final names = RosterEntry.displayNames([
      _student(1, 'أحمد', 'أيمن', 'شولح'),
      _student(2, 'أحمد', 'محمد', 'شولح'),
      _student(3, 'أنور', 'ياسين', 'التوم'),
    ]);

    expect(names, {
      1: 'أحمد أيمن شولح',
      2: 'أحمد محمد شولح',
      3: 'أنور التوم',
    });
  });

  test('a value passed with clearLateMinutes is the new value, not erased with the old', () {
    final old = _student(1, 'علي', 'حسن', 'الشامي').copyWith(lateMinutes: 3, lateMinutesOverride: 3);

    final corrected = old.copyWith(clearLateMinutes: true, lateMinutes: 12, lateMinutesOverride: 12);
    expect(corrected.lateMinutes, 12);
    expect(corrected.lateMinutesOverride, 12);

    final computed = old.copyWith(clearLateMinutes: true, lateMinutes: 7);
    expect(computed.lateMinutes, 7);
    expect(computed.lateMinutesOverride, isNull);

    final cleared = old.copyWith(clearLateMinutes: true);
    expect(cleared.lateMinutes, isNull);
    expect(cleared.lateMinutesOverride, isNull);
  });

  test('a copy keeps the short name', () {
    final entry = _student(1, 'علي', 'حسن', 'الشامي');

    expect(entry.copyWith(status: AttendanceStatus.late).shortName, 'علي الشامي');
  });
}
