import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_core/mousqe_core.dart';

void main() {
  late String? stored;
  late AccountRegistry registry;

  AccountRegistry fresh() => AccountRegistry(read: () async => stored, write: (value) async => stored = value);

  setUp(() {
    stored = null;
    registry = fresh();
  });

  test('an install from before 1.2.0 opens on the primary account, on its old keys', () async {
    await registry.load();

    expect(registry.accounts, isEmpty);
    expect(registry.activeId, SavedAccount.primaryId);
    expect(const SavedAccount(id: SavedAccount.primaryId, name: '').namespace, isNull);
    expect(AppDatabase.fileFor(null), 'mousqe.sqlite');
    expect(AppDatabase.fileFor('k2'), 'mousqe_k2.sqlite');
  });

  test('the last used account comes first and survives a restart', () async {
    await registry.load();
    await registry.activate(const SavedAccount(id: SavedAccount.primaryId, name: 'خالد', username: 'guardian1000', surface: 'guardian'));
    await registry.activate(const SavedAccount(id: 'k2', name: 'محمد', username: 'student1001', surface: 'student'));
    await registry.select(SavedAccount.primaryId);

    final reopened = fresh();
    await reopened.load();

    expect(reopened.activeId, SavedAccount.primaryId);
    expect(reopened.accounts.map((account) => account.id), [SavedAccount.primaryId, 'k2']);
    expect(reopened.byId('k2')?.namespace, 'k2');
  });

  test('the same username is recognised whatever its case, but never as itself', () async {
    await registry.activate(const SavedAccount(id: 'k2', name: 'محمد', username: 'Student1001'));

    expect(registry.duplicateOf('k3', 'student1001')?.id, 'k2');
    expect(registry.duplicateOf('k2', 'student1001'), isNull);
    expect(registry.duplicateOf('k3', null), isNull);
  });

  test('the same username under another role is a separate account (1.3.0)', () async {
    await registry.activate(const SavedAccount(id: 't', name: 'أحمد', username: 'ahmad', surface: 'teacher'));

    expect(registry.duplicateOf('new', 'ahmad', 'teacher')?.id, 't');
    expect(registry.duplicateOf('new', 'ahmad', 'admin'), isNull);
    // حسابٌ محفوظٌ بلا صفة (قبل 1.2.0) يبقى يطابق اسمَه أيّاً كانت الصفة.
    await registry.activate(const SavedAccount(id: 'old', name: 'سعيد', username: 'saeed'));
    expect(registry.duplicateOf('new', 'saeed', 'admin')?.id, 'old');

    await registry.activate(const SavedAccount(id: 'a', name: 'أحمد', username: 'Ahmad', surface: 'admin'));
    expect(registry.surfacesOf(' AHMAD '), {'teacher', 'admin'});
  });

  test('an expired account keeps its place and its flag survives a reload', () async {
    await registry.activate(const SavedAccount(id: 'a', name: 'أ'));
    await registry.activate(const SavedAccount(id: 'b', name: 'ب'));

    await registry.update(registry.byId('a')!.copyWith(needsSignIn: true));
    expect(registry.accounts.map((a) => a.id), ['b', 'a']);
    expect(registry.activeId, 'b');

    await registry.load();
    expect(registry.byId('a')!.needsSignIn, isTrue);
    expect(registry.byId('b')!.needsSignIn, isFalse);
  });

  test('removing the active account hands over to the most recent one left', () async {
    await registry.activate(const SavedAccount(id: 'a', name: 'أ'));
    await registry.activate(const SavedAccount(id: 'b', name: 'ب'));

    await registry.remove('b');
    expect(registry.activeId, 'a');

    await registry.remove('a');
    expect(registry.accounts, isEmpty);
    expect(registry.activeId, SavedAccount.primaryId);
  });

  test('a damaged file opens on the primary account instead of failing to start', () async {
    stored = '{not json';
    await registry.load();

    expect(registry.accounts, isEmpty);
    expect(registry.activeId, SavedAccount.primaryId);
  });
}
