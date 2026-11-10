import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:nuzuln/src/features/admin/widgets/custom_field_input.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

/// 🔄 1.1.0 — حقلُ الواصفة بنوعها، وبطاقةُ قيمها في صفحتَي الطالب والحلقة.
void main() {
  Widget host(Widget child) => MaterialApp(
        theme: MousqeTheme.light(density: NzDensity.desktop),
        home: Directionality(
          textDirection: TextDirection.rtl,
          child: Scaffold(body: SingleChildScrollView(child: child)),
        ),
      );

  test('the stored value reads back by type', () {
    const flag = CustomFieldView(uuid: 'a', label: 'متزوّج', type: 'bool', isRequired: false);
    const many = CustomFieldView(uuid: 'b', label: 'اللغات', type: 'multi_select', isRequired: false);

    expect(flag.display(CustomFieldView.plain('true')), 'نعم');
    expect(flag.display(CustomFieldView.plain('false')), 'لا');
    expect(many.display(CustomFieldView.plain('["عربي","تركي"]')), 'عربي، تركي');
  });

  testWidgets('a yes-or-no field is a switch that writes true or false', (tester) async {
    String? written;

    await tester.pumpWidget(host(CustomFieldInput(
      field: const CustomFieldView(uuid: 'a', label: 'متزوّج', type: 'bool', isRequired: false),
      value: null,
      onChanged: (value) => written = value,
    )));

    await tester.tap(find.byType(Switch));
    expect(written, 'true');
  });

  testWidgets('a multiple choice field writes the chosen options in their order', (tester) async {
    String? written;

    await tester.pumpWidget(host(CustomFieldInput(
      field: const CustomFieldView(
        uuid: 'b',
        label: 'اللغات',
        type: 'multi_select',
        isRequired: false,
        options: ['عربي', 'تركي', 'إنكليزي'],
      ),
      value: 'إنكليزي',
      onChanged: (value) => written = value,
    )));

    await tester.tap(find.text('عربي'));
    expect(written, 'عربي، إنكليزي');
  });

  testWidgets('the values card lists what has a value and hides when nothing does', (tester) async {
    await tester.pumpWidget(host(CustomFieldEntriesCard(
      entity: 'student',
      ownerUuid: 's1',
      load: ({required entity, required ownerUuid}) async => [(label: 'متزوّج', value: 'نعم')],
    )));
    await tester.pumpAndSettle();

    expect(find.text('الواصفات المخصّصة'), findsOneWidget);
    expect(find.text('متزوّج'), findsOneWidget);
    expect(find.text('نعم'), findsOneWidget);

    await tester.pumpWidget(host(CustomFieldEntriesCard(
      entity: 'circle',
      ownerUuid: 'c1',
      load: ({required entity, required ownerUuid}) async => const [],
    )));
    await tester.pumpAndSettle();

    expect(find.text('الواصفات المخصّصة'), findsNothing);
  });
}
