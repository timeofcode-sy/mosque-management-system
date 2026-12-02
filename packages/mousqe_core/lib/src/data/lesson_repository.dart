import 'dart:convert';

import 'package:drift/drift.dart';
import 'package:uuid/uuid.dart';

import '../db/database.dart';
import '../models/enums.dart';
import '../support/arabic_search.dart';
import '../support/student_qr.dart';
import '../sync/sync_engine.dart';
import 'lesson_views.dart';

/// ✅ م.12.3 — الدروسُ الجماعية على الجهاز: تُقرأ من المخزن المحلي وتُكتب في الطابور، فيعمل التسجيلُ بلا شبكة
/// كتفقّد الحلقة ([CircleRepository]).
///
/// - **القراءة:** الدروسُ ومواعيدُها وحضورُها كما سحبها الجهاز، تعلوها المسودّاتُ المحلية
///   ([LocalLessonSessions] و[LocalLessonAttendances]) حتى يحسمها الخادم.
/// - **الكتابة:** `lesson.session.open` ثم `lesson.attendance.take` و`lesson.session.complete` — بالمفتاح
///   الطبيعي (`lesson_uuid` + `session_date`) مع كل عملية، فجهازٌ سبقه غيرُه إلى فتح الموعد لا يضيع تسجيلُه.
/// - **الجمهور:** بشروط `LessonAudienceQuery` في الخادم نفسها ([_audienceOn]).
class LessonRepository {
  LessonRepository({required AppDatabase db, required SyncEngine syncEngine})
    : _db = db,
      _syncEngine = syncEngine;

  final AppDatabase _db;
  final SyncEngine _syncEngine;

  static const _uuid = Uuid();

  // ---------------------------------------------------------------- القراءة

  Stream<List<LessonView>> watchLessons() => _watch(loadLessons);

  Future<List<LessonView>> loadLessons() async {
    final lessons = await (_db.select(
      _db.lessons,
    )..orderBy([(t) => OrderingTerm.desc(t.startsOn)])).get();
    final categories = {
      for (final row in await _db.select(_db.lessonCategories).get())
        row.id: row,
    };
    final circles = {
      for (final row in await _db.select(_db.circles).get()) row.id: row,
    };
    final links = await _db.select(_db.lessonCircles).get();

    return [
      for (final lesson in lessons)
        _view(lesson, categories[lesson.lessonCategoryId], [
          for (final link in links)
            if (link.lessonId == lesson.id && circles[link.circleId] != null)
              circles[link.circleId]!,
        ]),
    ];
  }

  /// تصنيفاتُ الدروس كما سحبها الجهاز — لاستمارة الدرس ولسان التصنيفات.
  Stream<List<LessonCategoryRow>> watchCategories() => _watch(
        () => (_db.select(_db.lessonCategories)..orderBy([(t) => OrderingTerm.asc(t.sortOrder), (t) => OrderingTerm.asc(t.name)])).get(),
      );

  /// حلقاتُ المعهد الفعّالة — لاختيار جمهور الدرس.
  Future<List<CircleRow>> loadActiveCircles() => (_db.select(_db.circles)
        ..where((t) => t.isActive.equals(true))
        ..orderBy([(t) => OrderingTerm.asc(t.sortOrder), (t) => OrderingTerm.asc(t.name)]))
      .get();

  /// دروسُ يومٍ بعينه (الفعّالة التي لها فيه موعد) بأرقامها — مرتّبةً بوقت البداية.
  Stream<List<LessonDayView>> watchDay(DateTime date) =>
      _watch(() => loadDay(date));

  Future<List<LessonDayView>> loadDay(DateTime date) async {
    final day = _dayOf(date);
    final lessons =
        (await loadLessons())
            .where((lesson) => lesson.isActive && lesson.occursOn(day))
            .toList()
          ..sort(
            (a, b) => (a.startTime ?? '99').compareTo(b.startTime ?? '99'),
          );

    return [
      for (final lesson in lessons)
        await () async {
          final session = await loadSession(lesson, day);

          return LessonDayView(
            lesson: lesson,
            date: day,
            status: session.status,
            audience: session.entries.where((entry) => !entry.guest).length,
            recorded: session.entries
                .where((entry) => entry.status != null)
                .length,
            present:
                session.count(AttendanceStatus.present) +
                session.count(AttendanceStatus.late),
          );
        }(),
    ];
  }

