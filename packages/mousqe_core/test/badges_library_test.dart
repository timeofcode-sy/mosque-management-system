import 'dart:convert';

import 'package:drift/drift.dart' show OrderingTerm;
import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';

import 'support/test_institute.dart';

class _MockApiClient extends Mock implements ApiClient {}

/// الشاراتُ والمكتبة في الحزمة — م.10.4: قراءةُ ما يبعثه الخادم، وجداولُ السحب الثلاثة،
/// والمنحُ اليدويّ أوف-لاين، ونقاطُ المكتبة مصدراً سادساً في تقرير النقاط المحليّ.
void main() {
  late AppDatabase db;
  late SyncPayloadApplier applier;

  setUp(() {
    db = AppDatabase(NativeDatabase.memory());
    applier = SyncPayloadApplier(db);
  });

  tearDown(() => db.close());

  group('models', () {
    test('a cabinet reads an empty PHP map as an object and groups repeated badges', () {
      final badge = {'uuid': 'b-adab', 'name': 'الأكثر أدباً', 'icon': 'heart', 'tier': 'bronze', 'kind': 'period_leader', 'unit': 'ثناءً'};

      final cabinet = BadgeCabinet.fromJson({
        'earned': [
          {'uuid': 'a1', 'badge': badge, 'value': 3, 'scope': 'حلقة الفرقان', 'awarded_on': '2026-11-01'},
          {'uuid': 'a2', 'badge': badge, 'value': 2, 'awarded_on': '2026-10-25'},
        ],
        'next': [
          {'badge': {'uuid': 'b-juz5', 'name': 'خمسة أجزاء', 'kind': 'milestone', 'unit': 'جزءاً'}, 'current': 3, 'threshold': 5, 'remaining': 2, 'percent': 60},
        ],
        'counts': <dynamic>[],
        'honour_wall': <dynamic>[],
      });

      expect(cabinet.counts, isEmpty);
      expect(cabinet.honourWall.entries, isEmpty);
      expect(cabinet.grouped.single.count, 2);
      expect(cabinet.grouped.single.latest.valueLabel, '3 ثناءً');
      expect(cabinet.next.single.remaining, 2);
    });

    test('a reader profile reads its loans, challenges and own rank', () {
      final profile = ReaderProfile.fromJson({
        'points': 33,
        'reader_level': {'index': 1, 'name': 'قارئ مثابر', 'next_at': 50, 'floor': 20, 'progress': 43},
        'books_read': 2,
        'pages_read': 320,
        'current': [
          {'uuid': 'l1', 'book': {'uuid': 'bk1', 'code': 'ق1', 'title': 'جزيرة الكنز', 'pages': 160}, 'due_on': '2026-11-20', 'days_left': 3},
        ],
        'shelf': [
          {'uuid': 'l0', 'book': {'uuid': 'bk2', 'code': 'ق2', 'title': 'رحلات جليفر'}, 'returned_on': '2026-10-02', 'level': 'summary', 'points': 33},
        ],
        'challenges': [
          {'uuid': 'c1', 'title': 'أربعة كتب', 'target_books': 4, 'books_done': 1, 'days_left': 6, 'reward_points': 20},
        ],
        'leaderboard': {
          'period': 'month',
          'levels': [
            {'level': 'إعدادي', 'top': 5, 'readers': 9, 'entries': [{'rank': 1, 'name': 'عمر', 'points': 80, 'books': 4}]},
          ],
          'me': {'level': 'إعدادي', 'rank': 7, 'of': 9, 'points': 33, 'books': 2},
        },
      });

      expect(profile.current.single.isOpen, isTrue);
      expect(profile.shelf.single.isOpen, isFalse);
      expect(profile.challenges.single.fraction, 0.25);
      expect(profile.leaderboard!.me!.rank, 7);
      expect(profile.leaderboard!.levels.single.entries.single.name, 'عمر');
    });
  });

  group('sync', () {
    test('badges, awards and loans are stored and a deleted award leaves', () async {
      await applier.apply(tableName: 'badges', operation: 'create', rowUuid: 'b1', payload: {
        'id': 7, 'uuid': 'b1', 'name': 'متطوّع', 'icon': 'hand', 'category': 'service', 'kind': 'manual',
        'teacher_can_award': true, 'is_active': true, 'sort_order': 300,
      });
      await applier.apply(tableName: 'student_badges', operation: 'create', rowUuid: 'a1', payload: {
        'id': 11, 'uuid': 'a1', 'badge_id': 7, 'student_id': 3, 'awarded_on': '2026-11-01', 'value': '42.00',
      });
      await applier.apply(tableName: 'library_loans', operation: 'create', rowUuid: 'l1', payload: {
        'id': 5, 'uuid': 'l1', 'student_id': 3, 'loaned_on': '2026-10-20', 'returned_on': '2026-11-01', 'level': 'summary', 'points': '33.00',
      });

      expect((await db.select(db.badges).getSingle()).teacherCanAward, isTrue);
      expect((await db.select(db.studentBadges).getSingle()).value, 42);
      expect((await db.select(db.libraryLoans).getSingle()).points, 33);

      await applier.apply(tableName: 'student_badges', operation: 'delete', rowUuid: 'a1', payload: null);
      expect(await db.select(db.studentBadges).get(), isEmpty);
    });
  });

  group('teacher', () {
    late TestInstitute fixture;
    late CircleRepository repository;

    setUpAll(() => registerFallbackValue(<String, dynamic>{}));

    setUp(() async {
      fixture = await TestInstitute.seed(db);
      repository = CircleRepository(
        db: db,
        syncEngine: SyncEngine(db: db, apiClient: _MockApiClient(), app: 'teacher', deviceUuid: 'device-1'),
      );
    });

    test('a teacher sees only the manual badges the institute allows and awards one offline', () async {
      for (final (id, uuid, kind, teacher) in [(1, 'b-vol', 'manual', true), (2, 'b-comp', 'manual', false), (3, 'b-juz', 'milestone', false)]) {
        await applier.apply(tableName: 'badges', operation: 'create', rowUuid: uuid, payload: {
          'id': id, 'uuid': uuid, 'name': uuid, 'category': 'service', 'kind': kind, 'teacher_can_award': teacher,
        });
      }

      final allowed = await repository.teacherBadges();
      expect(allowed.map((badge) => badge.uuid), ['b-vol']);

      await repository.awardBadge(studentId: TestInstitute.ali, studentUuid: 'stu-ali', badge: allowed.single, note: '  نظّف المصلّى ');

      final local = await repository.badgesOf(TestInstitute.ali);
      expect(local.single.badge?.uuid, 'b-vol');
      expect(local.single.award.note, 'نظّف المصلّى');

      final rows = await (db.select(db.pendingOperations)..orderBy([(t) => OrderingTerm.asc(t.sequence)])).get();
      final operation = jsonDecode(rows.single.payload) as Map<String, dynamic>;
      expect(rows.single.type, 'badge.award');
      expect(operation['badge_uuid'], 'b-vol');
      expect(operation['student_uuid'], 'stu-ali');
      expect(operation['uuid'], local.single.award.uuid);
      expect(fixture, isNotNull);
    });

    test('a medal shows by the name in the roster for a week, then goes', () async {
      await applier.apply(tableName: 'badges', operation: 'create', rowUuid: 'b-vol', payload: {
        'id': 1, 'uuid': 'b-vol', 'name': 'متطوّع', 'category': 'service', 'kind': 'manual', 'teacher_can_award': true,
      });
      await repository.awardBadge(studentId: TestInstitute.ali, studentUuid: 'stu-ali', badge: (await repository.teacherBadges()).single);

      final circle = (await repository.loadCircles(TestInstitute.teacherUuid)).single;
      final today = DateTime.now();
      Future<Map<int, bool>> decorated(DateTime date) async => {
            for (final entry in (await repository.loadSession(circle: circle, date: date, graceMinutes: 0)).roster)
              entry.studentId: entry.hasRecentBadge,
          };

      expect(await decorated(today), {TestInstitute.ali: true, TestInstitute.badr: false, TestInstitute.jamil: false});
      expect((await decorated(today.add(const Duration(days: 6))))[TestInstitute.ali], isTrue);
      expect((await decorated(today.add(const Duration(days: 7))))[TestInstitute.ali], isFalse);
    });
  });
}
