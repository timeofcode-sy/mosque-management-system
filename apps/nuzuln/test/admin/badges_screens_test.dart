import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
import 'package:nuzuln/src/features/admin/screens/badges_screen.dart';
import 'package:nuzuln/src/features/admin/screens/dashboard_screen.dart';
import 'package:nuzuln/src/features/admin/screens/students_screen.dart';

import 'support/admin_harness.dart';
import 'support/brand_fonts.dart';
import 'support/snapshots.dart';

const _manual = {
  'uuid': 'badge-1',
  'name': 'نجم الخدمة',
  'description': 'لمن خدم المسجد',
  'how': 'يمنحه الأستاذ',
  'icon': 'hand',
  'tier': 'gold',
  'category': 'service',
  'category_label': 'التطوّع والخدمة',
  'kind': 'manual',
  'kind_label': 'يدوية',
  'teacher_can_award': false,
  'is_active': true,
  'sort_order': 7,
  'holders': 12,
};

const _milestone = {
  'uuid': 'badge-2',
  'name': 'حافظ الجزء',
  'icon': 'mushaf',
  'tier': 'bronze',
  'category': 'quran',
  'category_label': 'القرآن',
  'kind': 'milestone',
  'kind_label': 'عتبة إنجاز',
  'metric': 'juz_memorized',
  'threshold': 1,
  'is_active': false,
  'holders': 0,
};

