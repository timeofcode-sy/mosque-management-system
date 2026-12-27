import 'dart:convert';

import 'package:drift/drift.dart';

import '../api/api_client.dart';
import '../db/database.dart';
import '../db/watch_store.dart';
import '../models/prayer_zone.dart';
import 'admin_views.dart';

/// بنيةُ المعهد: الدوراتُ والدواماتُ والحلقاتُ والمناهج — ✅ م.6.5.
///
/// **يقرأ من drift ويكتب بـREST** — وهو التركيبُ الذي لا يوجد في
/// [StudentRepository] ولا في [CircleRepository]، وله سببٌ مُعلَن:
///
/// | | لماذا |
/// |---|---|
/// | **القراءة من drift** | الجداولُ الستةُ كلُّها تُزامَن، فما يُكتب هنا يعود في `sync/pull` بلا نقطةِ قراءةٍ ثانية. ولذلك لا `GET` في `CatalogController` ولا في `CurriculumAdminController` أصلاً |
/// | **الكتابة بـREST** | بنيةٌ يُبنى عليها لا حدثٌ يُسجَّل: الجلسةُ والتسجيلُ والتفقّد تُعلَّق كلُّها على `course_circles`، ولو صُفَّت أوف-لاين لَصفَّ الجهازُ فوقها عشراتِ العمليات ثم رُفض أصلُها فسقط ما فوقه ([CHECKPOINT-PHASE-6.2.MD §4](../../../../../docs/checkpoints/CHECKPOINT-PHASE-6.2.MD)) |
///
/// **وأثرُ الكتابة لا يظهر فوراً.** الصفُّ يُكتب على الخادم ويعود في الدورة
/// التالية، فالشاشةُ تطلب مزامنةً بعد كل كتابة بدل أن تكتب في drift بيدها —
/// «الديسكتوب لا يصير مصدرَ الحقيقة»
/// ([APPS-FEATURES.md §4.3](../../../../../docs/APPS-FEATURES.md)).
class CatalogRepository {
  CatalogRepository({
    required AppDatabase db,
    required ApiClient apiClient,
    PrayerZone Function()? prayerZone,
  })  : _db = db,
        _api = apiClient,
        _prayerZone = prayerZone;

  final AppDatabase _db;

  /// منطقةُ المواقيت — يُعرض بها وقتُ اليوم للدوام المربوط بالصلاة.
  final PrayerZone Function()? _prayerZone;

  final ApiClient _api;

  // ---------------------------------------------------------------- قراءة

  Future<List<CourseView>> loadCourses() async {
    final courses = await (_db.select(_db.courses)
          ..orderBy([
            (t) => OrderingTerm(expression: t.startsOn, mode: OrderingMode.desc),
          ]))
        .get();

    final shifts = await _db.select(_db.shifts).get();
    final courseCircles = await _db.select(_db.courseCircles).get();

    return [
      for (final course in courses)
        CourseView(
          uuid: course.uuid,
          name: course.name,
          startsOn: course.startsOn,
          endsOn: course.endsOn,
          status: course.status,
          isCurrent: course.isCurrent,
          shiftsCount:
              shifts.where((shift) => shift.courseId == course.id).length,
          circlesCount: courseCircles
              .where((circle) => circle.courseId == course.id)
              .length,
        ),
    ];
  }

  Stream<List<CourseView>> watchCourses() => _watch(loadCourses);

  /// دواماتُ دورةٍ بعينها، أو دواماتُ الدورة الجارية حين يُترك [courseUuid].
  Future<List<ShiftView>> loadShifts([String? courseUuid]) async {
    final course = await _course(courseUuid);

    if (course == null) {
      return const [];
    }

    final shifts = await (_db.select(_db.shifts)
          ..where((t) => t.courseId.equals(course.id))
          ..orderBy([(t) => OrderingTerm(expression: t.sortOrder)]))
        .get();

    final days = await _db.select(_db.shiftDays).get();
    final courseCircles = await _db.select(_db.courseCircles).get();

    return [
      for (final shift in shifts)
        ShiftView(
          uuid: shift.uuid,
          courseUuid: course.uuid,
          name: shift.name,
          startsAt: shift.startsAt,
          endsAt: shift.endsAt,
          startsAnchor: shift.startsAnchor,
          startsOffset: shift.startsOffset,
          endsAnchor: shift.endsAnchor,
          endsOffset: shift.endsOffset,
          prayerZone: _prayerZone?.call() ?? PrayerZone.damascus,
          weekdays: [
            for (final day in days)
              if (day.shiftId == shift.id) day.weekday,
          ]..sort(),
          isActive: shift.isActive,
          circlesCount: courseCircles
              .where((circle) => circle.shiftId == shift.id)
              .length,
        ),
    ];
  }

