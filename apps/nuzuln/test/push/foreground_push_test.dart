import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
import 'package:nuzuln/src/push/foreground_push.dart';

/// ✅ 2026-11-30 — الإشعارُ الواصلُ والتطبيقُ مفتوح يُعرض شريطاً أيّاً كانت الشاشة، والرسالةُ الصامتة لا تُعرض.
void main() {
  Future<void> pump(WidgetTester tester) => tester.pumpWidget(
        MousqeApp(
          scaffoldMessengerKey: appMessenger,
          theme: MousqeTheme.light(),
          home: const Scaffold(body: Text('الرئيسية')),
        ),
      );

  testWidgets('a notification that arrives while the app is open shows its title and body', (tester) async {
    await pump(tester);

    showForegroundPush(const RemoteMessage(
      notification: RemoteNotification(title: 'إعلان: عطلة الجمعة', body: 'لا دوام يوم الجمعة.'),
      data: {'type': 'announcement'},
    ));
    await tester.pump();

    expect(find.text('إعلان: عطلة الجمعة'), findsOneWidget);
    expect(find.text('لا دوام يوم الجمعة.'), findsOneWidget);
  });

  testWidgets('a silent data message shows nothing', (tester) async {
    await pump(tester);

    showForegroundPush(const RemoteMessage(data: {'type': 'sync'}));
    await tester.pump();

    expect(find.byKey(const ValueKey('foreground-push')), findsNothing);
  });
}