void main() {
  late AdminHarness harness;

  setUpAll(() async {
    registerFallbackValue(<String, dynamic>{});
    // بخطوط التطبيق: خطُّ الاختبار مربّعاتٌ أعرضُ من العربية فتفيض صفوفٌ لا تفيض على الجهاز.
    await loadBrandFonts();
  });

  setUp(() {
    harness = AdminHarness();
    when(harness.api.adminBadges).thenAnswer((_) async => response({'data': [_manual, _milestone]}));
    when(() => harness.api.badgeAwards(any(), any())).thenAnswer(
      (_) async => response({
        'data': [
          {'uuid': 'award-1', 'student': 'أحمد قاسم', 'badge': _manual, 'awarded_on': '2026-12-01', 'note': 'نظّف المصلّى'},
        ],
      }),
    );
  });

  tearDown(() => harness.dispose());

  testWidgets('the catalog lists every badge, and search and category narrow it', (tester) async {
    await harness.boot(SeededRoles.admin);
    await harness.pump(tester, const BadgesScreen());

    expect(find.text('نجم الخدمة'), findsOneWidget);
    expect(find.text('ناله 12 طالباً'), findsOneWidget);
    expect(find.text('موقوف'), findsOneWidget);

    await tester.tap(find.widgetWithText(ChoiceChip, 'القرآن'));
    await harness.flush(tester);
    expect(find.text('نجم الخدمة'), findsNothing);

    await tester.tap(find.widgetWithText(ChoiceChip, 'الكل'));
    await tester.enterText(find.byKey(const ValueKey('badge-search')), 'الخدمة');
    await harness.flush(tester);
    expect(find.text('حافظ الجزء'), findsNothing);
    expect(tester.takeException(), isNull);

    await harness.settle(tester);
  });

  testWidgets('a badge opens to its details and who earned it, worded for the staff', (tester) async {
    await harness.boot(SeededRoles.admin);
    await harness.pump(tester, const BadgesScreen());
    await tester.tap(find.text('نجم الخدمة'));
    await harness.flush(tester);

    expect(find.text('أحمد قاسم'), findsOneWidget);
    expect(find.text('ناله 12 طالباً في المعهد.'), findsOneWidget);
    expect(find.textContaining('لم تنله'), findsNothing);
    verify(() => harness.api.badgeAwards('badge-1', any())).called(1);

    await harness.settle(tester);
  });

  testWidgets('a manager adds a badge that was not there', (tester) async {
    when(() => harness.api.createBadge(any())).thenAnswer((_) async => response({'data': _milestone}));
    await harness.boot(SeededRoles.admin);
    await harness.pump(tester, const BadgesScreen());
    await tester.tap(find.byKey(const ValueKey('new-badge')));
    await harness.flush(tester);

    // بلا اسمٍ لا يُرسل شيء.
    await tester.tap(find.byKey(const ValueKey('save-badge')));
    await harness.flush(tester);
    expect(find.text('اكتب اسمَ الوسام.'), findsOneWidget);
    verifyNever(() => harness.api.createBadge(any()));

    await tester.enterText(find.byKey(const ValueKey('badge-name')), 'قارئ الشهر');
    await tester.tap(find.byKey(const ValueKey('badge-icon-crown')));
    await tester.tap(find.byKey(const ValueKey('badge-كيف يُنال')));
    await harness.flush(tester);
    await tester.tap(find.text('عتبة إنجاز').last);
    await harness.flush(tester);
    await tester.tap(find.byKey(const ValueKey('badge-المقياس')));
    await harness.flush(tester);
    await tester.tap(find.text('الأجزاء المحفوظة').last);
    await harness.flush(tester);
    await tester.enterText(find.byKey(const ValueKey('badge-الحدّ')), '5');
    await tester.tap(find.byKey(const ValueKey('save-badge')));
    await harness.flush(tester);

    final sent = verify(() => harness.api.createBadge(captureAny())).captured.single as Map<String, dynamic>;
    expect(sent, containsPair('name', 'قارئ الشهر'));
    expect(sent, containsPair('icon', 'crown'));
    expect(sent, containsPair('kind', 'milestone'));
    expect(sent, containsPair('metric', 'juz_memorized'));
    expect(sent, containsPair('threshold', 5));
    expect(sent, containsPair('period', null));

    await harness.settle(tester);
  });

  testWidgets('editing keeps what the form was opened with, order included', (tester) async {
    when(() => harness.api.updateBadge(any(), any())).thenAnswer((_) async => response({'data': _manual}));
    await harness.boot(SeededRoles.admin);
    await harness.pump(tester, const BadgesScreen());
    await tester.tap(find.text('نجم الخدمة'));
    await harness.flush(tester);
    await tester.tap(find.byKey(const ValueKey('edit-badge')));
    await harness.flush(tester);
    await tester.tap(find.byKey(const ValueKey('save-badge')));
    await harness.flush(tester);

    final sent = verify(() => harness.api.updateBadge('badge-1', captureAny())).captured.single as Map<String, dynamic>;
    expect(sent, containsPair('sort_order', 7));
    expect(sent, containsPair('teacher_can_award', false));
    expect(sent, containsPair('tier', 'gold'));

    await harness.settle(tester);
  });

  testWidgets('whoever only awards sees the catalog and edits nothing', (tester) async {
    await harness.boot([
      for (final permission in SeededRoles.supervisor)
        if (permission != 'badges.manage') permission,
      'badges.award',
    ]);
    await harness.pump(tester, const BadgesScreen());
    expect(find.byKey(const ValueKey('new-badge')), findsNothing);

    await tester.tap(find.text('نجم الخدمة'));
    await harness.flush(tester);
    expect(find.byKey(const ValueKey('edit-badge')), findsNothing);

    await harness.settle(tester);
  });

  group('the setup checklist', () {
    const steps = ['course', 'shifts', 'circles', 'teachers', 'students', 'attendance'];

    testWidgets('each of the six steps opens its own screen', (tester) async {
      when(harness.api.instituteOnboarding).thenAnswer(
        (_) async => response({
          'data': {
            'steps': [
              for (final step in steps) {'key': step, 'title': 'خطوة $step', 'hint': 'وصف', 'done': false},
            ],
          },
        }),
      );
      await harness.boot(SeededRoles.admin);

      for (final step in steps) {
        await harness.pump(tester, DashboardScreen(key: ValueKey(step)));
        final tile = find.byKey(ValueKey('onboarding-$step'));
        await tester.ensureVisible(tile);
        await tester.tap(tile);
        await harness.flush(tester);

        expect(find.byType(DashboardScreen), findsNothing, reason: '$step opened nothing');
        if (step == 'students') {
          expect(find.byType(StudentsScreen), findsOneWidget);
        }

        await harness.settle(tester);
      }
    });
  });

  testWidgets('the header hides on scrolling down and returns on scrolling up', (tester) async {
    await tester.pumpWidget(
      MousqeApp(
        theme: MousqeTheme.light(),
        home: Scaffold(
          body: CollapsingHeader(
            header: const SizedBox(height: 80, child: Text('بحث')),
            child: ListView(children: [for (var i = 0; i < 60; i++) SizedBox(height: 50, child: Text('$i'))]),
          ),
        ),
      ),
    );

    double height() => tester.getSize(find.byType(ListView)).height;
    final before = height();

    await tester.drag(find.byType(ListView), const Offset(0, -400));
    await tester.pumpAndSettle();
    expect(height(), greaterThanOrEqualTo(before + 80));

    await tester.drag(find.byType(ListView), const Offset(0, 100));
    await tester.pumpAndSettle();
    expect(height(), before);

    // على الجهاز يرتدّ الإصبعُ قليلاً عند الرفع: لا يعيد ذلك ما انطوى.
    final finger = await tester.startGesture(tester.getCenter(find.byType(ListView)));
    for (var i = 0; i < 10; i++) {
      await finger.moveBy(const Offset(0, -20));
      await tester.pump(const Duration(milliseconds: 16));
    }
    await finger.moveBy(const Offset(0, 3));
    await tester.pump(const Duration(milliseconds: 200));
    await finger.up();
    await tester.pumpAndSettle();
    expect(height(), greaterThanOrEqualTo(before + 80));
  });

  testWidgets('a one-page report folds its options to a strip, and a pull or a tap brings them back', (tester) async {
    tester.view.physicalSize = const Size(400, 600);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      MousqeApp(
        theme: MousqeTheme.light(),
        home: Scaffold(
          body: CollapsingHeader(
            header: const SizedBox(height: 200, child: Text('خيارات')),
            collapsed: (context, expand) => InkWell(
              onTap: expand,
              child: const SizedBox(height: 40, child: Text('ملخّص')),
            ),
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              children: const [SizedBox(height: 480, child: Text('صفحة'))],
            ),
          ),
        ),
      ),
    );

    double height() => tester.getSize(find.byType(ListView)).height;
    final before = height();

    Future<void> swipe(double dy) async {
      final finger = await tester.startGesture(tester.getCenter(find.byType(ListView)));
      for (var i = 0; i < 10; i++) {
        await finger.moveBy(Offset(0, dy / 10));
        await tester.pump(const Duration(milliseconds: 30));
      }
      await finger.moveBy(Offset(0, dy > 0 ? -3 : 3));
      await finger.up();
      await tester.pumpAndSettle();
    }

    await swipe(-150);
    expect(height(), before + 160);
    await swipe(150);
    expect(height(), before);
    await swipe(-150);
    await tester.tap(find.text('ملخّص'));
    await tester.pumpAndSettle();
    expect(height(), before);
  });
}
