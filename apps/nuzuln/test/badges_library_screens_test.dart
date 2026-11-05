import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
import 'package:nuzuln/src/features/student/di/app_scope.dart';
import 'package:nuzuln/src/features/student/screens/home_screen.dart';
import 'package:nuzuln/src/widgets/achievements_view.dart';
import 'package:nuzuln/src/widgets/library_view.dart';
import 'package:retrofit/retrofit.dart';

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

Widget _wrap(AppDependencies dependencies, Widget home) => AppScope(
      dependencies: dependencies,
      child: MousqeApp(theme: MousqeTheme.light(), home: home),
    );

final _today = DateTime.now().toIso8601String().substring(0, 10);

Map<String, dynamic> _cabinet() => {
      'data': {
        'earned': [
          {
            'uuid': 'a1',
            'badge': {'uuid': 'b-adab', 'name': 'الأكثر أدباً', 'icon': 'heart', 'tier': 'bronze', 'category': 'behavior', 'kind': 'period_leader', 'unit': 'ثناءً'},
            'scope': 'حلقة الفرقان',
            'value': 3,
            'awarded_on': _today,
          },
          {
            'uuid': 'a2',
            'badge': {'uuid': 'b-adab', 'name': 'الأكثر أدباً', 'icon': 'heart', 'tier': 'bronze', 'category': 'behavior', 'kind': 'period_leader'},
            'awarded_on': '2026-10-01',
          },
          {
            'uuid': 'a3',
            'badge': {'uuid': 'b-vol', 'name': 'متطوّع', 'icon': 'hand', 'tier': 'bronze', 'category': 'service', 'kind': 'manual', 'how': 'يمنحها الأستاذ أو المشرف تقديراً لعملٍ يستحقّها، ومعها كلمتُه.', 'holders': 4},
            'note': 'نظّف المصلّى',
            'awarded_by': 'الأستاذ خالد',
            'automatic': false,
            'awarded_on': '2026-10-02',
          },
        ],
        'next': [
          {'badge': {'uuid': 'b-juz5', 'name': 'خمسة أجزاء', 'icon': 'mushaf', 'kind': 'milestone', 'category': 'quran', 'unit': 'جزءاً'}, 'current': 3, 'threshold': 5, 'remaining': 2, 'percent': 60},
        ],
        'counts': {'behavior': 2, 'service': 1},
        'honour_wall': {
          'period': 'week',
          'from': '2026-10-24',
          'to': '2026-10-30',
          'entries': [
            {'award_uuid': 'w1', 'badge': 'الأكثر حفظاً', 'icon': 'mushaf', 'tier': 'bronze', 'student': 'عمر خالد'},
          ],
        },
      },
    };

Map<String, dynamic> _profile({bool withLoan = true}) => {
      'data': {
        'points': 33,
        'reader_level': {'index': 1, 'name': 'قارئ مثابر', 'next_at': 50, 'floor': 20, 'progress': 43},
        'books_read': 2,
        'pages_read': 320,
        'current': [
          if (withLoan)
            {'uuid': 'l1', 'book': {'uuid': 'bk1', 'code': 'ق1', 'title': 'جزيرة الكنز', 'author': 'ستيفنسون', 'pages': 160}, 'due_on': '2026-12-20', 'days_left': 2},
        ],
        'shelf': [
          {'uuid': 'l0', 'book': {'uuid': 'bk2', 'code': 'ق2', 'title': 'رحلات جليفر'}, 'returned_on': '2026-10-02', 'level': 'summary', 'level_label': 'تلخيص', 'points': 33},
        ],
        'challenges': [
          {'uuid': 'c1', 'title': 'أربعة كتب هذا الشهر', 'target_books': 4, 'books_done': 1, 'days_left': 6, 'reward_points': 20},
        ],
        'leaderboard': {
          'period': 'month',
          'levels': [
            {
              'level': 'إعدادي',
              'top': 5,
              'readers': 9,
              'entries': [
                {'rank': 1, 'name': 'عمر خالد', 'points': 80, 'books': 4},
                {'rank': 2, 'name': 'زيد محمود', 'points': 60, 'books': 3},
                {'rank': 3, 'name': 'بلال أحمد', 'points': 40, 'books': 2},
                {'rank': 4, 'name': 'حمزة سامر', 'points': 35, 'books': 2},
              ],
            },
          ],
          'me': {'level': 'إعدادي', 'rank': 7, 'of': 9, 'points': 33, 'books': 2},
        },
      },
    };