  Stream<List<ShiftView>> watchShifts([String? courseUuid]) =>
      _watch(() => loadShifts(courseUuid));

  /// هويّاتُ الحلقات في المعهد، ومعها الدواماتُ التي شُغّلت فيها في الدورة
  /// الجارية — فالحلقةُ ثابتةٌ عبر الدورات وتشغيلُها صفٌّ آخر.
  Future<List<CircleDefinitionView>> loadCircleDefinitions() async {
    final circles = await (_db.select(_db.circles)
          ..orderBy([(t) => OrderingTerm(expression: t.sortOrder)]))
        .get();

    final course = await _course(null);

    final running = course == null
        ? const <int, List<_RunningRow>>{}
        : await _runningRows(course.id);

    return [
      for (final circle in circles)
        CircleDefinitionView(
          uuid: circle.uuid,
          name: circle.name,
          isActive: circle.isActive,
          level: circle.level,
          color: circle.color,
          runningIn: [
            for (final row in running[circle.id] ?? const <_RunningRow>[])
              row.shiftName,
          ],
          runShiftUuid: running[circle.id]?.first.shiftUuid,
          runRoom: running[circle.id]?.first.room,
          runCapacity: running[circle.id]?.first.capacity,
        ),
    ];
  }

  Stream<List<CircleDefinitionView>> watchCircleDefinitions() =>
      _watch(loadCircleDefinitions);

  /// المناهجُ ببنودها — العامّةُ ومناهجُ المعهد معاً.
  Future<List<CurriculumView>> loadCurricula() async {
    final curricula = await (_db.select(_db.curricula)
          ..orderBy([(t) => OrderingTerm(expression: t.sortOrder)]))
        .get();

    final items = await (_db.select(_db.curriculumItems)
          ..orderBy([(t) => OrderingTerm(expression: t.sortOrder)]))
        .get();

    return [
      for (final curriculum in curricula)
        CurriculumView(
          uuid: curriculum.uuid,
          name: curriculum.name,
          type: curriculum.type,
          isGlobal: curriculum.instituteId == null,
          isActive: curriculum.isActive,
          description: curriculum.description,
          items: [
            for (final item in items)
              if (item.curriculumId == curriculum.id)
                CurriculumItemView(
                  uuid: item.uuid,
                  name: item.name,
                  code: item.code,
                  sortOrder: item.sortOrder,
                  count: _countOf(item.meta, curriculum.type),
                ),
          ],
        ),
    ];
  }

  Stream<List<CurriculumView>> watchCurricula() => _watch(loadCurricula);

  // ---------------------------------------------------------------- كتابة

  Future<void> saveCourse({
    String? uuid,
    required String name,
    required DateTime startsOn,
    DateTime? endsOn,
    required String status,
    String? notes,
  }) async {
    final body = <String, dynamic>{
      'name': name,
      'starts_on': _isoDate(startsOn),
      'ends_on': endsOn == null ? null : _isoDate(endsOn),
      'status': status,
      'notes': ?notes,
    };

    if (uuid == null) {
      await _api.createCourse(body);
    } else {
      await _api.updateCourse(uuid, body);
    }
  }

  Future<void> activateCourse(String uuid) => _api.activateCourse(uuid);

  Future<void> saveShift({
    String? uuid,
    String? courseUuid,
    required String name,
    required String startsAt,
    required String endsAt,
    required List<int> weekdays,
    bool isActive = true,
    String? startsAnchor,
    int startsOffset = 0,
    String? endsAnchor,
    int endsOffset = 0,
  }) async {
    // طرفٌ مربوطٌ بالصلاة لا ساعةَ له: الخادمُ يكتب فيها وقتَ يوم الحفظ تقريباً لمن لم يُحدَّث.
    final body = <String, dynamic>{
      'course_uuid': ?courseUuid,
      'name': name,
      if (startsAnchor == null) 'starts_at': _hhmm(startsAt) else ...{
        'starts_anchor': startsAnchor,
        'starts_offset': startsOffset,
      },
      if (endsAnchor == null) 'ends_at': _hhmm(endsAt) else ...{
        'ends_anchor': endsAnchor,
        'ends_offset': endsOffset,
      },
      'weekdays': weekdays,
      'is_active': isActive,
    };

    if (uuid == null) {
      await _api.createShift(body);
    } else {
      await _api.updateShift(uuid, body);
    }
  }