  Stream<LessonSessionView> watchSession(LessonView lesson, DateTime date) =>
      _watch(() => loadSession(lesson, date));

  /// كشفُ الموعد: الجمهورُ ومن حضر ضيفاً، بحالاتهم — المسودّةُ المحلية فوق ما حسمه الخادم.
  Future<LessonSessionView> loadSession(
    LessonView lesson,
    DateTime date,
  ) async {
    final day = _dayOf(date);
    final audience = await _audienceOn(lesson, day);

    final server =
        await (_db.select(_db.lessonSessions)..where(
              (t) => t.lessonId.equals(lesson.id) & t.sessionDate.equals(day),
            ))
            .getSingleOrNull();
    final local =
        await (_db.select(_db.localLessonSessions)..where(
              (t) => t.lessonId.equals(lesson.id) & t.sessionDate.equals(day),
            ))
            .getSingleOrNull();

    final synced = server == null
        ? <int, LessonAttendanceRow>{}
        : {
            for (final row in await (_db.select(
              _db.lessonAttendances,
            )..where((t) => t.lessonSessionId.equals(server.id))).get())
              row.studentId: row,
          };
    final drafts = {
      for (final row
          in await (_db.select(_db.localLessonAttendances)..where(
                (t) => t.lessonId.equals(lesson.id) & t.sessionDate.equals(day),
              ))
              .get())
        row.studentId: row,
    };

    final guestIds = {
      ...synced.keys,
      ...drafts.keys,
    }.difference(audience.keys.toSet());
    final guests = guestIds.isEmpty
        ? <StudentRow>[]
        : await (_db.select(
            _db.students,
          )..where((t) => t.id.isIn(guestIds))).get();

    LessonRosterEntry entry(
      StudentRow student,
      String? circleName, {
      required bool guest,
    }) {
      final draft = drafts[student.id];
      final row = synced[student.id];

      return LessonRosterEntry(
        studentId: student.id,
        studentUuid: student.uuid,
        fullName: _fullName(student),
        registrationNo: student.registrationNo,
        circleName: circleName,
        guest: guest,
        status: draft != null
            ? _status(draft.status)
            : (row != null ? _status(row.status) : null),
        lateMinutes: draft?.lateMinutes ?? row?.lateMinutes,
        pending: draft != null,
      );
    }

    final entries =
        [
          for (final member in audience.values)
            entry(member.$1, member.$2, guest: false),
          for (final student in guests) entry(student, null, guest: true),
        ]..sort((a, b) {
          final byGuest = (a.guest ? 1 : 0).compareTo(b.guest ? 1 : 0);
          if (byGuest != 0) return byGuest;
          final byCircle = (a.circleName ?? '').compareTo(b.circleName ?? '');
          return byCircle != 0 ? byCircle : a.fullName.compareTo(b.fullName);
        });

    String? status = server?.status;
    if (local != null &&
        local.completed &&
        (status == null || status == 'draft')) {
      status = 'completed';
    }
    status ??= local != null ? 'draft' : null;

    return LessonSessionView(
      lesson: lesson,
      date: day,
      sessionUuid: server?.uuid ?? local?.uuid,
      status: status,
      entries: entries,
    );
  }

  /// طلابُ المعهد النشطون المطابقون لاسمٍ أو رقم معرّف — الأقربُ أوّلاً.
  Future<List<LessonStudentHit>> search(String query, {int limit = 15}) async {
    final text = query.trim();

    if (text.length < 2) {
      return const [];
    }

    final students =
        await (_db.select(_db.students)
              ..where((t) => t.status.equals('active'))
              ..orderBy([(t) => OrderingTerm.asc(t.firstName)]))
            .get();

    final matches = RegExp(r'^\d+$').hasMatch(text)
        ? students
              .where(
                (student) => (student.registrationNo ?? '').startsWith(text),
              )
              .toList()
        : ArabicSearch.rank(
            students,
            text,
            (student) => [_fullName(student), student.registrationNo],
          ).items;

    final circles = await _currentCircleNames();

    return [
      for (final student in matches.take(limit))
        LessonStudentHit(
          studentId: student.id,
          studentUuid: student.uuid,
          fullName: _fullName(student),
          registrationNo: student.registrationNo,
          circleName: circles[student.id],
        ),
    ];
  }

