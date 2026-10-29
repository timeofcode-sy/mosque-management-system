import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

/// أعدادُ التفقّد: أيقونةٌ ورقمٌ لكل حالة في سطرٍ واحد، والكلمةُ لقارئ الشاشة والتلميح.
void main() {
  Future<void> pump(WidgetTester tester, Widget child, {double width = 360, double scale = 1}) async {
    tester.view.physicalSize = Size(width, 640);
    tester.view.devicePixelRatio = 1;
    tester.platformDispatcher.textScaleFactorTestValue = scale;
    addTearDown(tester.view.reset);
    addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

    await tester.pumpWidget(MaterialApp(
      theme: MousqeTheme.light(),
      home: Directionality(
        textDirection: TextDirection.rtl,
        child: Scaffold(body: Padding(padding: const EdgeInsets.all(12), child: child)),
      ),
    ));
  }

  testWidgets('every status shows its number without its word, then the total', (tester) async {
    await pump(tester, const AttendanceCounts(present: 16, absent: 2, late: 1, excused: 0, total: 19));

    for (final number in ['16', '2', '1', '0', '19']) {
      expect(find.text(number), findsOneWidget, reason: number);
    }
    for (final word in ['حاضر', 'غائب', 'متأخر', 'غائب بعذر', 'المجموع']) {
      expect(find.text(word), findsNothing, reason: word);
    }
    expect(find.bySemanticsLabel('حاضر 16'), findsOneWidget);
    expect(find.bySemanticsLabel('المجموع 19'), findsOneWidget);
    expect(find.byTooltip('غائب بعذر'), findsOneWidget);
  });

  testWidgets('the log hides the statuses nobody had', (tester) async {
    await pump(tester, const AttendanceCounts(present: 12, absent: 0, late: 0, excused: 3, total: 15, hideEmpty: true, dense: true));

    expect(find.byTooltip('حاضر'), findsOneWidget);
    expect(find.byTooltip('غائب بعذر'), findsOneWidget);
    expect(find.byTooltip('غائب'), findsNothing);
    expect(find.byTooltip('متأخر'), findsNothing);
  });

  for (final scale in [1.0, 2.0]) {
    testWidgets('stays on one line at text scale $scale', (tester) async {
      await pump(tester, const AttendanceCounts(present: 160, absent: 20, late: 10, excused: 5, total: 195), scale: scale);

      final present = tester.getRect(find.text('160'));
      final total = tester.getRect(find.text('195'));
      expect((present.center.dy - total.center.dy).abs(), lessThan(1));
      expect(tester.getRect(find.byType(AttendanceCounts)).width, lessThanOrEqualTo(336));
      expect(tester.takeException(), isNull);
    });
  }
}