  /// الحلقةُ في نموذجٍ واحد (1.1.0): هويّتُها وتشغيلُها في الدورة الجارية بطلبٍ واحد — [shiftUuid] يشغّلها أو
  /// يعدّل تشغيلَها (القاعةُ الفارغة تُمحى، والطاقةُ الفارغة «بلا حدّ»)، وبدونه تُحفظ الهويّةُ وحدها.
  ///
  /// ويعود بتنبيه الطاقة إن تجاوزها المسجَّلون — تنبيهٌ لا قيد.
  Future<String?> saveCircle({
    String? uuid,
    required String name,
    String? level,
    String? color,
    bool isActive = true,
    String? shiftUuid,
    String? room,
    int? capacity,
    Map<String, String>? customFields,
  }) async {
    final body = <String, dynamic>{
      'name': name,
      'level': ?level,
      'color': ?color,
      'is_active': isActive,
      if (shiftUuid != null) ...{
        'shift_uuid': shiftUuid,
        'room': room == null || room.trim().isEmpty ? null : room.trim(),
        'capacity': capacity,
      },
      // 🔄 1.1.0 — واصفاتُ الحلقة المخصّصة؛ والمُفرَغةُ تُرسَل فارغةً فتُمحى.
      'custom_fields': ?customFields,
    };

    final response = uuid == null
        ? await _api.createCircle(body)
        : await _api.updateCircle(uuid, body);
    final data = response.data is Map ? response.data['data'] : null;

    return data is Map ? data['capacity_notice'] as String? : null;
  }

  /// حذفُ الحلقة: تختفي من الدورة الجارية ويبقى سجلُّها — وحلقةٌ فيها طلابٌ
  /// مسجَّلون يرفضها الخادمُ برسالته.
  Future<void> deleteCircle(String uuid) => _api.deleteCircle(uuid);

  /// تشغيلُ حلقةٍ في دورةٍ ودوام — الصفُّ الذي تُعلَّق عليه الجلساتُ والتسجيلات.
  Future<void> runCircle({
    required String circleUuid,
    required String shiftUuid,
    String? courseUuid,
    String? room,
    int? capacity,
  }) {
    return _api.runCircleInCourse(circleUuid, {
      'course_uuid': ?courseUuid,
      'shift_uuid': shiftUuid,
      if (room != null && room.trim().isNotEmpty) 'room': room.trim(),
      'capacity': ?capacity,
    });
  }

  /// تعديلُ تشغيل حلقةٍ في الدورة الجارية (أو [courseUuid]) — الدوامُ والقاعةُ
  /// والطاقة. القاعةُ الفارغة تُمحى، والطاقةُ الفارغة تعني «بلا حدّ».
  Future<void> updateCircleRun({
    required String circleUuid,
    required String shiftUuid,
    String? courseUuid,
    String? room,
    int? capacity,
  }) {
    return _api.updateCircleRun(circleUuid, {
      'course_uuid': ?courseUuid,
      'shift_uuid': shiftUuid,
      'room': room == null || room.trim().isEmpty ? null : room.trim(),
      'capacity': capacity,
    });
  }

  Future<void> saveCurriculum({
    String? uuid,
    required String name,
    required String type,
    String? description,
    bool isActive = true,
  }) async {
    final body = <String, dynamic>{
      'name': name,
      'type': type,
      'description': ?description,
      'is_active': isActive,
    };

    if (uuid == null) {
      await _api.createCurriculum(body);
    } else {
      await _api.updateCurriculum(uuid, body);
    }
  }

  Future<void> saveCurriculumItem({
    String? uuid,
    required String curriculumUuid,
    required String name,
    String? code,
    int? count,
  }) async {
    final body = <String, dynamic>{
      'name': name,
      if (code != null && code.trim().isNotEmpty) 'code': code.trim(),
      'count': ?count,
    };

    if (uuid == null) {
      await _api.createCurriculumItem(curriculumUuid, body);
    } else {
      await _api.updateCurriculumItem(uuid, body);
    }
  }

  Future<void> deleteCurriculumItem(String uuid) =>
      _api.deleteCurriculumItem(uuid);