  /// صاحبُ رمز البطاقة (أو رقم المعرّف التامّ) في هذا المعهد — و`null` لبطاقةٍ ليست منه أو لم تُزامَن بعد.
  Future<StudentRow?> studentByCode(String raw) async {
    final uuid = parseStudentQr(raw);

    if (uuid != null) {
      return (_db.select(
        _db.students,
      )..where((t) => t.uuid.equals(uuid))).getSingleOrNull();
    }

    final code = raw.trim();

    if (code.isEmpty) {
      return null;
    }

    return (_db.select(_db.students)
          ..where((t) => t.registrationNo.equals(code))
          ..limit(1))
        .getSingleOrNull();
  }

  // ---------------------------------------------------------------- الكتابة

  /// يسجّل طالباً بالمسح أو البحث: حاضراً، أو متأخّراً بعد وقت الدرس وفترة السماح. ومن سُجّل حاضراً من قبل
  /// لا يُعاد تسجيلُه (`repeated`) — المسحُ المتكرّر للبطاقة نفسها لا يغيّر شيئاً.
  Future<LessonRecordResult?> record({
    required LessonSessionView session,
    required int studentId,
    required String method,
    required int graceMinutes,
    DateTime? now,
  }) async {
    if (session.locked) {
      return null;
    }

    final student = await (_db.select(
      _db.students,
    )..where((t) => t.id.equals(studentId))).getSingleOrNull();

    if (student == null) {
      return null;
    }

    final existing = session.entryFor(studentId);
    final guest = existing == null || existing.guest;

    if (existing?.status == AttendanceStatus.present ||
        existing?.status == AttendanceStatus.late) {
      return LessonRecordResult(
        fullName: _fullName(student),
        status: existing!.status!,
        lateMinutes: existing.lateMinutes,
        repeated: true,
        guest: guest,
      );
    }

    final at = now ?? DateTime.now();
    final late = lessonLateMinutes(
      startTime: session.lesson.startTime,
      sessionDate: session.date,
      recordedAt: at,
      graceMinutes: graceMinutes,
    );
    final status = late != null && late > 0
        ? AttendanceStatus.late
        : AttendanceStatus.present;

    await _write(
      session,
      [(student, status, status == AttendanceStatus.late ? late : null)],
      method: method,
      at: at,
    );

    return LessonRecordResult(
      fullName: _fullName(student),
      status: status,
      lateMinutes: status == AttendanceStatus.late ? late : null,
      guest: guest,
    );
  }

  /// يبدّل حالَ طالبٍ من القائمة.
  Future<void> setStatus({
    required LessonSessionView session,
    required int studentId,
    required AttendanceStatus status,
  }) async {
    if (session.locked) {
      return;
    }

    final student = await (_db.select(
      _db.students,
    )..where((t) => t.id.equals(studentId))).getSingleOrNull();

    if (student == null) {
      return;
    }

    await _write(
      session,
      [(student, status, null)],
      method: 'list',
      at: DateTime.now(),
    );
  }

  /// «إنهاء الدرس»: يصفّ الإنهاءَ (الخادمُ يكتب الغيابَ لمن لم يُسجَّل)، ويكتب المسودّةَ نفسَها محلياً فيرى الشاشةَ
  /// منتهيةً بلا شبكة — غائباً، أو معذوراً إن غطّى ذلك اليومَ عذرٌ مقبول.
  Future<void> complete(LessonSessionView session) async {
    if (session.locked) {
      return;
    }

    final sessionUuid = await _ensureOpen(session);
    final missing = session.entries
        .where((entry) => entry.status == null && !entry.guest)
        .toList();
    final excused = await _excusedOn(session.date);
    final at = DateTime.now();

    await _db.batch((batch) {
      for (final entry in missing) {
        batch.insert(
          _db.localLessonAttendances,
          LocalLessonAttendanceRow(
            lessonId: session.lesson.id,
            sessionDate: session.date,
            studentId: entry.studentId,
            status: excused.contains(entry.studentId)
                ? AttendanceStatus.excused.name
                : AttendanceStatus.absent.name,
            method: 'completion',
            recordedAt: at,
          ),
          mode: InsertMode.insertOrReplace,
        );
      }

      batch.insert(
        _db.localLessonSessions,
        LocalLessonSessionRow(
          lessonId: session.lesson.id,
          sessionDate: session.date,
          uuid: sessionUuid,
          completed: true,
        ),
        mode: InsertMode.insertOrReplace,
      );
    });

    await _syncEngine.enqueue('lesson.session.complete', {
      'session_uuid': sessionUuid,
      'lesson_uuid': session.lesson.uuid,
      'session_date': _isoDate(session.date),
    });
  }

