import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:nuzuln/src/features/student/di/app_scope.dart';
import 'package:nuzuln/src/features/student/screens/announcements_screen.dart';
import 'package:nuzuln/src/features/student/screens/attendance_screen.dart';
import 'package:nuzuln/src/features/student/screens/home_screen.dart';
import 'package:nuzuln/src/features/student/screens/progress_screen.dart';
import 'package:nuzuln/src/features/student/screens/student_shell.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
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

HttpResponse<dynamic> _response(Object? data) =>
    HttpResponse(data, Response(requestOptions: RequestOptions(), data: data));

DioException _offline() => DioException.connectionError(
      requestOptions: RequestOptions(),
      reason: 'no route to host',
    );

Map<String, dynamic> _standing({int? rank = 5, double? rate = 87.5, int peers = 20}) => {
      'data': {
        'circle_name': 'حلقة أبي بن كعب',
        'rank': rank,
        'peers': peers,
        'rate': rate,
        'points': 42,
      },
    };

Widget _wrap(AppDependencies dependencies, Widget home) => AppScope(
      dependencies: dependencies,
      child: MousqeApp(theme: MousqeTheme.light(), home: home),
    );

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

  group('الرئيسية', () {
    testWidgets('the rank is shown as a position out of a total', (tester) async {
      when(api.studentStanding).thenAnswer((_) async => _response(_standing()));

      await tester.pumpWidget(_wrap(dependencies, const HomeScreen()));
      await tester.pumpAndSettle();

      expect(find.text('ترتيبي في الحلقة'), findsOneWidget);
      expect(find.text('5'), findsOneWidget);
      expect(find.text('من 20 طالباً'), findsOneWidget);
      expect(find.text('87.5%'), findsOneWidget);
      expect(find.textContaining('حلقة أبي بن كعب'), findsOneWidget);
    });

    /// 🔑 قاعدةُ م.6.6 على السطح الذي يقرؤه صاحبُها.
    testWidgets('an unmeasured rank says so instead of calling him last', (tester) async {
      when(api.studentStanding)
          .thenAnswer((_) async => _response(_standing(rank: null, rate: null)));

      await tester.pumpWidget(_wrap(dependencies, const HomeScreen()));
      await tester.pumpAndSettle();

      expect(find.text('لم يُقَس بعد'), findsOneWidget);
      // النسبةُ والرتبةُ كلتاهما «—»: لا صفرٌ ولا «الأخير».
      expect(find.text('—'), findsNWidgets(2));
      expect(find.textContaining('0.0%'), findsNothing);
    });

    testWidgets('a student in no circle is told so, not shown a rank of zero', (tester) async {
      when(api.studentStanding).thenAnswer(
        (_) async => _response({
          'data': {'circle_name': null, 'rank': null, 'peers': 0, 'rate': null, 'points': 0},
        }),
      );

      await tester.pumpWidget(_wrap(dependencies, const HomeScreen()));
      await tester.pumpAndSettle();

      expect(find.text('لست في حلقةٍ جارية'), findsOneWidget);
    });

    /// 🔑 القاعدةُ التي رُفعت إلى `mousqe_ui` في هذه المرحلة.
    testWidgets('a snapshot served offline announces that it is stale', (tester) async {
      when(api.studentStanding).thenAnswer((_) async => _response(_standing()));
      await tester.pumpWidget(_wrap(dependencies, const HomeScreen()));
      await tester.pumpAndSettle();

      when(api.studentStanding).thenThrow(_offline());

      await tester.pumpWidget(
        _wrap(dependencies, const HomeScreen(key: ValueKey('reopened'))),
      );
      await tester.pumpAndSettle();

      expect(find.textContaining('لا اتصال'), findsOneWidget);
      expect(find.textContaining('آخر تحديث'), findsOneWidget);
    });
  });

  group('حضوري', () {
    testWidgets('a record is dated by its session, not by when it was written', (tester) async {
      when(api.studentAttendance).thenAnswer(
        (_) async => _response({
          'summary': {'present': 5, 'absent': 1, 'late': 0, 'excused': 0, 'total': 6, 'rate': 83.3},
          'trend': [
            {'date': '2026-09-07', 'rate': 100, 'sessions': 1},
            {'date': '2026-09-08', 'rate': null, 'sessions': 0},
          ],
          'recent': [
            {
              'uuid': 'att-1',
              'status': 'late',
              'late_minutes': 12,
              'note': null,
              'recorded_at': '2026-09-10T09:00:00.000000Z',
              'session_date': '2026-09-09',
            },
          ],
        }),
      );

      await tester.pumpWidget(_wrap(dependencies, const AttendanceScreen()));
      await tester.pumpAndSettle();

      // 2026-09-09 أربعاء، ويومُ الكتابة خميس.
      expect(find.textContaining('الأربعاء'), findsOneWidget);
      expect(find.textContaining('الخميس'), findsNothing);
      expect(find.text('متأخر'), findsOneWidget);
    });

    // في الميدان: «غائب بعذر» على سطرين كانت أطولَ من جاراتها، والخطُّ الكبير يزيد الفرق.
    for (final scale in [1.0, 1.3, 2.0]) {
      testWidgets('at text scale $scale the summary cards of a row share one height', (tester) async {
        tester.view.physicalSize = const Size(393, 873);
        tester.view.devicePixelRatio = 1;
        tester.platformDispatcher.textScaleFactorTestValue = scale;
        addTearDown(tester.view.reset);
        addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

        when(api.studentAttendance).thenAnswer(
          (_) async => _response({
            'summary': {'present': 8, 'absent': 3, 'late': 1, 'excused': 2, 'total': 14, 'rate': 75.0},
            'trend': <dynamic>[],
            'recent': <dynamic>[],
          }),
        );
        await tester.pumpWidget(_wrap(dependencies, const AttendanceScreen()));
        await tester.pumpAndSettle();

        expect(tester.takeException(), isNull);

        double top(String label) => tester.getTopLeft(find.widgetWithText(StatCard, label)).dy;
        double height(String label) => tester.getSize(find.widgetWithText(StatCard, label)).height;

        // الصفُّ الواحد بارتفاعٍ واحد، ضاق فانقسم أو بقي.
        for (final pair in [('حاضر', 'غائب'), ('متأخّر', 'بعذر'), ('نسبتي', 'الجلسات')]) {
          expect(top(pair.$1), top(pair.$2), reason: '$pair');
          expect(height(pair.$1), height(pair.$2), reason: '$pair');
        }
      });
    }

    testWidgets('an empty record is explained, not left blank', (tester) async {
      when(api.studentAttendance).thenAnswer(
        (_) async => _response({
          'summary': {'present': 0, 'absent': 0, 'late': 0, 'excused': 0, 'total': 0, 'rate': null},
          'trend': <dynamic>[],
          'recent': <dynamic>[],
        }),
      );

      await tester.pumpWidget(_wrap(dependencies, const AttendanceScreen()));
      await tester.pumpAndSettle();

      expect(find.textContaining('لا سجلَّ حضورٍ بعد'), findsOneWidget);
    });
  });

  group('حفظي', () {
    /// درسُ م.7.4: الخريطةُ الفارغة تخرج من PHP مصفوفةً، والشاشةُ تقول ذلك ولا
    /// تسقط.
    testWidgets('an empty progress map is explained, not thrown at', (tester) async {
      when(api.studentProgress).thenAnswer((_) async => _response({'data': <dynamic>[]}));
      when(api.studentRecitations).thenAnswer((_) async => _response({'data': <dynamic>[]}));

      await tester.pumpWidget(_wrap(dependencies, const ProgressScreen()));
      await tester.pumpAndSettle();

      // الشريطُ يبقى (بلا جزءٍ محفوظ)، وتحته سجلٌّ فارغٌ يقول ذلك.
      expect(find.text('أجزائي'), findsOneWidget);
      expect(find.textContaining('لم يُسجَّل تسميعٌ'), findsOneWidget);
    });

    testWidgets('the exams sit under the recitation log with their verdict', (tester) async {
      when(api.studentProgress).thenAnswer((_) async => _response({'data': <String, dynamic>{}}));
      when(api.studentRecitations).thenAnswer((_) async => _response({'data': <dynamic>[]}));
      when(api.studentExams).thenAnswer(
        (_) async => _response({
          'data': [
            {'uuid': 'e1', 'juz': 30, 'score': 92, 'passed': true, 'examined_on': '2026-10-20', 'teacher_name': 'أبو مازن'},
            {'uuid': 'e2', 'juz': 29, 'score': 60, 'passed': false, 'examined_on': '2026-10-10', 'notes': 'يُعاد'},
          ],
          'pass_mark': 80,
        }),
      );

      await tester.pumpWidget(_wrap(dependencies, const ProgressScreen()));
      await tester.pumpAndSettle();

      expect(find.text('الاختبارات'), findsOneWidget);
      expect(find.text('الجزء 30 · 92 من 100'), findsOneWidget);
      expect(find.text('ناجح'), findsOneWidget);
      expect(find.text('لم ينجح'), findsOneWidget);
      expect(find.text('يُعاد'), findsOneWidget);
    });
  });

  group('الإعلانات', () {
    testWidgets('an announcement aimed at the circle is badged as such', (tester) async {
      when(api.studentAnnouncements).thenAnswer(
        (_) async => _response({
          'data': [
            {
              'uuid': 'a1',
              'title': 'مسابقة حفظ',
              'body': 'التسجيل عند أستاذ الحلقة.',
              'scope': 'circle',
              'published_at': null,
            },
            {
              'uuid': 'a2',
              'title': 'انتظام الدوام',
              'body': 'الحضور قبل الحصّة بعشر دقائق.',
              'scope': 'all',
              'published_at': null,
            },
          ],
        }),
      );

      await tester.pumpWidget(_wrap(dependencies, const AnnouncementsScreen()));
      await tester.pumpAndSettle();

      expect(find.text('مسابقة حفظ'), findsOneWidget);
      expect(find.text('انتظام الدوام'), findsOneWidget);
      // الشارةُ على إعلان الحلقة وحده.
      expect(find.text('لحلقتي'), findsOneWidget);
    });

    testWidgets('no announcements is a sentence, not a blank page', (tester) async {
      when(api.studentAnnouncements).thenAnswer((_) async => _response({'data': <dynamic>[]}));

      await tester.pumpWidget(_wrap(dependencies, const AnnouncementsScreen()));
      await tester.pumpAndSettle();

      expect(find.textContaining('لا إعلاناتٍ بعد'), findsOneWidget);
    });
  });

  group('الشريط السفلي', () {
    testWidgets('five tabs, and a number on the home opens its own tab', (tester) async {
      // الشريطُ السفلي للهاتف — من 600px تحلّ محلَّه القائمةُ الجانبية (🔄 1.3.0).
      tester.view.physicalSize = const Size(393, 873);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      when(api.studentStanding).thenAnswer((_) async => _response(_standing()));
      when(api.studentProgress).thenAnswer((_) async => _response({'data': <dynamic>[]}));
      when(api.studentRecitations).thenAnswer((_) async => _response({'data': <dynamic>[]}));
      when(api.studentAnnouncements).thenAnswer((_) async => _response({'data': <dynamic>[]}));

      await tester.pumpWidget(_wrap(dependencies, const StudentShell()));
      await tester.pumpAndSettle();

      final bar = find.byType(PhoneNavBar);
      for (final label in ['الرئيسية', 'حضوري', 'حفظي', 'سلوكي', 'المزيد']) {
        expect(find.descendant(of: bar, matching: find.text(label)), findsOneWidget);
      }
      // الإعلاناتُ زرٌّ في الشريط العلوي لا بابٌ في الرئيسية.
      expect(find.byTooltip('الإعلانات'), findsOneWidget);

      await tester.tap(find.text('أجزائي المحفوظة'));
      await tester.pumpAndSettle();

      expect(find.text('سجلّ التسميع'), findsOneWidget);
    });

    /// 🔄 1.3.0 — على الحاسوب: قائمةٌ جانبية لا شريطٌ سفلي، وما يُفتح يُفتح إلى جانبها.
    for (final size in const [Size(1024, 700), Size(1360, 860)]) {
      testWidgets('on a ${size.width.toInt()}px window the tabs live in a side menu', (tester) async {
        tester.view.physicalSize = size;
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        when(api.studentStanding).thenAnswer((_) async => _response(_standing()));
        when(api.studentProgress).thenAnswer((_) async => _response({'data': <dynamic>[]}));
        when(api.studentRecitations).thenAnswer((_) async => _response({'data': <dynamic>[]}));
        when(api.studentAnnouncements).thenAnswer((_) async => _response({'data': <dynamic>[]}));

        await tester.pumpWidget(_wrap(dependencies, const StudentShell()));
        await tester.pumpAndSettle();

        final menu = find.byType(SideNav);
        expect(menu, findsOneWidget);
        expect(find.byType(PhoneNavBar), findsNothing);
        for (final label in ['الرئيسية', 'حضوري', 'حفظي', 'سلوكي', 'المزيد']) {
          expect(find.descendant(of: menu, matching: find.text(label)), findsOneWidget);
        }

        await tester.tap(find.descendant(of: menu, matching: find.text('حفظي')));
        await tester.pumpAndSettle();
        expect(find.text('سجلّ التسميع'), findsOneWidget);

        // الإعلاناتُ تُدفع في ملّاح اللسان: القائمةُ الجانبية باقيةٌ إلى جانبها.
        await tester.tap(find.descendant(of: menu, matching: find.text('الرئيسية')));
        await tester.pumpAndSettle();
        await tester.tap(find.byTooltip('الإعلانات'));
        await tester.pumpAndSettle();
        expect(find.byType(SideNav), findsOneWidget);
        expect(tester.takeException(), isNull);
      });
    }
  });
}