  // ------------------------------------------------------------ الداخلية

  /// دورةٌ بمعرّفها، أو الجاريةُ حين لا يُذكر — نظيرُ `courseOrCurrent` خادمياً.
  Future<CourseRow?> _course(String? uuid) {
    final query = _db.select(_db.courses)
      ..where((t) => uuid == null ? t.isCurrent.equals(true) : t.uuid.equals(uuid))
      ..limit(1);

    return query.getSingleOrNull();
  }

  /// تشغيلُ كلِّ حلقةٍ ضمن هذه الدورة: دوامُه وقاعتُه وطاقتُه.
  Future<Map<int, List<_RunningRow>>> _runningRows(int courseId) async {
    final rows = await (_db.select(_db.courseCircles).join([
      innerJoin(
        _db.shifts,
        _db.shifts.id.equalsExp(_db.courseCircles.shiftId),
      ),
    ])
          ..where(_db.courseCircles.courseId.equals(courseId)))
        .get();

    final result = <int, List<_RunningRow>>{};

    for (final row in rows) {
      final courseCircle = row.readTable(_db.courseCircles);
      final shift = row.readTable(_db.shifts);

      result.putIfAbsent(courseCircle.circleId, () => []).add(
            _RunningRow(
              shiftName: shift.name,
              shiftUuid: shift.uuid,
              room: courseCircle.room,
              capacity: courseCircle.capacity,
            ),
          );
    }

    return result;
  }

  /// عدّادُ البند من `meta` — مفتاحُه يتبع نوعَ المنهج، ولا عدّادَ لسواهما.
  static int? _countOf(String? meta, String type) {
    final key = switch (type) {
      'hadith' => 'hadiths',
      'mutun' => 'abyat',
      _ => null,
    };

    if (key == null || meta == null || meta.isEmpty) {
      return null;
    }

    try {
      final decoded = jsonDecode(meta);

      if (decoded is Map && decoded[key] != null) {
        return int.tryParse(decoded[key].toString());
      }
    } on FormatException {
      return null;
    }

    return null;
  }

  Stream<T> _watch<T>(Future<T> Function() read) => watchStore(_db, read);

  /// 🔄 1.1.0 — إسنادُ أستاذٍ إلى الحلقة العاملة أو تغييرُ دوره (`main` · `assistant`). متّصلٌ كسائر الكتالوج، ويعود
  /// أثرُه في `sync/pull` فيظهر في صفحة الحلقة وكشفها.
  Future<void> assignCircleTeacher({
    required String courseCircleUuid,
    required String teacherUuid,
    required String role,
  }) => _api.assignCircleTeacher(courseCircleUuid, {
    'teacher_uuid': teacherUuid,
    'role': role,
  });

  /// الخادمُ يرفض حذفَ دوامٍ تعمل فيه حلقات.
  Future<void> deleteShift(String uuid) => _api.deleteShift(uuid);

  /// دواماتُ [sourceUuid] وحلقاتُها وأساتذتُها إلى [targetUuid] — بلا تسجيلاتٍ ولا تفقّد.
  Future<void> cloneCourse({required String sourceUuid, required String targetUuid}) =>
      _api.cloneCourse(targetUuid, {'source_uuid': sourceUuid});

  /// حذفُ طالبٍ وخروجُه من حلقته — متّصلٌ لأنه لا يُتراجع عنه من التطبيق.
  Future<void> deleteStudent(String uuid) => _api.deleteStudent(uuid);

  /// إنهاءُ إسناد الأستاذ اليوم — ويبقى تفقّدُه السابق منسوباً إليه.
  Future<void> unassignCircleTeacher({
    required String courseCircleUuid,
    required String teacherUuid,
  }) => _api.unassignCircleTeacher(courseCircleUuid, teacherUuid);

  /// `08:00:00` ⇒ `08:00` — الخادم يتحقّق بـ`date_format:H:i`.
  static String _hhmm(String value) => value.split(':').take(2).join(':');

  static String _isoDate(DateTime value) =>
      '${value.year.toString().padLeft(4, '0')}-'
      '${value.month.toString().padLeft(2, '0')}-'
      '${value.day.toString().padLeft(2, '0')}';
}

class _RunningRow {
  const _RunningRow({
    required this.shiftName,
    required this.shiftUuid,
    this.room,
    this.capacity,
  });

  final String shiftName;
  final String shiftUuid;
  final String? room;
  final int? capacity;
}
