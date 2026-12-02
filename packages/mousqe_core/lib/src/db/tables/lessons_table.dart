import 'package:drift/drift.dart';

/// ✅ م.12.3 — الدروسُ الجماعية كما يسحبها الجهاز (`lesson_categories` · `lessons` · `lesson_circles` ·
/// `lesson_sessions` · `lesson_attendances`)، وطبقتان محليتان لما لم يصل الخادمَ بعد: موعدٌ فُتح أو أُنهي
/// على الجهاز ([LocalLessonSessions])، وحضورٌ سُجّل عليه ([LocalLessonAttendances]) — كمسودّات التفقّد.

@DataClassName('LessonCategoryRow')
class LessonCategories extends Table {
  IntColumn get id => integer().autoIncrement()();
  TextColumn get uuid => text().unique()();
  IntColumn get instituteId => integer()();
  TextColumn get name => text()();
  TextColumn get color => text().nullable()();
  IntColumn get sortOrder => integer().withDefault(const Constant(0))();
  BoolColumn get isActive => boolean().withDefault(const Constant(true))();
}

@DataClassName('LessonRow')
class Lessons extends Table {
  IntColumn get id => integer().autoIncrement()();
  TextColumn get uuid => text().unique()();
  IntColumn get instituteId => integer()();
  IntColumn get lessonCategoryId => integer().nullable()();
  TextColumn get title => text()();
  TextColumn get presenterName => text().nullable()();
  IntColumn get presenterTeacherId => integer().nullable()();
  TextColumn get location => text().nullable()();

  /// `institute` | `circles`
  TextColumn get audience => text().withDefault(const Constant('institute'))();

  /// 1.5.1: درسُ المعهد كلِّه يضمّ الطلابَ بلا حلقةٍ أيضاً — نظيرُ `lessons.include_unassigned`.
  BoolColumn get includeUnassigned =>
      boolean().withDefault(const Constant(true))();

  /// `once` | `weekly`
  TextColumn get schedule => text().withDefault(const Constant('once'))();
  DateTimeColumn get startsOn => dateTime()();
  DateTimeColumn get endsOn => dateTime().nullable()();

  /// JSON: أيامُ الأسبوع بترقيم الخادم (0 = الأحد).
  TextColumn get weekdays => text().nullable()();

  /// `HH:mm`
  TextColumn get startTime => text().nullable()();
  TextColumn get endTime => text().nullable()();

  /// JSON: نقاطُ الدرس الخاصة إن خالف إعدادَ المعهد.
  TextColumn get points => text().nullable()();
  BoolColumn get isActive => boolean().withDefault(const Constant(true))();
}

@DataClassName('LessonCircleRow')
class LessonCircles extends Table {
  IntColumn get id => integer().autoIncrement()();
  TextColumn get uuid => text().unique()();
  IntColumn get lessonId => integer()();
  IntColumn get circleId => integer()();
}

@DataClassName('LessonSessionRow')
class LessonSessions extends Table {
  IntColumn get id => integer().autoIncrement()();
  TextColumn get uuid => text().unique()();
  IntColumn get lessonId => integer()();
  DateTimeColumn get sessionDate => dateTime()();
  TextColumn get status => text().withDefault(const Constant('draft'))();
}

@DataClassName('LessonAttendanceRow')
class LessonAttendances extends Table {
  IntColumn get id => integer().autoIncrement()();
  TextColumn get uuid => text().unique()();
  IntColumn get lessonSessionId => integer()();
  IntColumn get studentId => integer()();
  TextColumn get status => text().withDefault(const Constant('present'))();
  IntColumn get lateMinutes => integer().nullable()();
  TextColumn get method => text().nullable()();
  DateTimeColumn get recordedAt => dateTime()();
}

/// موعدٌ فتحه هذا الجهاز أو أنهاه ولم يُحسم على الخادم بعد — بمفتاحه الطبيعي.
@DataClassName('LocalLessonSessionRow')
class LocalLessonSessions extends Table {
  IntColumn get lessonId => integer()();
  DateTimeColumn get sessionDate => dateTime()();
  TextColumn get uuid => text()();
  BoolColumn get completed => boolean().withDefault(const Constant(false))();

  @override
  Set<Column> get primaryKey => {lessonId, sessionDate};
}

/// حضورٌ سُجّل على هذا الجهاز ولم يُحسم على الخادم بعد.
@DataClassName('LocalLessonAttendanceRow')
class LocalLessonAttendances extends Table {
  IntColumn get lessonId => integer()();
  DateTimeColumn get sessionDate => dateTime()();
  IntColumn get studentId => integer()();
  TextColumn get status => text()();
  IntColumn get lateMinutes => integer().nullable()();
  TextColumn get method => text().nullable()();
  DateTimeColumn get recordedAt => dateTime()();

  @override
  Set<Column> get primaryKey => {lessonId, sessionDate, studentId};
}
