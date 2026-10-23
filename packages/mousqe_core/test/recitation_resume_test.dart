import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';

import 'support/test_institute.dart';

class _MockApiClient extends Mock implements ApiClient {}

RecitationEntry _last({
  required int surah,
  required int toAyah,
  int fromAyah = 1,
  int? juz,
}) => RecitationEntry(
  uuid: 'r',
  type: RecitationType.hifz,
  grade: RecitationGrade.excellent,
  fromSurah: surah,
  fromAyah: fromAyah,
  toSurah: surah,
  toAyah: toAyah,
  juz: juz,
  notes: null,
  points: null,
  pending: false,
);

void main() {
  group('Quran.resumeAfter', () {
    test('an unfinished surah stays', () {
      final resume = Quran.resumeAfter(juz: 29, toSurah: 70, toAyah: 10);

      expect(resume, (juz: 29, surah: 70));
    });

    test('a finished surah moves to the next one in mushaf order', () {
      final resume = Quran.resumeAfter(juz: 29, toSurah: 67, toAyah: 30);

      expect(resume, (juz: 29, surah: 68));
    });

    test('juz thirty follows the circle order from An-Nas upwards', () {
      final resume = Quran.resumeAfter(juz: 30, toSurah: 114, toAyah: 6);

      expect(resume, (juz: 30, surah: 113));
    });

    test('the end of a juz carries the juz with it', () {
      // النبأ آخر ما يُحفظ من عمّ، والتالية المرسلات من الجزء 29.
      expect(
        Quran.resumeAfter(juz: 30, toSurah: 78, toAyah: 40),
        (juz: 29, surah: 77),
      );
      expect(
        Quran.resumeAfter(juz: 29, toSurah: 77, toAyah: 50),
        (juz: 30, surah: 78),
      );
    });

    test('a recorded juz that does not hold the surah is corrected', () {
      expect(
        Quran.resumeAfter(juz: 1, toSurah: 70, toAyah: 10),
        (juz: 29, surah: 70),
      );
      expect(
        Quran.resumeAfter(toSurah: 70, toAyah: 10),
        (juz: 29, surah: 70),
      );
    });

    test('the first surah leads to the second', () {
      expect(
        Quran.resumeAfter(juz: 1, toSurah: 1, toAyah: 7),
        (juz: 1, surah: 2),
      );
    });
  });

  group('RecitationDraft.resuming', () {
    test('without a previous recitation it opens on juz thirty', () {
      final draft = RecitationDraft.resuming(null);

      expect(draft.juz, 30);
      expect(draft.fromSurah, 78);
      expect(draft.fromAyah, 1);
    });

    test('an unfinished surah continues from the next ayah', () {
      final draft = RecitationDraft.resuming(
        _last(surah: 67, toAyah: 12, juz: 29),
      );

      expect(draft.juz, 29);
      expect(draft.fromSurah, 67);
      expect(draft.toSurah, 67);
      expect(draft.fromAyah, 13);
      expect(draft.toAyah, 30);
    });

    test('a finished surah opens the next one whole', () {
      final draft = RecitationDraft.resuming(
        _last(surah: 67, toAyah: 30, juz: 29),
      );

      expect(draft.fromSurah, 68);
      expect(draft.toSurah, 68);
      expect(draft.fromAyah, 1);
      expect(draft.toAyah, 52);
    });
  });

  group('CircleRepository.lastRecitationOf', () {
    late AppDatabase db;
    late TestInstitute fixture;
    late CircleRepository repository;

    setUpAll(() => registerFallbackValue(<String, dynamic>{}));

    setUp(() async {
      db = AppDatabase(NativeDatabase.memory());
      fixture = await TestInstitute.seed(db);
      repository = CircleRepository(
        db: db,
        syncEngine: SyncEngine(
          db: db,
          apiClient: _MockApiClient(),
          app: 'teacher',
          deviceUuid: 'device-1',
        ),
      );
    });

    tearDown(() => db.close());

    test('a student with no recitation has no last one', () async {
      expect(await repository.lastRecitationOf(TestInstitute.ali), isNull);
    });

    test('the latest synced recitation wins by date then id', () async {
      await fixture.syncSession(id: 1, uuid: 'ses-1', day: DateTime(2026, 9, 15));
      await fixture.syncRecitation(
        uuid: 'old',
        studentId: TestInstitute.ali,
        sessionId: 1,
        fromSurah: 78,
        toSurah: 78,
        toAyah: 40,
      );
      await fixture.syncRecitation(
        uuid: 'new',
        studentId: TestInstitute.ali,
        sessionId: 1,
        fromSurah: 79,
        toSurah: 79,
        toAyah: 20,
      );

      final last = await repository.lastRecitationOf(TestInstitute.ali);

      expect(last?.uuid, 'new');
      expect(last?.toSurah, 79);
    });

    test('a queued draft counts as the last recitation before it syncs', () async {
      await fixture.syncSession(id: 1, uuid: 'ses-1', day: DateTime(2026, 9, 15));
      await fixture.syncRecitation(
        uuid: 'synced',
        studentId: TestInstitute.ali,
        sessionId: 1,
      );
      final circle = (await repository.loadCircles(
        TestInstitute.teacherUuid,
      )).single;
      final session = await repository.loadSession(
        circle: circle,
        date: DateTime(2026, 9, 15),
        graceMinutes: 0,
      );

      await repository.saveRecitation(
        session: session,
        studentId: TestInstitute.ali,
        studentUuid: 'stu-ali',
        type: RecitationType.hifz,
        fromSurah: 79,
        fromAyah: 1,
        toSurah: 79,
        toAyah: 46,
        grade: RecitationGrade.good,
        juz: 30,
      );

      final last = await repository.lastRecitationOf(TestInstitute.ali);

      expect(last?.toSurah, 79);
      expect(last?.pending, isTrue);
    });

    test('a deleted draft hides its synced row and falls back to the one before', () async {
      await fixture.syncSession(id: 1, uuid: 'ses-1', day: DateTime(2026, 9, 15));
      await fixture.syncRecitation(
        uuid: 'first',
        studentId: TestInstitute.ali,
        sessionId: 1,
        fromSurah: 78,
        toSurah: 78,
        toAyah: 40,
      );
      await fixture.syncRecitation(
        uuid: 'second',
        studentId: TestInstitute.ali,
        sessionId: 1,
        fromSurah: 79,
        toSurah: 79,
        toAyah: 46,
      );
      final circle = (await repository.loadCircles(
        TestInstitute.teacherUuid,
      )).single;
      final session = await repository.loadSession(
        circle: circle,
        date: DateTime(2026, 9, 15),
        graceMinutes: 0,
      );
      final second = (await repository.loadSession(
        circle: circle,
        date: DateTime(2026, 9, 15),
        graceMinutes: 0,
      )).roster.firstWhere((e) => e.studentId == TestInstitute.ali).recitations.firstWhere((r) => r.uuid == 'second');

      await repository.deleteRecitation(
        session: session,
        studentId: TestInstitute.ali,
        recitation: second,
      );

      final last = await repository.lastRecitationOf(TestInstitute.ali);

      expect(last?.uuid, 'first');
    });
  });
}
