import 'package:drift/drift.dart';

/// نظير جدول `teachers` الخادمي — أعمدة العرض لا الاستمارة كاملة.
@DataClassName('TeacherRow')
class Teachers extends Table {
  IntColumn get id => integer().autoIncrement()();
  TextColumn get uuid => text().unique()();
  IntColumn get instituteId => integer()();
  TextColumn get displayName => text()();
  TextColumn get phone => text().nullable()();
  TextColumn get photoPath => text().nullable()();
  TextColumn get status => text().withDefault(const Constant('active'))();

  /// صلاحياتُ الأستاذ الفردية (`Teacher::PERMISSIONS`) — 🔄 schemaVersion 10. تعرضها
  /// استمارةُ الأستاذ في الديسكتوب مفاتيحَ، فلا بدّ أن تُخزَّن لتُعرض بقيمها.
  BoolColumn get canConductExams => boolean().withDefault(const Constant(true))();
  BoolColumn get canReciteHadith => boolean().withDefault(const Constant(false))();
  BoolColumn get canReciteMutun => boolean().withDefault(const Constant(false))();

  /// ✅ م.12.3 — تسجيلُ حضور الدروس الجماعية (`teachers.can_take_lesson_attendance`).
  BoolColumn get canTakeLessonAttendance => boolean().withDefault(const Constant(false))();
}
