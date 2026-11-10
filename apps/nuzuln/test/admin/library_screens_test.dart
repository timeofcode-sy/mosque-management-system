import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:nuzuln/src/features/admin/di/app_scope.dart';
import 'package:nuzuln/src/features/admin/screens/library/library_doors.dart';
import 'package:nuzuln/src/features/admin/screens/library_screen.dart';
import 'package:nuzuln/src/features/admin/state/institute_switcher.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
import 'package:retrofit/retrofit.dart';

import 'support/snapshots.dart';

class _MockApiClient extends Mock implements ApiClient {}

class _MemoryTokenStore implements TokenStore {
  String? token = '12|secret';

  @override
  Future<String?> readToken() async => token;

  @override
  Future<void> saveToken(String value) async => token = value;

  @override
  Future<void> clearToken() async => token = null;

  @override
  Future<String> deviceUuid() async => 'device-1';
}

HttpResponse<dynamic> _response(Object? data) => HttpResponse(data, Response(requestOptions: RequestOptions(), data: data));

const _shelf = {'uuid': 'shelf-1', 'name': 'قصص', 'color': '#7D0A0A', 'base_points': 10, 'is_reference': false, 'books_count': 1};

const _book = {
  'uuid': 'book-1',
  'code': 'ق1',
  'title': 'جزيرة الكنز',
  'author': 'ستيفنسون',
  'pages': 160,
  'copies': 2,
  'loanable': true,
  'age_min': 10,
  'age_max': 16,
  'notes': 'مناسبٌ لليافعين',
  'cover_path': null,
  'shelf': {'uuid': 'shelf-1', 'name': 'قصص', 'color': '#7D0A0A'},
  'available': 1,
};

const _openLoan = {
  'uuid': 'loan-1',
  'book': _book,
  'student_uuid': 'student-1',
  'student': 'أحمد قاسم',
  'loaned_on': '2026-11-01',
  'due_on': '2026-11-09',
  'days_left': 2,
  'overdue': false,
};

const _returnedLoan = {
  'uuid': 'loan-2',
  'book': _book,
  'student_uuid': 'student-1',
  'student': 'أحمد قاسم',
  'loaned_on': '2026-10-01',
  'returned_on': '2026-10-10',
  'level': 'summary',
  'level_label': 'تلخيص',
  'on_time': true,
  'points': 33,
  'notes': 'لخّصه جيداً',
};

Map<String, dynamic> _overview({bool enabled = true}) => {
      'enabled': enabled,
      'settings': {
        'enabled': enabled,
        'default_loan_days': 14,
        'max_active_loans': 2,
        'count_in_total': true,
        'points': {
          'level_multiplier': {'returned': 0, 'read': 1, 'summary': 2, 'activity': 3.5},
          'pages_per_point': 20,
          'pages_cap': 20,
          'on_time': 5,
        },
        'reader_levels': [20, 50, 100],
        'leaderboard': {'names': true, 'top_default': 4, 'top_per_level': <dynamic>[]},
      },
      'badges': {'week_ends_on': 4, 'notify': true},
      'levels': ['تمهيدي', 'ابتدائي'],
      'next_book_code': '9',
      'counts': enabled ? {'loanable': 7, 'reference': 0, 'active': 1, 'overdue': 0, 'readers': 3} : null,
      'shelves': [_shelf],
    };

const _hub = {
  'month': {'books': 3, 'pages': 1604},
  'due_soon': [_openLoan],
  'recent': [_returnedLoan],
  'popular': [
    {..._book, 'reads_count': 2},
  ],
  'leaders': [
    {'rank': 1, 'student_uuid': 'student-1', 'name': 'أحمد قاسم', 'points': 34, 'books': 2, 'is_me': false, 'level': 'ابتدائي'},
  ],
  'challenge': {'title': 'أربعة كتب', 'completions_count': 0},
  'recent_readers': [
    {'uuid': 'student-1', 'name': 'أحمد قاسم', 'first_name': 'أحمد', 'registration_no': '1001'},
  ],
};

