import 'package:drift/drift.dart';

/// نظيرُ جدول `badges` الخادمي — م.10.4: كتالوجُ شارات المعهد.
///
/// يحتاجه تطبيقُ الأستاذ أوف-لاين ليعرض ما يحقّ له منحُه من الشارات اليدوية
/// (`teacher_can_award`) في ورقة الطالب. والعمودُ الذي لا يقرؤه الجهاز لا يُخزَّن.
@DataClassName('BadgeRow')
class Badges extends Table {
  IntColumn get id => integer().autoIncrement()();
  TextColumn get uuid => text().unique()();
  TextColumn get name => text()();
  TextColumn get icon => text().withDefault(const Constant('medal'))();
  TextColumn get tier => text().withDefault(const Constant('bronze'))();
  TextColumn get category => text()();
  TextColumn get kind => text()();
  TextColumn get period => text().nullable()();
  BoolColumn get teacherCanAward => boolean().withDefault(const Constant(false))();
  BoolColumn get isActive => boolean().withDefault(const Constant(true))();
  IntColumn get sortOrder => integer().withDefault(const Constant(0))();
}

/// نظيرُ جدول `student_badges` الخادمي — م.10.4: أوسمةُ الطلاب.
///
/// والوسامُ الذي يمنحه الأستاذ أوف-لاين يُكتب هنا فوراً بمعرّفٍ محليٍّ مؤقّت
/// ([CircleRepository.awardBadge])، ثم يصل صفُّه من السحب بمعرّف الخادم ونفس `uuid`
/// فيحلّ محلّه (`_put` يستهدف `uuid`).
@DataClassName('StudentBadgeRow')
class StudentBadges extends Table {
  IntColumn get id => integer().autoIncrement()();
  TextColumn get uuid => text().unique()();
  IntColumn get badgeId => integer()();
  IntColumn get studentId => integer()();
  DateTimeColumn get awardedOn => dateTime()();
  TextColumn get scopeLabel => text().nullable()();
  IntColumn get rank => integer().nullable()();
  RealColumn get value => real().nullable()();
  TextColumn get note => text().nullable()();
  IntColumn get awardedBy => integer().nullable()();
}
