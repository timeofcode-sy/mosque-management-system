import 'dart:io';

import 'package:drift/drift.dart';
import 'package:drift/native.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';

import 'tables/absence_excuses_table.dart';
import 'tables/app_state_table.dart';
import 'tables/attendance_sessions_table.dart';
import 'tables/attendances_table.dart';
import 'tables/badges_table.dart';
import 'tables/circles_table.dart';
import 'tables/course_circle_teachers_table.dart';
import 'tables/course_circles_table.dart';
import 'tables/courses_table.dart';
import 'tables/curricula_table.dart';
import 'tables/curriculum_items_table.dart';
import 'tables/custom_field_values_table.dart';
import 'tables/custom_fields_table.dart';
import 'tables/enrollments_table.dart';
import 'tables/guardian_student_table.dart';
import 'tables/guardians_table.dart';
import 'tables/institutes_table.dart';
import 'tables/lessons_table.dart';
import 'tables/library_loans_table.dart';
import 'tables/local_attendances_table.dart';
import 'tables/local_points_table.dart';
import 'tables/local_recitations_table.dart';
import 'tables/local_sessions_table.dart';
import 'tables/local_teacher_attendances_table.dart';
import 'tables/pending_operations_table.dart';
import 'tables/personal_traits_table.dart';
import 'tables/recitations_table.dart';
import 'tables/shift_days_table.dart';
import 'tables/shifts_table.dart';
import 'tables/student_curriculum_progress_table.dart';
import 'tables/student_points_table.dart';
import 'tables/student_trait_table.dart';
import 'tables/students_table.dart';
import 'tables/sync_state_table.dart';
import 'tables/teacher_attendances_table.dart';
import 'tables/teachers_table.dart';

part 'database.g.dart';

/// ملفُّ مخزن الحساب الأوّل — ولكلّ حسابٍ أُضيف بعده ملفُّه ([AppDatabase.fileFor]).
const String defaultDatabaseFile = 'mousqe.sqlite';

/// مجلّدُ ملفّات المخزن: «مستنداتُ» التطبيق الخاصّة على أندرويد كما كانت، ومجلّدُ بياناته على ويندوز.
///
/// 🔄 1.3.0 — `getApplicationDocumentsDirectory` على ويندوز هو مجلّدُ «المستندات» الذي يفتحه صاحبُ
/// الحاسوب كلَّ يوم، فلا يليق أن يجد فيه ملفّاتِ قاعدةٍ لا تعنيه. وهو ما كان برنامجُ الإدارة يتجنّبه.
Future<Directory> databaseDirectory() =>
    Platform.isWindows ? getApplicationSupportDirectory() : getApplicationDocumentsDirectory();

QueryExecutor _openConnection([String name = defaultDatabaseFile]) {
  return LazyDatabase(() async {
    final directory = await databaseDirectory();
    final file = File(p.join(directory.path, name));
    return NativeDatabase.createInBackground(
      file,
      // WAL: القراءةُ لا تنتظر كتابةَ السحب، فلا تتجمّد الشاشة أثناء المزامنة. وNORMAL آمنٌ مع WAL.
      setup: (database) {
        database.execute('PRAGMA journal_mode = WAL');
        database.execute('PRAGMA synchronous = NORMAL');
      },
    );
  });
}

/// فهارسُ ما تقرؤه الشاشات: `uuid` وحده كان مفهرساً، وكشفُ الحلقة يمسح جداولَ بعشرات الآلاف.
/// تُبنى عند الفتح لأنها لا تغيّر البيانات، و`IF NOT EXISTS` يجعلها بلا كلفةٍ بعد أوّل مرة.
const _readIndexes = <String, String>{
  'idx_attendances_session': 'attendances (attendance_session_id)',
  'idx_attendances_student': 'attendances (student_id)',
  'idx_teacher_attendances_session': 'teacher_attendances (attendance_session_id)',
  'idx_recitations_student': 'recitations (student_id)',
  'idx_recitations_session': 'recitations (attendance_session_id)',
  'idx_enrollments_circle': 'enrollments (course_circle_id)',
  'idx_enrollments_student': 'enrollments (student_id)',
  'idx_sessions_circle': 'attendance_sessions (course_circle_id)',
  'idx_points_student': 'student_points (student_id)',
  'idx_progress_student': 'student_curriculum_progress (student_id)',
  'idx_guardian_student_student': 'guardian_student (student_id)',
  'idx_loans_student': 'library_loans (student_id)',
  'idx_custom_values_entity': 'custom_field_values (entity_id)',
  'idx_lesson_sessions_lesson': 'lesson_sessions (lesson_id)',
  'idx_lesson_attendances_session': 'lesson_attendances (lesson_session_id)',
  'idx_lesson_attendances_student': 'lesson_attendances (student_id)',
};

