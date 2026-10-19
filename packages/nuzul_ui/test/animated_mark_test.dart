import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

void main() {
  testWidgets('the splash mark draws itself and settles', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: Center(child: NzAnimatedMark(height: 128))));

    expect(find.byType(NzAnimatedMark), findsOneWidget);
    // ما زال يُرسم بعد نصف ثانية، ويستقرّ بعد مدّته.
    await tester.pump(const Duration(milliseconds: 500));
    expect(tester.hasRunningAnimations, isTrue);
    await tester.pumpAndSettle();
    expect(tester.hasRunningAnimations, isFalse);
    expect(tester.getSize(find.byType(CustomPaint).last).height, 128);
  });

  testWidgets('with reduced motion the mark is whole from the first frame', (tester) async {
    await tester.pumpWidget(
      const MediaQuery(
        data: MediaQueryData(disableAnimations: true),
        child: MaterialApp(home: Center(child: NzAnimatedMark(height: 96))),
      ),
    );

    expect(tester.hasRunningAnimations, isFalse);
  });
}
