import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

void main() {
  /// الشريطُ في نافذةٍ بعرض [width]، والمحدَّدُ في [selected] بعد كل تغيير.
  Future<Set<int> Function()> pumpPicker(
    WidgetTester tester, {
    double width = 930,
    Set<int> initial = const {},
    Set<int>? available,
  }) async {
    var selected = initial;

    await tester.pumpWidget(
      MousqeApp(
        theme: MousqeTheme.light(),
        home: Scaffold(
          body: Center(
            child: SizedBox(
              width: width,
              child: StatefulBuilder(
                builder: (context, setState) => JuzPicker(
                  selected: selected,
                  available: available,
                  onChanged: (next) => setState(() => selected = next),
                ),
              ),
            ),
          ),
        ),
      ),
    );

    return () => selected;
  }

  /// مركزُ الجزء [juz] على الشاشة — بالحساب نفسه الذي يرسم به الشريط: فراغُ 3 بين الأسنان، و3 أخرى بعد كل
  /// عشرة، والجزءُ الأوّل في اليمين.
  Offset centerOf(WidgetTester tester, int juz) {
    final bar = tester.getRect(find.byType(CustomPaint).last);
    final tooth = (bar.width - 3 * 29 - 3 * 2) / 30;
    final fromRight = (juz - 1) * (tooth + 3) + ((juz - 1) ~/ 10) * 3 + tooth / 2;

    return Offset(bar.right - fromRight, bar.top + 17);
  }

  Future<void> drag(WidgetTester tester, int from, int to) async {
    final gesture = await tester.startGesture(centerOf(tester, from));
    await tester.pump();
    await gesture.moveTo(centerOf(tester, to));
    await tester.pump();
    await gesture.up();
    await tester.pump();
  }

  testWidgets('a tap toggles one juz', (tester) async {
    final selected = await pumpPicker(tester);

    await tester.tapAt(centerOf(tester, 7));
    await tester.pump();
    expect(selected(), {7});

    await tester.tapAt(centerOf(tester, 7));
    await tester.pump();
    expect(selected(), isEmpty);
  });

  testWidgets('dragging selects a run in either direction, several runs add up',
      (tester) async {
    final selected = await pumpPicker(tester);

    await drag(tester, 1, 5);
    expect(selected(), {1, 2, 3, 4, 5});

    await drag(tester, 30, 28);
    expect(selected(), {1, 2, 3, 4, 5, 28, 29, 30});

    await drag(tester, 12, 15);
    expect(selected(), {1, 2, 3, 4, 5, 12, 13, 14, 15, 28, 29, 30});
    expect(find.text('محفوظ 12 من 30 جزءًا'), findsOneWidget);
  });

  testWidgets('a drag that starts on a selected juz clears its run',
      (tester) async {
    final selected = await pumpPicker(tester, initial: {1, 2, 3, 4, 5, 6});

    await drag(tester, 5, 3);
    expect(selected(), {1, 2, 6});
  });

  testWidgets('a juz with no item in the curriculum is never selected',
      (tester) async {
    final selected = await pumpPicker(
      tester,
      available: {for (var juz = 1; juz <= 30; juz++) if (juz != 3) juz},
    );

    await drag(tester, 1, 4);
    expect(selected(), {1, 2, 4});
  });

  testWidgets('it fits a phone width without overflow', (tester) async {
    final selected = await pumpPicker(tester, width: 330);

    expect(tester.takeException(), isNull);

    await drag(tester, 26, 30);
    expect(selected(), {26, 27, 28, 29, 30});
  });
}