@DriftDatabase(tables: [
  Institutes,
  Courses,
  Circles,
  Shifts,
  ShiftDays,
  CourseCircles,
  Teachers,
  CourseCircleTeachers,
  Students,
  Guardians,
  GuardianStudentTable,
  PersonalTraits,
  StudentTraitTable,
  Curricula,
  CurriculumItems,
  StudentCurriculumProgressTable,
  CustomFields,
  CustomFieldValues,
  Enrollments,
  AttendanceSessions,
  Attendances,
  TeacherAttendances,
  Recitations,
  AbsenceExcusesTable,
  StudentPoints,
  Badges,
  StudentBadges,
  LibraryLoans,
  LessonCategories,
  Lessons,
  LessonCircles,
  LessonSessions,
  LessonAttendances,
  LocalLessonSessions,
  LocalLessonAttendances,
  LocalSessions,
  LocalAttendances,
  LocalTeacherAttendances,
  LocalRecitations,
  LocalPoints,
  PendingOperations,
  SyncState,
  AppState,
])
class AppDatabase extends _$AppDatabase {
  AppDatabase([QueryExecutor? executor]) : super(executor ?? _openConnection());

  /// 🔄 1.2.0 — مخزنُ حسابٍ بعينه على جهازٍ يحمل أكثرَ من حساب: لكلٍّ ملفُّه، فلا يختلط طابورُ أستاذٍ
  /// بطابور آخر، ولا يُمسح مخزنُ حسابٍ حين يُبدَّل إلى غيره.
  AppDatabase.named(String file) : super(_openConnection(file));

  /// اسمُ ملفّ مخزن الحساب: الأوّلُ (`null`) على ملفّه القديم، وما بعده على ملفٍّ باسمه.
  static String fileFor(String? namespace) => namespace == null ? defaultDatabaseFile : 'mousqe_$namespace.sqlite';

  /// يحذف ملفَّ مخزن حسابٍ أُزيل — بعد إغلاقه.
  static Future<void> deleteFile(String file) async {
    final directory = await databaseDirectory();
    for (final suffix in const ['', '-wal', '-shm', '-journal']) {
      final target = File(p.join(directory.path, '$file$suffix'));
      if (await target.exists()) {
        await target.delete();
      }
    }
  }

  @override
  int get schemaVersion => 15;