ReturnPointsJson _points(num total, num onTime) => {'base': 10, 'multiplier': 1, 'level': 10, 'pages': 8, 'on_time': onTime, 'total': total};

typedef ReturnPointsJson = Map<String, dynamic>;

/// أبوابُ المكتبة في برنامج الإدارة — 1.2.3: ما في اللوحة موجودٌ هنا، والطلبُ يحمل حقولَها كلَّها.
void main() {
  late AppDatabase db;
  late _MockApiClient api;
  late AppDependencies dependencies;

  setUpAll(() {
    registerFallbackValue(<String, dynamic>{});
  });

  setUp(() {
    db = AppDatabase(NativeDatabase.memory());
    api = _MockApiClient();

    when(() => api.libraryOverview()).thenAnswer((_) async => _response({'data': _overview()}));
    when(() => api.libraryHub()).thenAnswer((_) async => _response({'data': _hub}));
    when(() => api.libraryBooks(any(), any(), any(), any(), any(), any(), any())).thenAnswer(
      (_) async => _response({
        'data': [_book],
        'meta': {'current_page': 1, 'last_page': 1},
      }),
    );
    when(() => api.libraryLoans(any(), any(), any(), any())).thenAnswer((invocation) async {
      final returned = invocation.positionalArguments.first == 'returned';

      return _response({
        'data': [returned ? _returnedLoan : _openLoan],
        'meta': {'current_page': 1, 'last_page': 1},
      });
    });
  });

  tearDown(() => db.close());

  Future<void> boot(List<String> permissions) async {
    final tokens = _MemoryTokenStore();
    final engine = SyncEngine(db: db, apiClient: api, app: 'admin_desktop', deviceUuid: 'device-1');
    final session = SessionController(
      db: db,
      apiClient: api,
      tokenStore: tokens,
      deviceUuid: 'device-1',
      app: 'admin_desktop',
      appLabel: 'إدارة المعهد',
      activeInstitute: ActiveInstitute(),
    );
    final sync = SyncController(engine: engine, session: session);

    when(() => api.bootstrap()).thenAnswer((_) async => _response(bootstrapBody(permissions: permissions)));

    dependencies = AppDependencies(
      endpoint: ServerEndpoint(fallbackBaseUrl: 'http://test.invalid/api/v1'),
      db: db,
      tokenStore: tokens,
      apiClient: api,
      syncEngine: engine,
      session: session,
      sync: sync,
      institutes: InstituteSwitcher(session: session, sync: sync),
      circles: CircleRepository(db: db, syncEngine: engine),
      students: StudentRepository(db: db, syncEngine: engine),
      catalog: CatalogRepository(db: db, apiClient: api),
      admin: AdminRepository(apiClient: api),
      content: InstituteContentRepository(db: db, apiClient: api),
      stats: StatsRepository(db: db),
      conflicts: ConflictRepository(apiClient: api),
      media: testMedia(db, engine),
    );

    await session.restore();
  }

  /// طلباتُ الباب متتالية، فتُمرَّر إطاراتٌ حتى تصل كلُّها.
  Future<void> flush(WidgetTester tester) async {
    for (var frame = 0; frame < 12; frame++) {
      await tester.pump(const Duration(milliseconds: 50));
    }
  }

  Future<void> pump(WidgetTester tester, Widget screen) async {
    // عرضُ هاتف: الأبوابُ هنا تُبنى له أولاً.
    tester.view.physicalSize = const Size(420, 1600);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      AppScope(
        dependencies: dependencies,
        child: MousqeApp(theme: MousqeTheme.light(density: NzDensity.desktop), home: screen),
      ),
    );
    await flush(tester);
  }

  Future<void> settle(WidgetTester tester) async {
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 15));
  }

  testWidgets('the hub opens all six doors and carries the panel news', (tester) async {
    await boot(SeededRoles.admin);
    await pump(tester, const LibraryScreen());

    for (final door in ['مكتب الإعارة', 'الفهرس', 'القرّاء ولوحة التميّز', 'تحدّيات القراءة', 'الأرشيف', 'الإعدادات']) {
      expect(find.text(door, skipOffstage: false), findsOneWidget, reason: door);
    }

    expect(find.textContaining('هذا الشهر: 3 كتاباً قُرئت', skipOffstage: false), findsOneWidget);
    expect(find.text('«أربعة كتب» · 0 أتمّوه', skipOffstage: false), findsOneWidget);
    expect(find.text('الأول هذا الشهر: أحمد قاسم', skipOffstage: false), findsOneWidget);

    await settle(tester);
  });

  testWidgets('settings stay with whoever manages them', (tester) async {
    await boot([...SeededRoles.supervisor, 'library.manage']);
    await pump(tester, const LibraryScreen());

    expect(find.text('الإعدادات', skipOffstage: false), findsNothing);
    expect(find.text('مكتب الإعارة', skipOffstage: false), findsOneWidget);

    await settle(tester);
  });

  testWidgets('an institute manager can switch a disabled library on from the app', (tester) async {
    when(() => api.libraryOverview()).thenAnswer((_) async => _response({'data': _overview(enabled: false)}));
    await boot(SeededRoles.admin);
    await pump(tester, const LibraryScreen());

    expect(find.text('تفعيل المكتبة'), findsOneWidget);
    verifyNever(() => api.libraryHub());

    await settle(tester);
  });

  testWidgets('editing a book keeps its ages and notes', (tester) async {
    when(() => api.updateLibraryBook(any(), any())).thenAnswer((_) async => _response({'data': _book}));
    await boot(SeededRoles.admin);
    await pump(tester, const LibraryDoorPage(door: LibraryDoor.catalog));

    await tester.tap(find.text('جزيرة الكنز').first);
    await flush(tester);

    expect(find.text('تعديل بيانات الكتاب'), findsOneWidget);
    expect(find.text('مناسبٌ لليافعين'), findsOneWidget);

    await tester.tap(find.byKey(const ValueKey('save-book')));
    await flush(tester);

    final body = verify(() => api.updateLibraryBook('book-1', captureAny())).captured.single as Map<String, dynamic>;

    expect(body['age_min'], 10);
    expect(body['age_max'], 16);
    expect(body['notes'], 'مناسبٌ لليافعين');

    await settle(tester);
  });

  testWidgets('the hub button opens a new book form with the next code', (tester) async {
    await boot(SeededRoles.admin);
    await pump(tester, const LibraryDoorPage(door: LibraryDoor.catalog, startNew: true));
    await flush(tester);

    expect(find.text('إضافة كتاب جديد'), findsOneWidget);
    expect(find.widgetWithText(TextField, '9'), findsOneWidget);

    await settle(tester);
  });

  testWidgets('a return shows its points before it is confirmed', (tester) async {
    when(() => api.libraryLoanPreview('loan-1')).thenAnswer(
      (_) async => _response({
        'data': {
          'on_time': true,
          'levels': [
            {'value': 'returned', 'label': 'إرجاع دون تقييم', 'multiplier': 0, 'on_time': _points(0, 0), 'late': _points(0, 0)},
            {'value': 'read', 'label': 'قراءة وفهم', 'multiplier': 1, 'on_time': _points(23, 5), 'late': _points(18, 0)},
          ],
        },
      }),
    );
    await boot(SeededRoles.admin);
    await pump(tester, const LibraryDoorPage(door: LibraryDoor.desk));

    await tester.ensureVisible(find.text('إرجاع'));
    await tester.tap(find.text('إرجاع'));
    await flush(tester);

    expect(tester.widget<Text>(find.byKey(const ValueKey('return-total'))).data, '23');

    await tester.tap(find.text('التزم بموعد الإرجاع'));
    await tester.pump(const Duration(milliseconds: 100));

    expect(tester.widget<Text>(find.byKey(const ValueKey('return-total'))).data, '18');

    await settle(tester);
  });

  testWidgets('the leaderboard marks what students cannot see', (tester) async {
    when(() => api.libraryLeaderboard(any())).thenAnswer(
      (_) async => _response({
        'data': {
          'period': 'month',
          'names': true,
          'levels': [
            {
              'level': 'ابتدائي',
              'top': 6,
              'readers': 6,
              'entries': [
                for (var rank = 1; rank <= 6; rank++) {'rank': rank, 'student_uuid': 's$rank', 'name': 'قارئ $rank', 'points': 40 - rank, 'books': 2},
              ],
            },
          ],
        },
      }),
    );
    await boot(SeededRoles.admin);
    await pump(tester, const LibraryDoorPage(door: LibraryDoor.readers));

    expect(find.text('6 قارئاً · يرى الطلابُ أوّل 4'), findsOneWidget);
    expect(find.text('لا يرى الطلابُ ما تحت هذا الخطّ'), findsOneWidget);

    await tester.tap(find.text('كلّ الوقت'));
    await tester.pump(const Duration(milliseconds: 100));

    verify(() => api.libraryLeaderboard('all')).called(1);

    await settle(tester);
  });

  testWidgets('a challenge is created from the app', (tester) async {
    when(() => api.libraryChallenges()).thenAnswer((_) async => _response({'data': <dynamic>[]}));
    when(() => api.storeLibraryChallenge(any())).thenAnswer((_) async => _response({'data': <String, dynamic>{}}));
    await boot(SeededRoles.admin);
    await pump(tester, const LibraryDoorPage(door: LibraryDoor.challenges));

    await tester.tap(find.byKey(const ValueKey('new-challenge')));
    await flush(tester);
    await tester.enterText(find.byKey(const ValueKey('challenge-title')), 'أربعة كتب في رمضان');
    await tester.tap(find.text('حفظ'));
    await flush(tester);

    final body = verify(() => api.storeLibraryChallenge(captureAny())).captured.single as Map<String, dynamic>;

    expect(body['title'], 'أربعة كتب في رمضان');
    expect(body['target_books'], 4);
    expect(body['reward_points'], 20);

    await settle(tester);
  });

  testWidgets('the archive corrects a level and can cancel the loan', (tester) async {
    when(() => api.correctLibraryLoan(any(), any())).thenAnswer((_) async => _response({'data': _returnedLoan}));
    await boot(SeededRoles.admin);
    await pump(tester, const LibraryDoorPage(door: LibraryDoor.archive));

    expect(find.text('لخّصه جيداً'), findsOneWidget);

    await tester.tap(find.text('تصحيح'));
    await flush(tester);

    expect(find.text('إلغاء الإعارة'), findsOneWidget);

    await tester.tap(find.text('قراءة وفهم'));
    await tester.pump();
    await tester.tap(find.text('حفظ'));
    await flush(tester);

    final body = verify(() => api.correctLibraryLoan('loan-2', captureAny())).captured.single as Map<String, dynamic>;

    expect(body['level'], 'read');
    expect(body['on_time'], true);

    await settle(tester);
  });

  testWidgets('settings save every value the panel saves', (tester) async {
    when(() => api.updateLibrarySettings(any())).thenAnswer((_) async => _response({'data': _overview()}));
    await boot(SeededRoles.admin);
    await pump(tester, const LibraryDoorPage(door: LibraryDoor.settings));

    final save = find.byKey(const ValueKey('save-library-settings'));
    await tester.scrollUntilVisible(save, 400, scrollable: find.descendant(of: find.byType(ListView), matching: find.byType(Scrollable)).first);
    await tester.pump();
    await tester.tap(save);
    await flush(tester);

    final body = verify(() => api.updateLibrarySettings(captureAny())).captured.single as Map<String, dynamic>;
    final library = body['library'] as Map<String, dynamic>;

    expect(library['default_loan_days'], 14);
    expect((library['points'] as Map)['pages_per_point'], 20);
    expect((library['points'] as Map)['level_multiplier'], {'returned': 0, 'read': 1, 'summary': 2, 'activity': 3.5});
    expect(library['reader_levels'], [20, 50, 100]);
    expect((library['leaderboard'] as Map)['top_default'], 4);
    expect(body['badges'], {'week_ends_on': 4, 'notify': true});

    await settle(tester);
  });
}
