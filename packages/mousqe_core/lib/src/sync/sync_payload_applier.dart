import 'dart:convert';

import 'package:drift/drift.dart';

import '../db/database.dart';
import '../media/media_operations.dart';

/// يطبّق صفّاً واحداً من `change_log` على drift — [SYNC-PROTOCOL.md §8](../../../../docs/SYNC-PROTOCOL.md)
/// البند 6: `create`/`update` ⇒ `insertOnConflictUpdate` بمطابقة `uuid`، و`delete`
/// ⇒ حذف الصفّ بمطابقة `uuid` (الحمولة `null` في الحذف).
///
/// الحمولة خامة (`$model->toArray()`) لا شكل الـ API Resource — التحويل الوحيد
/// المطلوب هو JSON→drift row، لا إعادة تسمية حقول — بما فيها `id` نفسه: الحمولة
/// تحمل مفاتيحَ أجنبية بمعرّفاتٍ **رقمية خادمية** (`attendance_session_id`،
/// `student_id`…)، فلو تُرك المفتاح الأساسي المحلي لعدّاد drift لَما طابق أيُّ
/// مفتاحٍ أجنبيٍّ صفَّه، ولَبقيت صفوفُ الحضور معلَّقةً بلا جلسة.
///
/// وهي **مرّت بأنواع Eloquent**:
/// عمودٌ عليه `'boolean'` يصل `true` لا `1`، وعمودٌ عليه `'array'` يصل كائناً لا
/// نصّاً، وعمودٌ `decimal` قد يصل نصّاً. لذلك كل قراءة هنا تمرّ بمحوّلٍ متسامح
/// (`_bool` · `_int` · `_double` · `_date` · `_json`) لا بـ`as` مباشرة.
class SyncPayloadApplier {
  SyncPayloadApplier(this._db);

  final AppDatabase _db;

  /// [tableName] كما يصل في `change_log.table_name`، و[operation] هو
  /// `create`/`update`/`delete`، و[rowUuid] هو `change_log.row_uuid`.
  Future<void> apply({
    required String tableName,
    required String operation,
    required String rowUuid,
    Map<String, dynamic>? payload,
  }) async {
    if (operation == 'delete') {
      if (tableName == 'attendance_sessions') {
        await _deleteSessionRows(rowUuid);
      }

      await _deleteByUuid(tableName, rowUuid);
      return;
    }

    if (payload == null) {
      return;
    }

    await _upsert(tableName, payload);
  }

  /// حذفُ الجلسة يجرّ حضورَها في قاعدة الخادم بلا صفٍّ في `change_log`، فيسقط هنا بيده
  /// وإلا بقي صفوفاً يتيمة تدخل الإحصاءات. والجدولان لا مفاتيحَ أجنبية لهما في drift.
  Future<void> _deleteSessionRows(String sessionUuid) async {
    final session = await (_db.select(_db.attendanceSessions)
          ..where((t) => t.uuid.equals(sessionUuid)))
        .getSingleOrNull();

    if (session == null) {
      return;
    }

    await (_db.delete(_db.attendances)..where((t) => t.attendanceSessionId.equals(session.id))).go();
    await (_db.delete(_db.teacherAttendances)..where((t) => t.attendanceSessionId.equals(session.id))).go();
  }

