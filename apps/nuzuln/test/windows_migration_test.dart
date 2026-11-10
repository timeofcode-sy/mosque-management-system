import 'dart:io';

import 'package:drift/drift.dart' hide isNull, isNotNull;
import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:nuzuln/src/config.dart';
import 'package:nuzuln/src/di/windows_migration.dart';

/// 🔄 1.3.0 — برنامجُ الإدارة على ويندوز يحدّث نفسه إلى التطبيق الواحد: يُكمل صاحبُه على جلسته وطابوره.
void main() {
  late Directory folder;

  setUp(() => folder = Directory.systemTemp.createTempSync('nuzuln-migration'));
  tearDown(() => folder.deleteSync(recursive: true));

  AppDatabase open(String file) => AppDatabase(NativeDatabase(File('${folder.path}/$file')));

  Future<void> legacyStore({String? surface}) async {
    final db = open(legacyAdminDatabaseFile);
    await db.writeAppState(SessionController.usernameKey, 'supervisor@x.sy');
    if (surface != null) {
      await db.writeAppState(SessionController.surfaceKey, surface);
    }
    await db.into(db.pendingOperations).insert(PendingOperationsCompanion.insert(
          opUuid: 'op-1',
          sequence: 1,
          type: 'student.save',
          payload: '{}',
          createdAt: DateTime(2026, 11, 10),
        ));
    await db.close();
  }

  Future<void> migrate({String? token = '7|admin'}) => migrateAdminDesktopStore(
        directory: () async => folder,
        open: open,
        readToken: () async => token,
      );

  test('the admin store becomes the first account, queue and session included', () async {
    await legacyStore();

    await migrate();

    expect(File('${folder.path}/$legacyAdminDatabaseFile').existsSync(), isFalse);
    final db = open(defaultDatabaseFile);
    addTearDown(db.close);
    expect(await db.pendingOperations.count().getSingle(), 1);
    expect(await db.readAppState(SessionController.usernameKey), 'supervisor@x.sy');
    // بلا سطحٍ محفوظ كانت الجلسةُ ستطلب دخولاً جديداً.
    expect(await db.readAppState(SessionController.surfaceKey), Surface.admin);
  });

  test('a signed-out admin store moves but gets no surface', () async {
    await legacyStore();

    await migrate(token: null);

    final db = open(defaultDatabaseFile);
    addTearDown(db.close);
    expect(await db.pendingOperations.count().getSingle(), 1);
    expect(await db.readAppState(SessionController.surfaceKey), isNull);
  });

  test('never writes over a store the first account already has', () async {
    await legacyStore();
    final existing = open(defaultDatabaseFile);
    await existing.writeAppState(SessionController.usernameKey, 'teacher1000');
    await existing.close();

    await migrate();

    expect(File('${folder.path}/$legacyAdminDatabaseFile').existsSync(), isTrue);
    final db = open(defaultDatabaseFile);
    addTearDown(db.close);
    expect(await db.readAppState(SessionController.usernameKey), 'teacher1000');
    expect(await db.pendingOperations.count().getSingle(), 0);
  });

  test('nothing to do on a computer that never had the admin app', () async {
    await migrate();

    expect(File('${folder.path}/$defaultDatabaseFile').existsSync(), isFalse);
  });
}