  /// بعد كل مزامنة ناجحة: طابورٌ فارغ يعني أن الخادم حسم كلَّ ما كُتب، وعاد بالسحب — كـ [CircleRepository.clearSettledDrafts].
  Future<void> clearSettledDrafts() async {
    final pending = await _db.select(_db.pendingOperations).get();

    if (pending.isNotEmpty) {
      return;
    }

    await _db.transaction(() async {
      await _db.delete(_db.localLessonAttendances).go();
      await _db.delete(_db.localLessonSessions).go();
    });
  }

  // ---------------------------------------------------------------- التقرير

  /// ✅ م.12.6 — تقريرُ حضور الدروس في مدّة: لدرسٍ أو تصنيفٍ أو للكلّ — من المخزن، بلا شبكة. ما سُجّل على الخادم
  /// وحده (المسودّاتُ لم تُحسم بعد).
  Future<LessonReport> report({required DateTime from, required DateTime to, int? lessonId, int? categoryId}) async {
    final lessons = {
      for (final row in await _db.select(_db.lessons).get())
        if ((lessonId == null || row.id == lessonId) && (categoryId == null || row.lessonCategoryId == categoryId)) row.id: row,
    };

    final sessions = (await (_db.select(_db.lessonSessions)
              ..where((t) =>
                  t.sessionDate.isBiggerOrEqualValue(_dayOf(from)) & t.sessionDate.isSmallerOrEqualValue(_dayOf(to)))
              ..orderBy([(t) => OrderingTerm.asc(t.sessionDate)]))
            .get())
        .where((session) => lessons.containsKey(session.lessonId))
        .toList();

    if (sessions.isEmpty) {
      return const LessonReport(sessions: [], students: []);
    }

    final rows = await (_db.select(_db.lessonAttendances)
          ..where((t) => t.lessonSessionId.isIn([for (final session in sessions) session.id])))
        .get();
    final students = {
      for (final row in await (_db.select(_db.students)..where((t) => t.id.isIn({for (final row in rows) row.studentId}))).get())
        row.id: row,
    };
    final circles = await _currentCircleNames();

    Map<AttendanceStatus, int> countsOf(Iterable<LessonAttendanceRow> rows) {
      final counts = <AttendanceStatus, int>{};
      for (final row in rows) {
        final status = _status(row.status);
        if (status != null) counts[status] = (counts[status] ?? 0) + 1;
      }
      return counts;
    }

    final byStudent = <int, List<LessonAttendanceRow>>{};
    for (final row in rows) {
      byStudent.putIfAbsent(row.studentId, () => []).add(row);
    }

    return LessonReport(
      sessions: [
        for (final session in sessions)
          LessonReportSession(
            date: session.sessionDate,
            lesson: lessons[session.lessonId]!.title,
            counts: countsOf(rows.where((row) => row.lessonSessionId == session.id)),
          ),
      ],
      students: [
        for (final entry in byStudent.entries)
          if (students[entry.key] != null)
            LessonReportStudent(
              name: _fullName(students[entry.key]!),
              circle: circles[entry.key] ?? 'بلا حلقة',
              counts: countsOf(entry.value),
            ),
      ]..sort((a, b) {
          final byCircle = a.circle.compareTo(b.circle);
          return byCircle != 0 ? byCircle : a.name.compareTo(b.name);
        }),
    );
  }

  // ---------------------------------------------------------------- النقاط

  /// نقاطُ حضور الدروس لكل طالب في مدّة — نظيرُ `StudentPointsQuery::lessonPoints` في الخادم.
  Future<Map<int, double>> points(
    List<int> studentIds,
    DateTime from,
    DateTime to,
    Map<String, double> settings,
  ) => pointsIn(_db, studentIds, from, to, settings);

