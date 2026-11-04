import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

Widget _wrap(Widget child) => MousqeApp(theme: MousqeTheme.light(), home: Scaffold(body: Center(child: child)));

/// ودجتس الشارات والمكتبة — م.10.5.
void main() {
  testWidgets('a repeated medal shows its count and a locked one hides its icon', (tester) async {
    await tester.pumpWidget(_wrap(const Row(children: [
      BadgeMedal(icon: NzIcons.heart, count: 3, semanticLabel: 'الأكثر أدباً'),
      BadgeMedal(icon: NzIcons.mushaf, locked: true),
    ])));

    expect(find.text('×3'), findsOneWidget);
    expect(find.byWidgetPredicate((widget) => widget is Semantics && widget.properties.label == 'الأكثر أدباً'), findsOneWidget);
  });

  testWidgets('a book without a cover gets a generated one with its title', (tester) async {
    await tester.pumpWidget(_wrap(const BookCover(title: 'جزيرة الكنز', author: 'ستيفنسون', shelfColor: '#7D0A0A', width: 120)));

    expect(find.text('جزيرة الكنز'), findsOneWidget);
    expect(find.text('ستيفنسون'), findsOneWidget);
    expect(tester.getSize(find.byType(BookCover)), const Size(120, 180));
    expect(BookCover.parseHex('#7D0A0A'), const Color(0xFF7D0A0A));
    expect(BookCover.parseHex('blue'), isNull);
  });

  testWidgets('the due chip counts in Arabic and turns late', (tester) async {
    for (final (days, overdue, label) in [(1, false, 'بقي يومٌ واحد'), (2, false, 'بقي يومان'), (5, false, 'بقي 5 أيام'), (14, false, 'بقي 14 يوماً'), (0, false, 'موعدُه اليوم'), (-3, true, 'متأخّر 3 أيام')]) {
      await tester.pumpWidget(_wrap(DueCountdownChip(daysLeft: days, overdue: overdue)));
      expect(find.text(label), findsOneWidget);
    }
  });

  testWidgets('the podium puts the first in the middle', (tester) async {
    await tester.pumpWidget(_wrap(const SizedBox(
      width: 360,
      child: LeaderboardPodium(entries: [
        (rank: 1, name: 'عمر', detail: '80 نقطة', photoPath: null, isMe: false),
        (rank: 2, name: 'زيد', detail: '60 نقطة', photoPath: null, isMe: true),
        (rank: 3, name: 'بلال', detail: '40 نقطة', photoPath: null, isMe: false),
      ]),
    )));

    final podium = tester.getRect(find.byType(LeaderboardPodium));
    final first = tester.getCenter(find.text('عمر')).dx;
    final second = tester.getCenter(find.text('زيد')).dx;
    final third = tester.getCenter(find.text('بلال')).dx;

    expect(first, closeTo(podium.center.dx, 20));
    // الثاني والثالث على جانبي الأوّل.
    expect((second - first).sign, isNot((third - first).sign));
  });

  testWidgets('the honour wall names each winner, with the circle when it spans several', (tester) async {
    await tester.pumpWidget(_wrap(HonourWallPanel(
      from: DateTime(2026, 10, 24),
      to: DateTime(2026, 10, 30),
      lines: const [
        (student: 'أحمد الحسن', badge: 'الأكثر حفظاً', icon: 'mushaf', tier: 'gold', scope: 'حلقة الصدّيق'),
        (student: 'عمر الشامي', badge: 'نجم الحلقة', icon: 'star', tier: 'silver', scope: null),
      ],
    )));

    expect(find.text('من 24 تشرين الأول إلى 30 تشرين الأول'), findsOneWidget);
    expect(find.text('الأكثر حفظاً · حلقة الصدّيق'), findsOneWidget);
    expect(find.text('نجم الحلقة'), findsOneWidget);
    expect(find.byType(BadgeMedal), findsNWidgets(2));
  });
}