  /// 14 ⇒ 15 (1.5.1): `include_unassigned` على `lessons` — درسُ المعهد كلِّه يضمّ من لا حلقةَ له. ويُعاد السحب
  /// من أوّله ليملأه ما اختاره المعهدُ قبل الترقية.
  ///
  /// 13 ⇒ 14 (1.5.0): الدروسُ الجماعية (م.12.3) — خمسةُ جداول من الخادم وطبقتان محليتان. ويُعاد السحبُ من
  /// أوّله: صفوفُ الدروس وصلت قبل الترقية وأُسقطت لأن لا جدولَ لها، وعمودُ إذن الأستاذ الجديد كذلك.
  ///
  /// 12 ⇒ 13 (1.2.4): يُعاد السحبُ من أوّله ليسقط الرقمُ الوطني من أجهزة الأساتذة، فالخادمُ صار لا يرسله
  /// إلا لمن يدير الطلاب، والصفُّ المخزَّن لا يتغيّر من تلقاء نفسه. والطابورُ لا يُمسّ.
  ///
  /// 11 ⇒ 12 (1.2.2): `awarded_by` على `student_points` — حدُّ الأستاذ اليومي يُحسب بلا شبكة. ولا يُعاد
  /// السحب: الصفوفُ السابقة تبقى بلا مانح فلا تُحسب، والخادمُ يحكم يومَ الترقية نفسَه.
  ///
  /// 9 ⇒ 10: بندُ الحديث أو المتن على مسودّة التسميع (`curriculum_item_id`)، وسورتاها
  /// اختياريّتان — فتسميعُ الحديث والمتون مدى من أرقامٍ داخل بندٍ لا بين سورتين.
  /// وصلاحياتُ الأستاذ الفردية الثلاث على `teachers` (`can_conduct_exams` ·
  /// `can_recite_hadith` · `can_recite_mutun`)، ويُعاد السحبُ من أوّله ليملأها.
  ///
  /// 7 ⇒ 8: نوعُ ملاحظة التفقّد (`note_polarity`) على المسودّة المحلية — كان
  /// الجدولُ المتزامن يحمله منذ وصل من الخادم، والمسودّةُ وحدها بلا عمودٍ له،
  /// فلم يكن للأستاذ أن يقول إن ملاحظتَه ثناءٌ أو تنبيه.
  ///
  /// 6 ⇒ 7: اسمُ وليِّ الأمر بقسمين — عمودا `first_name` و`family_name` على
  /// `guardians`. لا يُعاد السحب: حمولاتُ `change_log` القديمة لقطاتٌ بلا القسمين،
  /// فالصفُّ المخزَّن يبقيهما `null` وتقسمه الاستمارةُ عند فتحه
  /// (`GuardianDraft.fromFullName`)، وأوّلُ حفظٍ يكتبهما.
  ///
  /// 5 ⇒ 6 (م.6.5): **الاستمارةُ والكتالوج** — عشرةُ جداول كان `sync/pull`
  /// يُسقطها على الأرض منذ م.4 لأن لا صفَّ drift يستقبلها (`guardians` ·
  /// `guardian_student` · `traits` · `student_trait` · `curricula` ·
  /// `curriculum_items` · `student_curriculum_progress` · `custom_fields` ·
  /// `custom_field_values` · `shift_days`)، وخمسةَ عشرَ عموداً على `students`.
  ///
  /// وهي عمودٌ في حجّة المرحلة كلِّها: استمارةُ التسجيل تُكتب **أوف-لاين**، فلا
  /// يكفي أن تصل حقولُها في الحمولة — لا بدّ أن تُخزَّن، وإلا فُتحت الاستمارةُ
  /// نصفَ فارغة وحُفظت فمحت ما لم تعرضه.
  ///
  /// 4 ⇒ 5 (م.6.4): تفقّدُ الأساتذة — `teacher_attendances` المتزامن ومسودّتُه
  /// المحلية، وعمودُ `locked` على المسودّة. الجدولُ الخادمي يُبثّ في `change_log`
  /// منذ م.4 وكان `SyncPayloadApplier` **يُسقطه على الأرض** لأن لا صفَّ يستقبله؛
  /// والديسكتوبُ أوّلُ عميلٍ يتفقّد الأساتذة، فهو أوّلُ من يحتاجه.
  ///
  /// 3 ⇒ 4 (م.6.2): عمودا عزل العملية المرفوضة — `failed_reason` و`failed_at`.
  /// الخادم صار يردّ المرفوضةَ في `failed[]` بدل أن تُسقط الدفعة معها (م.6.1)،
  /// وهذا شقُّها في العميل: تُعزَل في الطابور بلا حذفٍ ولا إعادةِ إرسال، وتُعرض
  /// لصاحب الجهاز — [SYNC-PROTOCOL.md §10] البند 10.
  ///
  /// 2 ⇒ 3 (م.5.4): مسودّتا التسميع والنقاط — بهما يرى الأستاذ ما سجّله قبل أن
  /// يؤكّده الخادم، فيملك تصحيحَه وحذفَه أوف-لاين.
  ///
  /// 1 ⇒ 2 (م.5.3): الجداول الخمسة التي كان `sync/pull` يُسقطها على الأرض —
  /// `circles` و`shifts` و`teachers` و`course_circle_teachers` و`enrollments` —
  /// زائداً `app_state` للقطة `/bootstrap`، وجدولَي المسودّة المحلية، وعمودَ
  /// `last_pulled_at` في `sync_state`.
  @override
  MigrationStrategy get migration => MigrationStrategy(
        onCreate: (m) => m.createAll(),
        beforeOpen: (_) async {
          for (final MapEntry(key: name, value: target) in _readIndexes.entries) {
            await customStatement('CREATE INDEX IF NOT EXISTS $name ON $target');
          }
        },
        onUpgrade: (m, from, to) async {
          if (from < 2) {
            await m.createTable(circles);
            await m.createTable(shifts);
            await m.createTable(teachers);
            await m.createTable(courseCircleTeachers);
            await m.createTable(enrollments);
            await m.createTable(appState);
            await m.createTable(localSessions);
            await m.createTable(localAttendances);
            await m.addColumn(pendingOperations, pendingOperations.sequence);
            await m.addColumn(syncState, syncState.lastPulledAt);
          }

          if (from < 3) {
            await m.createTable(localRecitations);
            await m.createTable(localPoints);
          }

          if (from < 4) {
            await m.addColumn(pendingOperations, pendingOperations.failedReason);
            await m.addColumn(pendingOperations, pendingOperations.failedAt);
          }

          if (from < 5) {
            await m.createTable(teacherAttendances);
            await m.createTable(localTeacherAttendances);
            await m.addColumn(localSessions, localSessions.locked);
          }

          if (from < 6) {
            await m.createTable(guardians);
            await m.createTable(guardianStudentTable);
            await m.createTable(personalTraits);
            await m.createTable(studentTraitTable);
            await m.createTable(curricula);
            await m.createTable(curriculumItems);
            await m.createTable(studentCurriculumProgressTable);
            await m.createTable(customFields);
            await m.createTable(customFieldValues);
            await m.createTable(shiftDays);

            for (final GeneratedColumn<Object> column in <GeneratedColumn<Object>>[
              students.registrationDate,
              students.registrationDateHijri,
              students.birthDate,
              students.birthPlace,
              students.gender,
              students.nationalId,
              students.gradeLevel,
              students.studentJob,
              students.phone,
              students.permanentAddress,
              students.currentAddress,
              students.familyMembersCount,
              students.studentHealthStatus,
              students.familyHealthStatus,
              students.notes,
            ]) {
              await m.addColumn(students, column);
            }

            // الأعمدةُ الجديدة تُملأ بالسحب لا بالهجرة: صفوفُ الطلاب المخزَّنة
            // وصلت بحمولةٍ كاملة وحُفظ منها ثُمنُها، ولا سبيل إلى استرجاع ما
            // أُهمل إلا من الخادم. فيُصفَّر المؤشّرُ ليعيد السحبَ من أوّله —
            // نفسُ ما يفعله تبديلُ المعهد (م.6.3)، وثمنُه دورةٌ واحدة.
            await customStatement('DELETE FROM sync_state');
          }

          if (from < 7) {
            await m.addColumn(guardians, guardians.firstName);
            await m.addColumn(guardians, guardians.familyName);
          }

          if (from < 8) {
            await m.addColumn(localAttendances, localAttendances.notePolarity);
          }

          // الدوامُ المربوط بالصلاة: صلاةُ كل طرفٍ وإزاحتُه.
          if (from < 9) {
            await m.addColumn(shifts, shifts.startsAnchor);
            await m.addColumn(shifts, shifts.startsOffset);
            await m.addColumn(shifts, shifts.endsAnchor);
            await m.addColumn(shifts, shifts.endsOffset);
          }

          // تسميعُ الحديث والمتون: بندٌ ومدى من أرقام بلا سورة — فتصير السورتان
          // اختياريّتين في المسودّة، وهو تغييرُ قيدٍ لا يقع إلا بإعادة بناء الجدول.
          if (from < 10) {
            await m.alterTable(
              TableMigration(
                localRecitations,
                newColumns: [localRecitations.curriculumItemId],
              ),
            );

            // صلاحياتُ الأستاذ الفردية. وتُملأ بالسحب لا بالهجرة: إذنٌ مُنح من اللوحة
            // قبل هذا الإصدار وصل الجهازَ وأُسقط لأن لا عمودَ له — فيُصفَّر المؤشّر
            // ليعيد السحبَ من أوّله، كما في 5 ⇒ 6.
            await m.addColumn(teachers, teachers.canConductExams);
            await m.addColumn(teachers, teachers.canReciteHadith);
            await m.addColumn(teachers, teachers.canReciteMutun);
            await customStatement('DELETE FROM sync_state');
          }

          // م.10.4 — الشاراتُ والمكتبة: كتالوجُ الشارات وأوسمةُ الطلاب (يمنح الأستاذ
          // اليدويةَ أوف-لاين) والإعاراتُ (نقاطُ المكتبة مصدرٌ سادس في تقرير النقاط).
          // صفوفُها وصلت الجهازَ قبل الترقية وأُسقطت لأن لا جدولَ لها، فيُعاد السحبُ من أوّله.
          if (from < 11) {
            await m.createTable(badges);
            await m.createTable(studentBadges);
            await m.createTable(libraryLoans);
            await customStatement('DELETE FROM sync_state');
          }

          if (from < 12) {
            await m.addColumn(studentPoints, studentPoints.awardedBy);
          }

          if (from < 13) {
            await customStatement('DELETE FROM sync_state');
          }

          if (from < 14) {
            await m.createTable(lessonCategories);
            await m.createTable(lessons);
            await m.createTable(lessonCircles);
            await m.createTable(lessonSessions);
            await m.createTable(lessonAttendances);
            await m.createTable(localLessonSessions);
            await m.createTable(localLessonAttendances);
            await m.addColumn(teachers, teachers.canTakeLessonAttendance);
            await customStatement('DELETE FROM sync_state');
          }

          if (from >= 14 && from < 15) {
            await m.addColumn(lessons, lessons.includeUnassigned);
            await customStatement('DELETE FROM sync_state');
          }
        },
      );