  /// [points] بلا مستودع — يستعمله `StatsRepository` في تقرير النقاط.
  static Future<Map<int, double>> pointsIn(
    AppDatabase db,
    List<int> studentIds,
    DateTime from,
    DateTime to,
    Map<String, double> settings,
  ) async {
    if (studentIds.isEmpty) {
      return const {};
    }

    final sessions = {
      for (final row
          in await (db.select(db.lessonSessions)..where(
                (t) =>
                    t.sessionDate.isBiggerOrEqualValue(_dayOf(from)) &
                    t.sessionDate.isSmallerOrEqualValue(_dayOf(to)),
              ))
              .get())
        row.id: row,
    };

    if (sessions.isEmpty) {
      return const {};
    }

    final lessons = {
      for (final row in await db.select(db.lessons).get()) row.id: row,
    };
    final totals = <int, double>{};

    for (final row
        in await (db.select(db.lessonAttendances)..where(
              (t) =>
                  t.studentId.isIn(studentIds) &
                  t.lessonSessionId.isIn(sessions.keys),
            ))
            .get()) {
      final own = _points(
        lessons[sessions[row.lessonSessionId]!.lessonId]?.points,
      );
      final value = own?[row.status] ?? settings[row.status] ?? 0;
      totals[row.studentId] = (totals[row.studentId] ?? 0) + value;
    }

    return totals;
  }

  // ---------------------------------------------------------------- الداخلية

  Future<void> _write(
    LessonSessionView session,
    List<(StudentRow, AttendanceStatus, int?)> rows, {
    required String method,
    required DateTime at,
  }) async {
    final sessionUuid = await _ensureOpen(session);

    await _db.batch((batch) {
      for (final (student, status, late) in rows) {
        batch.insert(
          _db.localLessonAttendances,
          LocalLessonAttendanceRow(
            lessonId: session.lesson.id,
            sessionDate: session.date,
            studentId: student.id,
            status: status.name,
            lateMinutes: late,
            method: method,
            recordedAt: at,
          ),
          mode: InsertMode.insertOrReplace,
        );
      }
    });

    await _syncEngine.enqueue('lesson.attendance.take', {
      'session_uuid': sessionUuid,
      'lesson_uuid': session.lesson.uuid,
      'session_date': _isoDate(session.date),
      'attendances': [
        for (final (student, status, late) in rows)
          {
            'student_uuid': student.uuid,
            'status': status.name,
            'late_minutes': ?late,
            'method': method,
            'recorded_at': at.toUtc().toIso8601String(),
          },
      ],
    });
  }

  /// معرّفُ الموعد — ويُفتح أوّلَ مرّة (مسودّةً محليةً وعمليةَ فتحٍ في الطابور).
  Future<String> _ensureOpen(LessonSessionView session) async {
    if (session.sessionUuid != null) {
      return session.sessionUuid!;
    }

    final local =
        await (_db.select(_db.localLessonSessions)..where(
              (t) =>
                  t.lessonId.equals(session.lesson.id) &
                  t.sessionDate.equals(session.date),
            ))
            .getSingleOrNull();

    if (local != null) {
      return local.uuid;
    }

    final uuid = _uuid.v4();

    await _db
        .into(_db.localLessonSessions)
        .insert(
          LocalLessonSessionRow(
            lessonId: session.lesson.id,
            sessionDate: session.date,
            uuid: uuid,
            completed: false,
          ),
        );

    await _syncEngine.enqueue('lesson.session.open', {
      'uuid': uuid,
      'lesson_uuid': session.lesson.uuid,
      'session_date': _isoDate(session.date),
    });

    return uuid;
  }

  /// جمهورُ الدرس يومَها: الطالبُ وحلقتُه — نظيرُ `LessonAudienceQuery::on`.
  Future<Map<int, (StudentRow, String?)>> _audienceOn(
    LessonView lesson,
    DateTime day,
  ) async {
    final query =
        _db.select(_db.enrollments).join([
          innerJoin(
            _db.students,
            _db.students.id.equalsExp(_db.enrollments.studentId),
          ),
          innerJoin(
            _db.courseCircles,
            _db.courseCircles.id.equalsExp(_db.enrollments.courseCircleId),
          ),
          leftOuterJoin(
            _db.circles,
            _db.circles.id.equalsExp(_db.courseCircles.circleId),
          ),
        ])..where(
          (_db.enrollments.enrolledOn.isNull() |
                  _db.enrollments.enrolledOn.isSmallerOrEqualValue(day)) &
              (_db.enrollments.leftOn.isNull() |
                  _db.enrollments.leftOn.isBiggerOrEqualValue(day)) &
              (_db.enrollments.status.equals('active') |
                  _db.enrollments.leftOn.isNotNull()),
        );

    if (!lesson.forWholeInstitute) {
      query.where(_db.courseCircles.circleId.isIn(lesson.circleIds));
    }

    final audience = <int, (StudentRow, String?)>{};

    for (final row in await query.get()) {
      final student = row.readTable(_db.students);
      audience.putIfAbsent(
        student.id,
        () => (student, row.readTableOrNull(_db.circles)?.name),
      );
    }

    // 1.5.1 — ومن لا حلقةَ له يومَها من طلاب المعهد النشطين، إن ضمّهم الدرس: نظيرُ `LessonAudienceQuery::unassigned`.
    if (lesson.forWholeInstitute && lesson.includeUnassigned) {
      final unassigned =
          await (_db.select(_db.students)..where(
                (t) =>
                    t.status.equals('active') &
                    t.id.isNotIn(audience.keys) &
                    (t.registrationDate.isNull() |
                        t.registrationDate.isSmallerOrEqualValue(day)),
              ))
              .get();

      for (final student in unassigned) {
        audience[student.id] = (student, null);
      }
    }

    return audience;
  }