  Future<void> _upsert(String tableName, Map<String, dynamic> payload) async {
    switch (tableName) {
      case 'institutes':
        await _put(_db.institutes, InstitutesCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          name: payload['name'] as String,
          shortName: Value(payload['short_name'] as String?),
          logoPath: await _mediaColumn(MediaTarget.institute, payload),
          settings: Value(_json(payload['settings'])),
          isActive: Value(_bool(payload['is_active'], orElse: true)),
        ));
      case 'courses':
        await _put(_db.courses, CoursesCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          instituteId: _int(payload['institute_id'])!,
          name: payload['name'] as String,
          startsOn: _day(payload['starts_on'])!,
          endsOn: Value(_day(payload['ends_on'])),
          status: Value(payload['status'] as String? ?? 'draft'),
          isCurrent: Value(_bool(payload['is_current'], orElse: false)),
        ));
      case 'circles':
        await _put(_db.circles, CirclesCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          instituteId: _int(payload['institute_id'])!,
          name: payload['name'] as String,
          level: Value(payload['level'] as String?),
          color: Value(payload['color'] as String?),
          sortOrder: Value(_int(payload['sort_order']) ?? 0),
          isActive: Value(_bool(payload['is_active'], orElse: true)),
        ));
      case 'shifts':
        await _put(_db.shifts, ShiftsCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          courseId: _int(payload['course_id'])!,
          name: payload['name'] as String,
          startsAt: payload['starts_at'] as String,
          endsAt: payload['ends_at'] as String,
          startsAnchor: Value(payload['starts_anchor'] as String?),
          startsOffset: Value(_int(payload['starts_offset']) ?? 0),
          endsAnchor: Value(payload['ends_anchor'] as String?),
          endsOffset: Value(_int(payload['ends_offset']) ?? 0),
          sortOrder: Value(_int(payload['sort_order']) ?? 0),
          isActive: Value(_bool(payload['is_active'], orElse: true)),
        ));
      case 'course_circles':
        await _put(_db.courseCircles, CourseCirclesCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          courseId: _int(payload['course_id'])!,
          circleId: _int(payload['circle_id'])!,
          shiftId: _int(payload['shift_id'])!,
          room: Value(payload['room'] as String?),
          capacity: Value(_int(payload['capacity'])),
          status: Value(payload['status'] as String? ?? 'active'),
        ));
      case 'teachers':
        await _put(_db.teachers, TeachersCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          instituteId: _int(payload['institute_id'])!,
          displayName: payload['display_name'] as String,
          phone: Value(payload['phone'] as String?),
          photoPath: await _mediaColumn(MediaTarget.teacher, payload),
          status: Value(payload['status'] as String? ?? 'active'),
          canConductExams: Value(_bool(payload['can_conduct_exams'], orElse: true)),
          canReciteHadith: Value(_bool(payload['can_recite_hadith'], orElse: false)),
          canReciteMutun: Value(_bool(payload['can_recite_mutun'], orElse: false)),
          canTakeLessonAttendance: Value(_bool(payload['can_take_lesson_attendance'], orElse: false)),
        ));
      case 'course_circle_teachers':
        await _put(_db.courseCircleTeachers, CourseCircleTeachersCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          courseCircleId: _int(payload['course_circle_id'])!,
          teacherId: _int(payload['teacher_id'])!,
          role: Value(payload['role'] as String? ?? 'main'),
          joinedOn: Value(_day(payload['joined_on'])),
          leftOn: Value(_day(payload['left_on'])),
        ));
      case 'shift_days':
        await _put(_db.shiftDays, ShiftDaysCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          shiftId: _int(payload['shift_id'])!,
          weekday: _int(payload['weekday'])!,
        ));
      // 🔄 م.6.5 — الاستمارةُ كاملةً لا أعمدةَ العرض: المشرفُ يحرّرها أوف-لاين،
      // وحفظُ ثُمنِها كان يعني فتحَ استمارةٍ نصفُها فارغ ثم محوَ ما لم يُعرض.
      case 'students':
        await _put(_db.students, StudentsCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          instituteId: _int(payload['institute_id'])!,
          registrationNo: Value(payload['registration_no'] as String?),
          registrationDate: Value(_day(payload['registration_date'])),
          registrationDateHijri: Value(payload['registration_date_hijri'] as String?),
          photoPath: await _mediaColumn(MediaTarget.student, payload),
          firstName: payload['first_name'] as String,
          fatherName: payload['father_name'] as String,
          familyName: payload['family_name'] as String,
          birthDate: Value(_day(payload['birth_date'])),
          birthPlace: Value(payload['birth_place'] as String?),
          gender: Value(payload['gender'] as String?),
          nationalId: Value(payload['national_id'] as String?),
          gradeLevel: Value(payload['grade_level'] as String?),
          studentJob: Value(payload['student_job'] as String?),
          phone: Value(payload['phone'] as String?),
          permanentAddress: Value(payload['permanent_address'] as String?),
          currentAddress: Value(payload['current_address'] as String?),
          familyMembersCount: Value(_int(payload['family_members_count'])),
          studentHealthStatus: Value(payload['student_health_status'] as String?),
          familyHealthStatus: Value(payload['family_health_status'] as String?),
          notes: Value(payload['notes'] as String?),
          status: Value(payload['status'] as String? ?? 'active'),
        ));
      case 'guardians':
        await _put(_db.guardians, GuardiansCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          instituteId: _int(payload['institute_id'])!,
          fullName: payload['full_name'] as String,
          firstName: Value(payload['first_name'] as String?),
          familyName: Value(payload['family_name'] as String?),
          phone: Value(payload['phone'] as String?),
          alternatePhone: Value(payload['alternate_phone'] as String?),
          occupation: Value(payload['occupation'] as String?),
          nationalId: Value(payload['national_id'] as String?),
          address: Value(payload['address'] as String?),
          isAlive: Value(_bool(payload['is_alive'], orElse: true)),
          notes: Value(payload['notes'] as String?),
        ));
      case 'guardian_student':
        await _put(_db.guardianStudentTable, GuardianStudentTableCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          guardianId: _int(payload['guardian_id'])!,
          studentId: _int(payload['student_id'])!,
          relation: Value(payload['relation'] as String? ?? 'father'),
          isPrimary: Value(_bool(payload['is_primary'], orElse: false)),
          canViewReports: Value(_bool(payload['can_view_reports'], orElse: true)),
          canSubmitExcuses: Value(_bool(payload['can_submit_excuses'], orElse: true)),
        ));
      case 'traits':
        await _put(_db.personalTraits, PersonalTraitsCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          instituteId: Value(_int(payload['institute_id'])),
          name: payload['name'] as String,
          slug: payload['slug'] as String,
          polarity: Value(payload['polarity'] as String? ?? 'neutral'),
          color: Value(payload['color'] as String?),
          sortOrder: Value(_int(payload['sort_order']) ?? 0),
          isActive: Value(_bool(payload['is_active'], orElse: true)),
        ));
      case 'student_trait':
        await _put(_db.studentTraitTable, StudentTraitTableCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          studentId: _int(payload['student_id'])!,
          traitId: _int(payload['trait_id'])!,
          note: Value(payload['note'] as String?),
        ));
      case 'curricula':
        await _put(_db.curricula, CurriculaCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          instituteId: Value(_int(payload['institute_id'])),
          name: payload['name'] as String,
          slug: payload['slug'] as String,
          type: Value(payload['type'] as String? ?? 'custom'),
          description: Value(payload['description'] as String?),
          sortOrder: Value(_int(payload['sort_order']) ?? 0),
          isActive: Value(_bool(payload['is_active'], orElse: true)),
        ));
      case 'curriculum_items':
        await _put(_db.curriculumItems, CurriculumItemsCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          curriculumId: _int(payload['curriculum_id'])!,
          name: payload['name'] as String,
          code: payload['code'] as String,
          sortOrder: Value(_int(payload['sort_order']) ?? 0),
          meta: Value(_json(payload['meta'])),
          isActive: Value(_bool(payload['is_active'], orElse: true)),
        ));
      case 'student_curriculum_progress':
        await _put(_db.studentCurriculumProgressTable, StudentCurriculumProgressTableCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          studentId: _int(payload['student_id'])!,
          curriculumItemId: _int(payload['curriculum_item_id'])!,
          courseCircleId: Value(_int(payload['course_circle_id'])),
          status: Value(payload['status'] as String? ?? 'not_started'),
          percent: Value(_int(payload['percent']) ?? 0),
          score: Value(_int(payload['score'])),
          points: Value(_double(payload['points']) ?? 0),
          completedOn: Value(_day(payload['completed_on'])),
          achievedOn: Value(_day(payload['achieved_on'])),
          notes: Value(payload['notes'] as String?),
        ));
      case 'custom_fields':
        await _put(_db.customFields, CustomFieldsCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          instituteId: _int(payload['institute_id'])!,
          entity: payload['entity'] as String,
          key: payload['key'] as String,
          label: payload['label'] as String,
          type: Value(payload['type'] as String? ?? 'text'),
          options: Value(_json(payload['options'])),
          group: Value(payload['group'] as String?),
          isRequired: Value(_bool(payload['is_required'], orElse: false)),
          isActive: Value(_bool(payload['is_active'], orElse: true)),
          sortOrder: Value(_int(payload['sort_order']) ?? 0),
        ));
      case 'custom_field_values':
        await _put(_db.customFieldValues, CustomFieldValuesCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          customFieldId: _int(payload['custom_field_id'])!,
          entityType: payload['entity_type'] as String,
          entityId: _int(payload['entity_id'])!,
          value: Value(_json(payload['value'])),
        ));
      case 'enrollments':
        await _put(_db.enrollments, EnrollmentsCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          courseCircleId: _int(payload['course_circle_id'])!,
          studentId: _int(payload['student_id'])!,
          status: Value(payload['status'] as String? ?? 'active'),
          enrolledOn: Value(_day(payload['enrolled_on'])),
          leftOn: Value(_day(payload['left_on'])),
        ));
      // ✅ م.12.3 — الدروسُ الجماعية.
      case 'lesson_categories':
        await _put(_db.lessonCategories, LessonCategoriesCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          instituteId: _int(payload['institute_id'])!,
          name: payload['name'] as String,
          color: Value(payload['color'] as String?),
          sortOrder: Value(_int(payload['sort_order']) ?? 0),
          isActive: Value(_bool(payload['is_active'], orElse: true)),
        ));
      case 'lessons':
        await _put(_db.lessons, LessonsCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          instituteId: _int(payload['institute_id'])!,
          lessonCategoryId: Value(_int(payload['lesson_category_id'])),
          title: payload['title'] as String,
          presenterName: Value(payload['presenter_name'] as String?),
          presenterTeacherId: Value(_int(payload['presenter_teacher_id'])),
          location: Value(payload['location'] as String?),
          audience: Value(payload['audience'] as String? ?? 'institute'),
          includeUnassigned: Value(
            _bool(payload['include_unassigned'], orElse: true),
          ),
          schedule: Value(payload['schedule'] as String? ?? 'once'),
          startsOn: _day(payload['starts_on'])!,
          endsOn: Value(_day(payload['ends_on'])),
          weekdays: Value(_json(payload['weekdays'])),
          startTime: Value(payload['start_time'] as String?),
          endTime: Value(payload['end_time'] as String?),
          points: Value(_json(payload['points'])),
          isActive: Value(_bool(payload['is_active'], orElse: true)),
        ));
      case 'lesson_circles':
        await _put(_db.lessonCircles, LessonCirclesCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          lessonId: _int(payload['lesson_id'])!,
          circleId: _int(payload['circle_id'])!,
        ));
      case 'lesson_sessions':
        await _put(_db.lessonSessions, LessonSessionsCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          lessonId: _int(payload['lesson_id'])!,
          sessionDate: _day(payload['session_date'])!,
          status: Value(payload['status'] as String? ?? 'draft'),
        ));
      case 'lesson_attendances':
        await _put(_db.lessonAttendances, LessonAttendancesCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          lessonSessionId: _int(payload['lesson_session_id'])!,
          studentId: _int(payload['student_id'])!,
          status: Value(payload['status'] as String? ?? 'present'),
          lateMinutes: Value(_int(payload['late_minutes'])),
          method: Value(payload['method'] as String?),
          recordedAt: _date(payload['recorded_at']) ?? DateTime.now(),
        ));
      case 'attendance_sessions':
        await _put(_db.attendanceSessions, AttendanceSessionsCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          courseCircleId: _int(payload['course_circle_id'])!,
          sessionDate: _day(payload['session_date'])!,
          status: Value(payload['status'] as String? ?? 'draft'),
          completedAt: Value(_date(payload['completed_at'])),
        ));
      case 'attendances':
        await _put(_db.attendances, AttendancesCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          attendanceSessionId: _int(payload['attendance_session_id'])!,
          studentId: _int(payload['student_id'])!,
          status: Value(payload['status'] as String? ?? 'present'),
          lateMinutes: Value(_int(payload['late_minutes'])),
          note: Value(payload['note'] as String?),
          notePolarity: Value(payload['note_polarity'] as String?),
          recordedAt: _date(payload['recorded_at'])!,
        ));
      case 'teacher_attendances':
        await _put(_db.teacherAttendances, TeacherAttendancesCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          attendanceSessionId: _int(payload['attendance_session_id'])!,
          teacherId: _int(payload['teacher_id'])!,
          status: Value(payload['status'] as String? ?? 'present'),
          lateMinutes: Value(_int(payload['late_minutes'])),
          note: Value(payload['note'] as String?),
          recordedAt: _date(payload['recorded_at'])!,
        ));
      case 'memorization_logs':
        await _put(_db.recitations, RecitationsCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          studentId: _int(payload['student_id'])!,
          courseCircleId: Value(_int(payload['course_circle_id'])),
          attendanceSessionId: Value(_int(payload['attendance_session_id'])),
          curriculumItemId: Value(_int(payload['curriculum_item_id'])),
          date: _day(payload['date'])!,
          type: Value(payload['type'] as String? ?? 'hifz'),
          grade: Value(payload['grade'] as String?),
          fromSurah: Value(_int(payload['from_surah'])),
          fromAyah: Value(_int(payload['from_ayah'])),
          toSurah: Value(_int(payload['to_surah'])),
          toAyah: Value(_int(payload['to_ayah'])),
          lines: Value(_double(payload['lines'])),
          newLines: Value(_double(payload['new_lines'])),
          points: Value(_double(payload['points']) ?? 0),
          juz: Value(_int(payload['juz'])),
          notes: Value(payload['notes'] as String?),
        ));
      case 'absence_excuses':
        await _put(_db.absenceExcusesTable, AbsenceExcusesTableCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          studentId: _int(payload['student_id'])!,
          fromDate: _day(payload['from_date'])!,
          toDate: _day(payload['to_date'])!,
          reason: payload['reason'] as String,
          attachmentPath: Value(payload['attachment_path'] as String?),
          status: Value(payload['status'] as String? ?? 'pending'),
          reviewNote: Value(payload['review_note'] as String?),
        ));
      case 'student_points':
        await _put(_db.studentPoints, StudentPointsCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          studentId: _int(payload['student_id'])!,
          courseCircleId: Value(_int(payload['course_circle_id'])),
          attendanceSessionId: Value(_int(payload['attendance_session_id'])),
          points: _double(payload['points']) ?? 0,
          reason: payload['reason'] as String,
          note: Value(payload['note'] as String?),
          awardedBy: Value(_int(payload['awarded_by'])),
          awardedOn: _day(payload['awarded_on'])!,
        ));
      // م.10.4 — الشاراتُ والمكتبة.
      case 'badges':
        await _put(_db.badges, BadgesCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          name: payload['name'] as String? ?? '',
          icon: Value(payload['icon'] as String? ?? 'medal'),
          tier: Value(payload['tier'] as String? ?? 'bronze'),
          category: payload['category'] as String? ?? 'general',
          kind: payload['kind'] as String? ?? 'manual',
          period: Value(payload['period'] as String?),
          teacherCanAward: Value(_bool(payload['teacher_can_award'], orElse: false)),
          isActive: Value(_bool(payload['is_active'], orElse: true)),
          sortOrder: Value(_int(payload['sort_order']) ?? 0),
        ));
      case 'student_badges':
        await _put(_db.studentBadges, StudentBadgesCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          badgeId: _int(payload['badge_id'])!,
          studentId: _int(payload['student_id'])!,
          awardedOn: _day(payload['awarded_on'])!,
          scopeLabel: Value(payload['scope_label'] as String?),
          rank: Value(_int(payload['rank'])),
          value: Value(_double(payload['value'])),
          note: Value(payload['note'] as String?),
          awardedBy: Value(_int(payload['awarded_by'])),
        ));
      case 'library_loans':
        await _put(_db.libraryLoans, LibraryLoansCompanion.insert(
          id: _id(payload),
          uuid: payload['uuid'] as String,
          studentId: _int(payload['student_id'])!,
          loanedOn: _day(payload['loaned_on'])!,
          returnedOn: Value(_day(payload['returned_on'])),
          level: Value(payload['level'] as String?),
          points: Value(_double(payload['points']) ?? 0),
        ));
      default:
        return;
    }
  }

  /// upsert **مستهدِفاً `uuid` صراحةً** لا المفتاح الأساسي: `id` المحلي يُولَّد هنا
  /// ولا يأتي من الخادم، فالهدف الافتراضي (`id`) يجعل كل تحديثٍ إدراجاً يصطدم
  /// بقيد `unique(uuid)` بدل أن يحدّث الصفّ القائم.
  /// عمودُ الصورة من الحمولة — **إلا** إن كانت لصاحبه عمليةُ صورةٍ في الطابور.
  ///
  /// صورةٌ التُقطت أوف-لاين يحمل عمودُها مسارَها المحلّي حتى تُرفع ([MediaRepository])، وسحبٌ يصل
  /// قبل ذلك بحمولة الخادم كان يمحوها من العرض وهي ما زالت في الطابور. فيبقى العمودُ كما هو
  /// (`Value.absent` لا يمسّه `DoUpdate`)، وتُحفظ قيمةُ الخادم في حمولة العملية: إليها يعود
  /// العرضُ إن تُخلّي عنها.
  Future<Value<String?>> _mediaColumn(MediaTarget target, Map<String, dynamic> payload) async {
    final incoming = payload[target.column] as String?;
    final uuid = payload['uuid'] as String?;

    if (uuid == null) {
      return Value(incoming);
    }

    final queued = await MediaOperations.pendingFor(_db, target, uuid);

    if (queued.isEmpty) {
      return Value(incoming);
    }

    await MediaOperations.rememberServerPath(_db, queued.first, incoming);

    return const Value.absent();
  }

  Future<void> _put<T extends Table, D>(
    TableInfo<T, D> table,
    Insertable<D> entity,
  ) {
    return _db.into(table).insert(
          entity,
          onConflict: DoUpdate(
            (_) => entity,
            target: [table.columnsByName['uuid']!],
          ),
        );
  }

  /// 🔄 1.5.0 — يحذف من [tableName] كلَّ صفٍّ ليس في [uuids] — مطابقةُ الجدول بصورته على الخادم
  /// ([SyncEngine.reconcile]). وحذفُ الجلسة يجرّ حضورَها كما في الحذف من السحب.
  Future<void> retainOnly(String tableName, Set<String> uuids) async {
    final table = _tableFor(tableName);

    if (table == null) {
      return;
    }

    // الفرقُ في Dart لا في `NOT IN`: صورةُ معهدٍ كبير تتجاوز حدَّ متغيّرات SQLite في الاستعلام الواحد.
    final column = table.columnsByName['uuid']! as GeneratedColumn<String>;
    final local = await (_db.selectOnly(table)..addColumns([column]))
        .map((row) => row.read(column)!)
        .get();

    for (final uuid in local.where((uuid) => !uuids.contains(uuid))) {
      await apply(tableName: tableName, operation: 'delete', rowUuid: uuid);
    }
  }

  Future<void> _deleteByUuid(String tableName, String rowUuid) async {
    final table = _tableFor(tableName);

    if (table == null) {
      return;
    }

    await (_db.delete(table)
          ..where((t) => (t as dynamic).uuid.equals(rowUuid) as Expression<bool>))
        .go();
  }

  /// جدولُ drift المقابل لاسم الجدول الخادمي — و`null` لجدولٍ لا يُخزَّن محلياً
  /// (تصل صفوفُه لأن السحب معهدٌ كامل، ولا شاشة تقرؤها).
  TableInfo<Table, dynamic>? _tableFor(String tableName) {
    return switch (tableName) {
      'institutes' => _db.institutes,
      'courses' => _db.courses,
      'circles' => _db.circles,
      'shifts' => _db.shifts,
      'course_circles' => _db.courseCircles,
      'teachers' => _db.teachers,
      'course_circle_teachers' => _db.courseCircleTeachers,
      'shift_days' => _db.shiftDays,
      'students' => _db.students,
      'guardians' => _db.guardians,
      'guardian_student' => _db.guardianStudentTable,
      'traits' => _db.personalTraits,
      'student_trait' => _db.studentTraitTable,
      'curricula' => _db.curricula,
      'curriculum_items' => _db.curriculumItems,
      'student_curriculum_progress' => _db.studentCurriculumProgressTable,
      'custom_fields' => _db.customFields,
      'custom_field_values' => _db.customFieldValues,
      'enrollments' => _db.enrollments,
      'lesson_categories' => _db.lessonCategories,
      'lessons' => _db.lessons,
      'lesson_circles' => _db.lessonCircles,
      'lesson_sessions' => _db.lessonSessions,
      'lesson_attendances' => _db.lessonAttendances,
      'attendance_sessions' => _db.attendanceSessions,
      'attendances' => _db.attendances,
      'teacher_attendances' => _db.teacherAttendances,
      'memorization_logs' => _db.recitations,
      'absence_excuses' => _db.absenceExcusesTable,
      'student_points' => _db.studentPoints,
      'badges' => _db.badges,
      'student_badges' => _db.studentBadges,
      'library_loans' => _db.libraryLoans,
      _ => null,
    };
  }

  /// المفتاح الأساسي كما هو على الخادم — لا كما يولّده عدّاد drift.
  static Value<int> _id(Map<String, dynamic> payload) {
    final id = _int(payload['id']);

    return id == null ? const Value.absent() : Value(id);
  }

  /// عمودٌ عليه cast `'boolean'` يصل `true`/`false`؛ وبلا cast يصل `1`/`0`.
  static bool _bool(Object? value, {required bool orElse}) {
    if (value == null) return orElse;
    if (value is bool) return value;
    if (value is num) return value != 0;

    return value.toString() == '1' || value.toString() == 'true';
  }

  static int? _int(Object? value) {
    if (value == null) return null;
    if (value is int) return value;
    if (value is num) return value.toInt();

    return int.tryParse(value.toString());
  }

  static double? _double(Object? value) {
    if (value == null) return null;
    if (value is num) return value.toDouble();

    return double.tryParse(value.toString());
  }

  static DateTime? _date(Object? value) {
    if (value == null) return null;

    return DateTime.tryParse(value.toString());
  }

  /// عمودُ تاريخٍ بلا وقت: يومٌ محلّيٌّ عند منتصف ليله، لا لحظة.
  ///
  /// الخادمُ يرسل `"2026-10-29"`، أو ـ في سجلّ التغييرات القديم ـ منتصفَ ليل يومه بتوقيته مكتوباً UTC
  /// (`"2026-10-28T21:00:00Z"` لدمشق). والأخيرُ كان يُقرأ لحظةً فيُطابق `DateTime(y, m, d)` على جهازٍ بتوقيت
  /// الخادم وحده، فيُخطئ كشفُ الحلقة يومَ النقل على غيره. فيُقرَّب إلى أقرب منتصف ليلٍ UTC ويُعاد يوماً محلياً:
  /// منتصفُ ليل أيِّ توقيتٍ بين ‎−12 و‎+12 يقع في نصف يومٍ من منتصف ليل يومه UTC.
  static DateTime? _day(Object? value) {
    if (value == null) return null;

    final text = value.toString();
    final parsed = DateTime.tryParse(text);
    if (parsed == null) return null;
    if (text.length <= 10) return DateTime(parsed.year, parsed.month, parsed.day);

    final noon = parsed.toUtc().add(const Duration(hours: 12));

    return DateTime(noon.year, noon.month, noon.day);
  }

  /// عمودٌ عليه cast `'array'` يصل كائناً؛ فيُعاد ترميزه JSON لا `toString()` —
  /// الأخيرة تنتج صيغةَ Dart (`{a: b}`) التي لا يقرؤها `jsonDecode` لاحقاً.
  static String? _json(Object? value) {
    if (value == null) return null;
    if (value is String) return value;

    return jsonEncode(value);
  }
}