  /// قيمةٌ محفوظة في [AppState]، أو `null` إن لم تُكتب بعد.
  Future<String?> readAppState(String key) async {
    final row = await (select(appState)..where((t) => t.key.equals(key))).getSingleOrNull();

    return row?.value;
  }

  Future<void> writeAppState(String key, String value) {
    return into(appState).insertOnConflictUpdate(AppStateRow(key: key, value: value));
  }

  /// تُستدعى عند `403 هذا الحساب مقفل` — تمسح كل الجداول المتزامنة وتصفّر
  /// `sync_state`، فيبدأ الجهاز من الصفر عند دخولٍ جديد.
  /// [SYNC-PROTOCOL.md §8](../../../../docs/SYNC-PROTOCOL.md) البند 10.
  Future<void> clearAll() async {
    await transaction(() async {
      for (final table in allTables) {
        await delete(table).go();
      }
    });
  }

  /// يمسح ما جاء من الخادم ويُبقي ما لم يصله: الطابورَ والمسودّاتِ وحالةَ الجلسة.
  /// يُستدعى حين يعود الخادمُ إلى نسخةٍ أقدم ([SYNC-PROTOCOL.md §4](../../../../docs/SYNC-PROTOCOL.md)).
  Future<void> clearSynced() async {
    final kept = <String>{
      pendingOperations.actualTableName,
      appState.actualTableName,
      localSessions.actualTableName,
      localAttendances.actualTableName,
      localTeacherAttendances.actualTableName,
      localRecitations.actualTableName,
      localPoints.actualTableName,
      localLessonSessions.actualTableName,
      localLessonAttendances.actualTableName,
    };

    await transaction(() async {
      for (final table in allTables) {
        if (!kept.contains(table.actualTableName)) {
          await delete(table).go();
        }
      }
    });
  }
}