void main() {
  late AppDatabase db;
  late _MockApiClient api;
  late AppDependencies dependencies;

  setUpAll(() => registerFallbackValue(<String, dynamic>{}));

  setUp(() async {
    db = AppDatabase(NativeDatabase.memory());
    api = _MockApiClient();
    dependencies = await AppDependencies.create(
      endpoint: ServerEndpoint(fallbackBaseUrl: 'http://test.invalid/api/v1'),
      database: db,
      tokens: _MemoryTokenStore(),
      api: api,
    );
  });

  tearDown(() => db.close());

  testWidgets('the cabinet groups a repeated badge, shows the road ahead and the honour wall', (tester) async {
    when(api.studentBadges).thenAnswer((_) async => _response(_cabinet()));

    await tester.pumpWidget(_wrap(dependencies, AchievementsScreen(load: () async => (await dependencies.repository.badges()).ui)));
    await tester.pumpAndSettle();

    expect(find.text('3'), findsOneWidget, reason: 'ثلاثة أوسمة');
    // 🔄 1.2.1 — بلا أقسام: أبرزُ الأوسمة، ثم الأقربُ في الطريق.
    expect(find.text('أبرز الأوسمة'), findsOneWidget);
    expect(find.text('الأدب'), findsNothing);
    expect(find.text('×2'), findsOneWidget);
    expect(find.text('في الطريق'), findsOneWidget);
    expect(find.text('بقي 2 جزءاً'), findsOneWidget);

    await tester.scrollUntilVisible(find.text('عمر خالد'), 200, scrollable: find.byType(Scrollable).first);
    expect(find.text('جدار شرف الحلقة'), findsOneWidget);

    await tester.scrollUntilVisible(find.text('متطوّع'), -200, scrollable: find.byType(Scrollable).first);
    await tester.tap(find.text('متطوّع'));
    await tester.pumpAndSettle();
    // صفحةُ الوسام: كيف يُنال، ومتى نِيل بكلمة مانحه، وكم طالباً ناله.
    expect(find.text('كيف يُنال'), findsOneWidget);
    expect(find.text('يمنحها الأستاذ أو المشرف تقديراً لعملٍ يستحقّها، ومعها كلمتُه.'), findsOneWidget);
    await tester.dragUntilVisible(find.text('ناله 4 طلاب في المعهد.'), find.byType(ListView).last, const Offset(0, -200));
    expect(find.text('«نظّف المصلّى» — الأستاذ خالد'), findsOneWidget);
  });

  testWidgets('my library shows the reader level, the due countdown, the shelf and my rank outside the top', (tester) async {
    when(api.studentLibrary).thenAnswer((_) async => _response(_profile()));

    await tester.pumpWidget(_wrap(dependencies, LibraryScreen(load: () async => (await dependencies.repository.library()).ui)));
    await tester.pumpAndSettle();

    expect(find.text('قارئ مثابر'), findsOneWidget);
    expect(find.text('بقي 17 نقطة على المستوى التالي'), findsOneWidget);
    expect(find.text('بقي يومان'), findsOneWidget);
    expect(find.text('جزيرة الكنز'), findsWidgets);

    // 🔄 1.2.1 — أبوابٌ تحمل أخبارها، وكلُّ بابٍ يفتح صفحته.
    expect(find.text('المرتبة 7 من 9'), findsOneWidget);
    expect(find.textContaining('أربعة كتب هذا الشهر'), findsOneWidget);

    await tester.ensureVisible(find.text('لوحة التميّز'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('لوحة التميّز'));
    await tester.pumpAndSettle();
    await tester.dragUntilVisible(find.textContaining('أنت في المرتبة 7 من 9'), find.byType(ListView).last, const Offset(0, -200));
    expect(find.text('عمر خالد'), findsOneWidget);
    expect(find.text('حمزة سامر'), findsOneWidget);

    tester.state<NavigatorState>(find.byType(Navigator).last).pop();
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('تحدّيات القراءة'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('تحدّيات القراءة'));
    await tester.pumpAndSettle();
    expect(find.text('أربعة كتب هذا الشهر'), findsOneWidget);
  });

  testWidgets('a badge earned this week is announced on the home screen', (tester) async {
    when(api.studentStanding).thenAnswer(
      (_) async => _response({
        'data': {'circle_name': 'حلقة الفرقان', 'rank': 3, 'peers': 12, 'rate': 90, 'points': 40},
      }),
    );
    when(api.studentBadges).thenAnswer((_) async => _response(_cabinet()));

    await tester.pumpWidget(_wrap(dependencies, const HomeScreen()));
    await tester.pumpAndSettle();

    expect(find.text('وسامٌ جديد'), findsOneWidget);
    expect(find.text('الأكثر أدباً'), findsOneWidget);
    expect(find.text('أوسمتي'), findsOneWidget);
  });
}
