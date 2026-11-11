import 'dart:io';

import 'package:dio/dio.dart';
import 'package:drift/drift.dart' hide isNull, isNotNull;
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:nuzuln/src/app.dart';
import 'package:nuzuln/src/di/accounts.dart';
import 'package:nuzuln/src/di/app_scope.dart';
import 'package:nuzuln/src/features/admin/shell/desktop_shell.dart';
import 'package:nuzuln/src/features/guardian/screens/guardian_shell.dart';
import 'package:nuzuln/src/features/student/screens/student_shell.dart';
import 'package:nuzuln/src/features/teacher/screens/teacher_shell.dart';
import 'package:nuzuln/src/screens/accounts_sheet.dart';
import 'package:nuzuln/src/screens/login_screen.dart';
import 'package:retrofit/retrofit.dart';

class _MockApiClient extends Mock implements ApiClient {}

/// توكنُ كلِّ حسابٍ في ذاكرةٍ باسمه — نظيرُ مفاتيح المخزن الآمن.
class _MemoryTokenStore implements TokenStore {
  _MemoryTokenStore(this.tokens, this.namespace);

  final Map<String?, String> tokens;
  final String? namespace;

  @override
  Future<String?> readToken() async => tokens[namespace];

  @override
  Future<void> saveToken(String value) async => tokens[namespace] = value;

  @override
  Future<void> clearToken() async => tokens.remove(namespace);

  @override
  Future<String> deviceUuid() async => 'device-${namespace ?? 'primary'}';
}

HttpResponse<dynamic> _response(Object? data) =>
    HttpResponse(data, Response(requestOptions: RequestOptions(), data: data));

DioException _offline() => DioException.connectionError(requestOptions: RequestOptions(), reason: 'offline');

/// حسابان على الهاتف نفسه: أبٌ (وليّ أمر) وابنُه (طالب) — وأستاذٌ هو مشرفٌ أيضاً (🔄 1.3.0).
const _people = {
  'guardian1000': ('خالد السعيد', 'guardian', '1|father'),
  'student1001': ('محمد السعيد', 'student', '2|son'),
  'ahmad': ('أحمد الشيخ', 'teacher,supervisor', '3|ahmad'),
};

Map<String, dynamic> _bootstrap(String name, String roles) => {
      'user': {'name': name, 'roles': roles.split(','), 'permissions': <String>[], 'teacher_uuid': null},
      'institute': {
        'uuid': 'ins-1',
        'name': 'معهد النور',
        'logo_path': null,
        'theme': {'primary': '#7d0a0a', 'secondary': '#ffbf9b', 'surface': '#ead196'},
        'attendance': {'late_grace_minutes': 7},
      },
      'course': null,
      'circles': <Map<String, dynamic>>[],
    };

