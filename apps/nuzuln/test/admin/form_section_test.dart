import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:nuzuln/src/features/admin/widgets/form_section.dart';

void main() {
  testWidgets('saving an incomplete form scrolls to the missing field and says so', (tester) async {
    final key = GlobalKey<FormState>();
    bool? valid;

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          appBar: AppBar(
            actions: [
              Builder(
                builder: (context) => TextButton(
                  onPressed: () => valid = validateForm(context, key),
                  child: const Text('حفظ'),
                ),
              ),
            ],
          ),
          body: Form(
            key: key,
            child: FormBody(
              children: [
                const SizedBox(height: 3000),
                TextFormField(validator: (value) => (value ?? '').isEmpty ? 'مطلوب' : null),
                const SizedBox(height: 3000),
              ],
            ),
          ),
        ),
      ),
    );

    await tester.tap(find.text('حفظ'));
    await tester.pumpAndSettle();

    expect(valid, isFalse);
    expect(find.text('مطلوب').hitTestable(), findsOneWidget);
    expect(find.text('أكمل الحقول المطلوبة المعلَّمة بالأحمر.'), findsOneWidget);

    await tester.enterText(find.byType(TextFormField), 'قيمة');
    await tester.tap(find.text('حفظ'));
    expect(valid, isTrue);
  });
}