  Future<Map<int, String>> _currentCircleNames() async {
    final query = _db.select(_db.enrollments).join([
      innerJoin(
        _db.courseCircles,
        _db.courseCircles.id.equalsExp(_db.enrollments.courseCircleId),
      ),
      innerJoin(
        _db.circles,
        _db.circles.id.equalsExp(_db.courseCircles.circleId),
      ),
    ])..where(_db.enrollments.status.equals('active'));

    return {
      for (final row in await query.get())
        row.readTable(_db.enrollments).studentId: row
            .readTable(_db.circles)
            .name,
    };
  }

  Future<Set<int>> _excusedOn(DateTime day) async {
    final rows =
        await (_db.select(_db.absenceExcusesTable)..where(
              (t) =>
                  t.status.equals('approved') &
                  t.fromDate.isSmallerOrEqualValue(day) &
                  t.toDate.isBiggerOrEqualValue(day),
            ))
            .get();

    return {for (final row in rows) row.studentId};
  }

  LessonView _view(
    LessonRow lesson,
    LessonCategoryRow? category,
    List<CircleRow> circles,
  ) {
    final weekdays = lesson.weekdays == null
        ? const <int>[]
        : [
            for (final day in jsonDecode(lesson.weekdays!) as List<dynamic>)
              (day as num).toInt(),
          ];

    return LessonView(
      id: lesson.id,
      uuid: lesson.uuid,
      title: lesson.title,
      forWholeInstitute: lesson.audience != 'circles',
      includeUnassigned: lesson.includeUnassigned,
      weekly: lesson.schedule == 'weekly',
      startsOn: lesson.startsOn,
      endsOn: lesson.endsOn,
      weekdays: weekdays,
      startTime: lesson.startTime,
      endTime: lesson.endTime,
      isActive: lesson.isActive,
      categoryId: category?.id,
      categoryUuid: category?.uuid,
      categoryName: category?.name,
      categoryColor: category?.color,
      presenterName: lesson.presenterName,
      location: lesson.location,
      circleIds: [for (final circle in circles) circle.id],
      circleUuids: [for (final circle in circles) circle.uuid],
      circleNames: [for (final circle in circles) circle.name],
      points: _points(lesson.points),
    );
  }

  static Map<String, double>? _points(String? raw) {
    if (raw == null) {
      return null;
    }

    final decoded = jsonDecode(raw);

    if (decoded is! Map) {
      return null;
    }

    return {
      for (final entry in decoded.entries)
        if (entry.value is num)
          entry.key as String: (entry.value as num).toDouble(),
    };
  }

  Stream<T> _watch<T>(Future<T> Function() read) async* {
    yield await read();

    await for (final _ in _db.tableUpdates()) {
      yield await read();
    }
  }

  static DateTime _dayOf(DateTime value) =>
      DateTime(value.year, value.month, value.day);

  static String _fullName(StudentRow student) =>
      '${student.firstName} ${student.fatherName} ${student.familyName}'.trim();

  static AttendanceStatus? _status(String value) {
    for (final status in AttendanceStatus.values) {
      if (status.name == value) {
        return status;
      }
    }

    return null;
  }

  static String _isoDate(DateTime value) =>
      '${value.year.toString().padLeft(4, '0')}-${value.month.toString().padLeft(2, '0')}-${value.day.toString().padLeft(2, '0')}';
}
