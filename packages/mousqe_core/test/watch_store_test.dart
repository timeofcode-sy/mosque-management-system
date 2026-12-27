import 'dart:async';

import 'package:drift/drift.dart' hide isNull;
import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_core/src/db/database.dart';
import 'package:mousqe_core/src/db/watch_store.dart';

void main() {
  late AppDatabase db;

  setUp(() => db = AppDatabase(NativeDatabase.memory()));
  tearDown(() => db.close());

  Future<void> write(int id) => db.into(db.circles).insert(
        CirclesCompanion.insert(id: Value(id), uuid: 'c$id', instituteId: 1, name: 'حلقة $id'),
      );

  Future<int> count() async => (await db.select(db.circles).get()).length;

  Future<void> quiet() => Future<void>.delayed(const Duration(milliseconds: 50));

  test('a local write shows at once', () async {
    final values = StreamIterator(watchStore(db, count));

    expect(await values.moveNext(), isTrue);
    expect(values.current, 0);

    await write(1);

    expect(await values.moveNext().timeout(const Duration(seconds: 1)), isTrue);
    expect(values.current, 1);
    await values.cancel();
  });

  test('changes that land during a read are read once, not once each', () async {
    final gate = Completer<void>();
    var reads = 0;
    final seen = <int>[];

    final subscription = watchStore(db, () async {
      reads++;

      if (reads == 1) {
        await gate.future;
      }

      return count();
    }).listen(seen.add);

    // عشرون صفحةَ سحبٍ تصل والقراءةُ الأولى جارية.
    for (var page = 1; page <= 20; page++) {
      await write(page);
    }

    gate.complete();
    await quiet();

    expect(reads, 2);
    expect(seen.last, 20);
    await subscription.cancel();
  });

  test('a heavy read rests before the next one, and still ends on the newest data', () async {
    var reads = 0;
    final seen = <int>[];

    final subscription = watchStore(db, () async {
      reads++;
      await Future<void>.delayed(const Duration(milliseconds: 80));

      return count();
    }).listen(seen.add);

    await Future<void>.delayed(const Duration(milliseconds: 120));
    expect(reads, 1);

    await write(1);
    await write(2);
    await quiet();
    expect(reads, 1, reason: 'still resting');

    await Future<void>.delayed(const Duration(milliseconds: 700));
    expect(reads, 2);
    expect(seen.last, 2);
    await subscription.cancel();
  });

  test('the sync stamp alone re-reads nothing', () async {
    var reads = 0;
    final subscription = watchStore(db, () async => reads++).listen((_) {});
    await quiet();

    await db.into(db.syncState).insertOnConflictUpdate(
          SyncStateCompanion.insert(deviceUuid: 'device-1', lastPulledAt: Value(DateTime.now())),
        );
    await quiet();

    expect(reads, 1);
    await subscription.cancel();
  });

  test('a failed read is reported and the next change is still read', () async {
    var reads = 0;
    final errors = <Object>[];
    final seen = <int>[];

    final subscription = watchStore(db, () async {
      if (++reads == 1) {
        throw StateError('locked');
      }

      return count();
    }).listen(seen.add, onError: errors.add);
    await quiet();
    expect(errors, hasLength(1));

    await write(1);
    await quiet();
    expect(seen, [1]);
    await subscription.cancel();
  });

  test('nothing is read after the screen is gone', () async {
    var reads = 0;
    final subscription = watchStore(db, () async => reads++).listen((_) {});
    await quiet();
    await subscription.cancel();

    await write(1);
    await quiet();

    expect(reads, 1);
  });
}
