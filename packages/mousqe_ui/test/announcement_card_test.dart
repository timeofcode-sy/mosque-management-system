import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

/// 🔄 1.1.0 — بطاقةُ الإعلان بهوية نزلاً، وصفحتُه.
void main() {
  Widget host(Widget child) => MousqeApp(
        theme: MousqeTheme.light(),
        home: Scaffold(body: ListView(children: [child])),
      );

  testWidgets('a card without an image shows the night pattern, the audience tags, and opens its page',
      (tester) async {
    await tester.pumpWidget(host(
      const AnnouncementCard(
        title: 'رحلة الحفّاظ',
        body: 'رحلةٌ لمن أتمّ جزءاً هذا الشهر، والتفاصيل عند المشرف.',
        audience: ['students', 'guardians'],
        circleBadge: 'لحلقتي',
      ),
    ));

    expect(find.byType(NzPattern), findsOneWidget);
    expect(find.widgetWithText(NzTag, 'الطلاب'), findsOneWidget);
    expect(find.widgetWithText(NzTag, 'أولياء الأمور'), findsOneWidget);
    expect(find.text('لحلقتي'), findsOneWidget);

    await tester.tap(find.text('رحلة الحفّاظ'));
    await tester.pumpAndSettle();

    expect(find.byType(AnnouncementDetailScreen), findsOneWidget);
    expect(find.text('الإعلان'), findsOneWidget);
    expect(find.text('رحلةٌ لمن أتمّ جزءاً هذا الشهر، والتفاصيل عند المشرف.'), findsOneWidget);
  });

  testWidgets('a card with an image resolves it through MediaScope', (tester) async {
    String? asked;

    await tester.pumpWidget(MousqeApp(
      theme: MousqeTheme.light(),
      home: MediaScope(
        resolve: (path) {
          asked = path;
          return 'https://nuzuln.test/storage/$path';
        },
        child: Scaffold(
          body: ListView(children: const [
            AnnouncementCard(title: 'صورة', body: 'نص', imagePath: 'announcements/a.jpg'),
          ]),
        ),
      ),
    ));

    expect(asked, 'announcements/a.jpg');
    expect(find.byType(Image), findsOneWidget);
  });
}