void main() {
  late _MockApiClient api;
  late Map<String?, String> tokens;
  late Map<String?, AppDatabase> databases;
  late Directory files;
  late List<String?> forgotten;
  late String? registryFile;
  late AccountSwitcher accounts;

  setUpAll(() => registerFallbackValue(<String, dynamic>{}));

  setUp(() async {
    api = _MockApiClient();
    tokens = {};
    databases = {};
    // ملفٌّ لكلّ حساب كما على الهاتف: التبديلُ يُغلق مخزناً ويفتح آخر، والعودةُ تجده على حاله.
    files = Directory.systemTemp.createTempSync('nuzuln-accounts');
    addTearDown(() async {
      for (final db in databases.values) {
        await db.close();
      }
      files.deleteSync(recursive: true);
    });
    forgotten = [];
    registryFile = null;

    // الخادمُ يعرف الحسابَ من اسم الدخول، ويجيب `/bootstrap` بحسب التوكن الذي يحمله الطلب الأخير.
    String? lastToken;
    when(() => api.login(any())).thenAnswer((invocation) async {
      final body = invocation.positionalArguments.first as Map<String, dynamic>;
      final (name, roles, token) = _people[body['username']]!;
      lastToken = token;
      return _response({'token': token, 'user': {'id': 1, 'name': name, 'roles': roles.split(',')}});
    });
    when(() => api.bootstrap()).thenAnswer((_) async {
      final person = _people.values.firstWhere((p) => p.$3 == lastToken);
      return _response(_bootstrap(person.$1, person.$2));
    });
    when(() => api.registerDevice(any())).thenAnswer((_) async => _response({'device_uuid': 'd', 'last_pulled_seq': 0}));
    when(() => api.logout()).thenAnswer((_) async => _response(null));
    when(api.guardianChildren).thenThrow(_offline());
    when(api.studentStanding).thenThrow(_offline());
    when(() => api.institutes()).thenThrow(_offline());
    when(() => api.syncPull(any(), any(), any())).thenThrow(_offline());

    accounts = AccountSwitcher(
      registry: AccountRegistry(read: () async => registryFile, write: (value) async => registryFile = value),
      build: (namespace) async {
        final db = databases[namespace] = AppDatabase(NativeDatabase(File('${files.path}/${AppDatabase.fileFor(namespace)}')));
        // كلُّ فتحٍ لحسابٍ يقرأ توكنَه هو: الخادمُ المزيَّف يجيب بصاحبه.
        lastToken = tokens[namespace] ?? lastToken;
        return NuzulDependencies.create(
          endpoint: ServerEndpoint(fallbackBaseUrl: 'http://test.invalid/api/v1'),
          database: db,
          tokens: _MemoryTokenStore(tokens, namespace),
          api: api,
          pushToken: () async => null,
          deviceDetails: () async => const {'platform': 'android', 'app_version': '1.2.0'},
          namespace: namespace,
        );
      },
      forget: (namespace) async => forgotten.add(namespace),
    );
    await accounts.start();
  });

  Future<void> signIn(WidgetTester tester, String username) async {
    final fields = find.byType(TextFormField);
    await tester.enterText(fields.at(0), username);
    await tester.enterText(fields.at(1), 'secret-pass');
    await tester.testTextInput.receiveAction(TextInputAction.done);
    await tester.pumpAndSettle();
  }

  Future<void> launch(WidgetTester tester) async {
    await tester.pumpWidget(NuzulAccountsApp(accounts: accounts));
    await tester.pumpAndSettle();
  }

  testWidgets('a second account is added, and each opens again without a password', (tester) async {
    await launch(tester);
    await signIn(tester, 'guardian1000');
    expect(find.byType(GuardianShell), findsOneWidget);
    expect(accounts.accounts.single.id, SavedAccount.primaryId);

    await accounts.addAccount();
    await tester.pumpAndSettle();
    expect(find.byType(LoginScreen), findsOneWidget);
    expect(find.text('إضافة حساب'), findsOneWidget);

    await signIn(tester, 'student1001');
    expect(find.byType(StudentShell), findsOneWidget);
    expect(accounts.accounts.map((a) => a.name), ['محمد السعيد', 'خالد السعيد']);
    final son = accounts.currentId;
    expect(son, isNot(SavedAccount.primaryId));

    // التبديلُ لا يدخل ولا يمسح: يفتح مخزنَ الأب على حاله.
    clearInteractions(api);
    await accounts.switchTo(SavedAccount.primaryId);
    await tester.pumpAndSettle();
    expect(find.byType(GuardianShell), findsOneWidget);
    verifyNever(() => api.login(any()));
    expect(tokens, {null: '1|father', son: '2|son'});
    expect(await databases[null]!.readAppState(SessionController.usernameKey), 'guardian1000');

    await accounts.switchTo(son);
    await tester.pumpAndSettle();
    expect(find.byType(StudentShell), findsOneWidget);
    verifyNever(() => api.login(any()));
  });

  testWidgets('going back from "add account" returns to the account that was open', (tester) async {
    await launch(tester);
    await signIn(tester, 'guardian1000');

    await accounts.addAccount();
    await tester.pumpAndSettle();
    final abandoned = accounts.currentId;

    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();

    expect(find.byType(GuardianShell), findsOneWidget);
    expect(accounts.accounts, hasLength(1));
    // ما تُرك نصفَ مفتوح لا يبقى له أثرٌ على الجهاز.
    expect(forgotten, [abandoned]);
  });

  testWidgets('adding an account already on the phone opens the saved one instead of a copy', (tester) async {
    await launch(tester);
    await signIn(tester, 'guardian1000');

    await accounts.addAccount();
    await tester.pumpAndSettle();
    await signIn(tester, 'guardian1000');

    expect(find.byType(GuardianShell), findsOneWidget);
    expect(accounts.currentId, SavedAccount.primaryId);
    expect(accounts.accounts, hasLength(1));
  });

  testWidgets('signing out of one account moves to the other, which is still signed in', (tester) async {
    await launch(tester);
    await signIn(tester, 'guardian1000');
    await accounts.addAccount();
    await tester.pumpAndSettle();
    await signIn(tester, 'student1001');
    final son = accounts.currentId;

    await accounts.current.session.signOut();
    await tester.pumpAndSettle();

    expect(find.byType(GuardianShell), findsOneWidget);
    expect(accounts.accounts.map((a) => a.id), [SavedAccount.primaryId]);
    expect(tokens.containsKey(son), isFalse);
    expect(forgotten, contains(son));
  });

  /// 🔄 1.3.0 — أستاذٌ ومشرفٌ باسم دخولٍ واحد: حسابان على الجهاز، لكلٍّ مخزنُه وطابورُه.
  testWidgets('one login saved under two roles switches between them, each with its own queue', (tester) async {
    // دؤّارُ «قيدَ الإرسال» يدور ما دام حوارُ الصفة مفتوحاً، فلا يستقرّ الإطار.
    Future<void> submit() async {
      final fields = find.byType(TextFormField);
      await tester.enterText(fields.at(0), 'ahmad');
      await tester.enterText(fields.at(1), 'secret-pass');
      await tester.testTextInput.receiveAction(TextInputAction.done);
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 300));
      expect(find.text('الدخول بصفة'), findsOneWidget);
    }

    await launch(tester);
    await submit();
    await tester.tap(find.text('الأستاذ'));
    await tester.pumpAndSettle();
    expect(find.byType(TeacherShell), findsOneWidget);
    final teacher = accounts.currentId;
    expect(teacher, SavedAccount.primaryId);
    await databases[null]!.into(databases[null]!.pendingOperations).insert(PendingOperationsCompanion.insert(
          opUuid: 'teacher-op',
          sequence: 1,
          type: 'attendance.take',
          payload: '{}',
          createdAt: DateTime(2026, 11, 10),
        ));

    await accounts.addAccount();
    await tester.pumpAndSettle();
    // الإدارةُ أوّلاً: الأستاذُ محفوظٌ لهذا الاسم من قبل.
    await submit();
    final options = tester.widgetList<SimpleDialogOption>(find.byType(SimpleDialogOption)).toList();
    expect((options.first.child! as Text).data, 'الإدارة');
    expect((options.last.child! as Text).data, contains('محفوظ على الجهاز'));
    await tester.tap(find.text('الإدارة'));
    await tester.pumpAndSettle();

    expect(find.byType(DesktopShell), findsOneWidget);
    final admin = accounts.currentId;
    expect(admin, isNot(teacher));
    expect(accounts.accounts.map((a) => a.surface), ['admin', 'teacher']);
    expect(await databases[admin]!.pendingOperations.count().getSingle(), 0);

    clearInteractions(api);
    await accounts.switchTo(teacher);
    await tester.pumpAndSettle();
    expect(find.byType(TeacherShell), findsOneWidget);
    verifyNever(() => api.login(any()));
    expect(await databases[null]!.pendingOperations.count().getSingle(), 1);

    // الخروجُ من الأستاذ يُبقي الإدارةَ ويفتحها — ودورةُ مزامنتها تُوقَف فلا يبقى مؤقّتُها بعد الاختبار.
    await accounts.current.session.signOut();
    await tester.pumpAndSettle();
    expect(find.byType(DesktopShell), findsOneWidget);
    accounts.current.stopSync();
  });

  /// 🔄 1.3.0 — كانت `401` تُزيل الحسابَ من القائمة، فيُحذف ملفُّه وطابورُه عند أوّل تبديل.
  group('an expired session (401)', () {
    Future<String> twoAccountsWithQueuedWork(WidgetTester tester) async {
      await launch(tester);
      await signIn(tester, 'guardian1000');
      await accounts.addAccount();
      await tester.pumpAndSettle();
      await signIn(tester, 'student1001');
      final son = accounts.currentId;
      await databases[son]!.into(databases[son]!.pendingOperations).insert(PendingOperationsCompanion.insert(
            opUuid: 'op-1',
            sequence: 1,
            type: 'excuse.submit',
            payload: '{}',
            createdAt: DateTime(2026, 11, 10),
          ));

      return son;
    }

    testWidgets('keeps the account, its store and its queue, even after switching away', (tester) async {
      final son = await twoAccountsWithQueuedWork(tester);

      await accounts.current.session.handleSessionEnded();
      await tester.pumpAndSettle();

      // يبقى على شاشة الدخول باسمه معبّأً، لا ينتقل إلى الحساب الآخر.
      expect(accounts.currentId, son);
      expect(find.byType(LoginScreen), findsOneWidget);
      expect(find.text('student1001'), findsOneWidget);
      expect(find.text('إزالة هذا الحساب من الجهاز'), findsOneWidget);
      expect(accounts.accounts.map((a) => a.id), contains(son));
      expect(registryFile, contains('needs_sign_in'));

      await accounts.switchTo(SavedAccount.primaryId);
      await tester.pumpAndSettle();
      expect(find.byType(GuardianShell), findsOneWidget);
      expect(forgotten, isNot(contains(son)));

      // يعود فيدخل بكلمة المرور، فيجد طابورَه.
      await accounts.switchTo(son);
      await tester.pumpAndSettle();
      expect(find.byType(LoginScreen), findsOneWidget);
      await signIn(tester, 'student1001');
      expect(find.byType(StudentShell), findsOneWidget);
      expect(await databases[son]!.pendingOperations.count().getSingle(), 1);
      expect(accounts.accounts.firstWhere((a) => a.id == son).needsSignIn, isFalse);
    });

    testWidgets('closes whatever was open over the surface', (tester) async {
      await twoAccountsWithQueuedWork(tester);
      showAccountsSheet(tester.element(find.byType(StudentShell)), accounts);
      await tester.pumpAndSettle();
      expect(find.text('الحسابات على هذا الجهاز'), findsOneWidget);

      await accounts.current.session.handleSessionEnded();
      await tester.pumpAndSettle();

      expect(find.byType(LoginScreen), findsOneWidget);
      expect(find.text('الحسابات على هذا الجهاز'), findsNothing);
    });

    testWidgets('survives a restart of the app', (tester) async {
      final son = await twoAccountsWithQueuedWork(tester);
      await accounts.current.session.handleSessionEnded();
      await tester.pumpAndSettle();

      final saved = registryFile;
      await accounts.registry.load();
      expect(registryFile, saved);
      expect(accounts.registry.byId(son)?.needsSignIn, isTrue);
      expect(forgotten, isEmpty);
    });

    testWidgets('a locked account is still removed from the device', (tester) async {
      final son = await twoAccountsWithQueuedWork(tester);

      await accounts.current.session.handleAccountLocked('هذا الحساب مقفل.');
      await tester.pumpAndSettle();

      expect(accounts.accounts.map((a) => a.id), isNot(contains(son)));
    });

    testWidgets('removing it by hand warns about the queue and wipes it', (tester) async {
      final son = await twoAccountsWithQueuedWork(tester);
      await accounts.current.session.handleSessionEnded();
      await tester.pumpAndSettle();

      await tester.tap(find.text('إزالة هذا الحساب من الجهاز'));
      await tester.pumpAndSettle();
      expect(find.textContaining('1 عملية'), findsOneWidget);
      await tester.tap(find.text('إزالة'));
      await tester.pumpAndSettle();

      expect(accounts.accounts.map((a) => a.id), [SavedAccount.primaryId]);
      expect(find.byType(GuardianShell), findsOneWidget);
      expect(forgotten, contains(son));
    });
  });
}
