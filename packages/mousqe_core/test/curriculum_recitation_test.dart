import 'dart:convert';

import 'package:drift/drift.dart' show OrderingTerm, Value;
import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';

import 'support/test_institute.dart';

class _MockApiClient extends Mock implements ApiClient {}

const _arbaeen1 = RecitationItem(
  id: 10,
  uuid: 'item-arbaeen-1',
  name: 'الأربعون النبوية (1)',
  category: RecitationCategory.hadith,
  unitCount: 42,
);

const _arbaeen2 = RecitationItem(
  id: 11,
  uuid: 'item-arbaeen-2',
  name: 'الأربعون النبوية (2)',
  category: RecitationCategory.hadith,
  unitCount: 40,
);

RecitationEntry _hadith(RecitationItem item, int from, int to) =>
    RecitationEntry(
      uuid: 'r',
      type: RecitationType.hifz,
      grade: RecitationGrade.excellent,
      fromSurah: null,
      fromAyah: from,
      toSurah: null,
      toAyah: to,
      juz: null,
      notes: null,
      points: null,
      pending: false,
      curriculumItemId: item.id,
      item: item,
    );

void main() {
  group('RecitationCategory', () {
    test('quran is always allowed and the others follow their permission', () {
      expect(RecitationCategory.allowed((_) => false), [
        RecitationCategory.quran,
      ]);
      expect(
        RecitationCategory.allowed(
          (permission) => permission == 'recitations.mutun',
        ),
        [RecitationCategory.quran, RecitationCategory.mutun],
      );
    });
  });

  group('CurriculumRecitationDraft.resuming', () {
    const items = [_arbaeen1, _arbaeen2];

    test('without a previous recitation it opens the first item whole', () {
      final draft = CurriculumRecitationDraft.resuming(
        RecitationCategory.hadith,
        items,
        null,
      );

      expect(draft.item, _arbaeen1);
      expect((draft.from, draft.to), (1, 42));
    });

    test('an unfinished item continues from the next number', () {
      final draft = CurriculumRecitationDraft.resuming(
        RecitationCategory.hadith,
        items,
        _hadith(_arbaeen1, 1, 10),
      );

      expect(draft.item, _arbaeen1);
      expect((draft.from, draft.to), (11, 42));
    });

    test('a finished item moves on to the next one', () {
      final draft = CurriculumRecitationDraft.resuming(
        RecitationCategory.hadith,
        items,
        _hadith(_arbaeen1, 30, 42),
      );

      expect(draft.item, _arbaeen2);
      expect((draft.from, draft.to), (1, 40));
    });

    test('the range is bounded by the item', () {
      final draft = CurriculumRecitationDraft.resuming(
        RecitationCategory.hadith,
        items,
        null,
      );

      expect(draft.fromError('0'), 'بين 1 و42');
      expect(draft.toError('43', '1'), 'بين 1 و42');
      expect(draft.toError('3', '5'), 'لا تسبق «من» (5)');
      expect(draft.toError('42', '5'), isNull);
    });
  });

  group('CircleRepository with hadith and mutun', () {
    late AppDatabase db;
    late TestInstitute fixture;
    late SyncEngine engine;
    late CircleRepository repository;

    final day = DateTime(2026, 9, 15);

    setUpAll(() => registerFallbackValue(<String, dynamic>{}));

    setUp(() async {
      db = AppDatabase(NativeDatabase.memory());
      fixture = await TestInstitute.seed(db);
      engine = SyncEngine(
        db: db,
        apiClient: _MockApiClient(),
        app: 'teacher',
        deviceUuid: 'device-1',
      );
      repository = CircleRepository(db: db, syncEngine: engine);

      Future<void> curriculum(
        int id,
        String type,
        int sort, {
        bool active = true,
      }) => db
          .into(db.curricula)
          .insert(
            CurriculaCompanion.insert(
              id: Value(id),
              uuid: 'cur-$id',
              name: type,
              slug: type,
              type: Value(type),
              sortOrder: Value(sort),
              isActive: Value(active),
            ),
          );

      Future<void> item(
        int id,
        int curriculumId,
        String name,
        String meta,
        int sort,
      ) => db
          .into(db.curriculumItems)
          .insert(
            CurriculumItemsCompanion.insert(
              id: Value(id),
              uuid: 'item-$id',
              curriculumId: curriculumId,
              name: name,
              code: 'code-$id',
              sortOrder: Value(sort),
              meta: Value(meta),
            ),
          );

      await curriculum(1, 'quran', 0);
      await curriculum(2, 'hadith', 1);
      await curriculum(3, 'mutun', 2);
      await item(1, 1, 'الجزء الثلاثون', '{"juz":30}', 29);
      await item(10, 2, 'الأربعون النبوية (1)', '{"hadiths":42}', 0);
      await item(11, 2, 'الأربعون النبوية (2)', '{"hadiths":40}', 1);
      await item(20, 3, 'البيقونية', '{"abyat":34}', 0);
    });

    tearDown(() => db.close());

    Future<SessionView> openSession() async {
      final circle = (await repository.loadCircles(TestInstitute.teacherUuid))
          .single;
      await fixture.syncSession(id: 1, uuid: 'ses-1', day: day);

      return repository.loadSession(circle: circle, date: day, graceMinutes: 0);
    }

    Future<List<Map<String, dynamic>>> queue() async {
      final rows = await (db.select(
        db.pendingOperations,
      )..orderBy([(t) => OrderingTerm.asc(t.sequence)])).get();

      return [
        for (final row in rows)
          {
            'type': row.type,
            ...jsonDecode(row.payload) as Map<String, dynamic>,
          },
      ];
    }

    test(
      'the items of a category come in curriculum order with their counts',
      () async {
        final hadith = await repository.recitationItems(
          RecitationCategory.hadith,
        );
        final mutun = await repository.recitationItems(
          RecitationCategory.mutun,
        );

        expect(hadith.map((item) => (item.name, item.unitCount)), [
          ('الأربعون النبوية (1)', 42),
          ('الأربعون النبوية (2)', 40),
        ]);
        expect(mutun.single.unitCount, 34);
        expect(
          await repository.recitationItems(RecitationCategory.quran),
          isEmpty,
        );
      },
    );

    test('a hadith recitation is queued with its item and no surah', () async {
      final session = await openSession();
      final item = (await repository.recitationItems(RecitationCategory.hadith))
          .first;

      await repository.saveRecitation(
        session: session,
        studentId: TestInstitute.ali,
        studentUuid: 'stu-ali',
        type: RecitationType.tilawah,
        fromAyah: 1,
        toAyah: 5,
        grade: RecitationGrade.excellent,
        item: item,
      );

      final recitation =
          (await queue()).single['recitation'] as Map<String, dynamic>;

      expect(recitation['curriculum_item_uuid'], 'item-10');
      expect(recitation['type'], 'hifz');
      expect(recitation.containsKey('from_surah'), isFalse);
      expect((recitation['from_ayah'], recitation['to_ayah']), (1, 5));

      final roster = await repository.loadSession(
        circle: session.circle,
        date: day,
        graceMinutes: 0,
      );
      final entry = roster.roster
          .firstWhere((e) => e.studentId == TestInstitute.ali)
          .recitations
          .single;

      expect(entry.category, RecitationCategory.hadith);
      expect(entry.rangeLabel, 'الأربعون النبوية (1) 1–5');
    });

    test('the last recitation is looked up per category', () async {
      final session = await openSession();
      final item = (await repository.recitationItems(RecitationCategory.hadith))
          .first;

      await fixture.syncRecitation(
        uuid: 'quran',
        studentId: TestInstitute.ali,
        sessionId: 1,
      );
      await repository.saveRecitation(
        session: session,
        studentId: TestInstitute.ali,
        studentUuid: 'stu-ali',
        type: RecitationType.hifz,
        fromAyah: 1,
        toAyah: 10,
        item: item,
      );

      final quran = await repository.lastRecitationOf(TestInstitute.ali);
      final hadith = await repository.lastRecitationOf(
        TestInstitute.ali,
        category: RecitationCategory.hadith,
      );
      final mutun = await repository.lastRecitationOf(
        TestInstitute.ali,
        category: RecitationCategory.mutun,
      );

      // آخر تسميعٍ قرآنيٍّ هو المتزامن، وإن جاءت بعده مسودّةُ حديث.
      expect(quran?.uuid, 'quran');
      expect(hadith?.item?.id, 10);
      expect(hadith?.toAyah, 10);
      expect(mutun, isNull);
    });
  });
}
