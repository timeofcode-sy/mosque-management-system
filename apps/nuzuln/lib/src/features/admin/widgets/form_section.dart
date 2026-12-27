import 'package:flutter/material.dart';

import 'adaptive.dart';

/// جسمُ الاستمارة: عمودٌ يُبنى كلُّه لا قائمةٌ كسولة — الحقلُ الذي لم تبنه القائمةُ
/// لا يُفحص، فيُحفظ ناقصاً أو يبدو زرُّ الحفظ معطّلاً بلا سبب.
class FormBody extends StatelessWidget {
  const FormBody({super.key, required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => SingleChildScrollView(
    padding: EdgeInsets.all(context.gutter(24)),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: children,
    ),
  );
}

/// يفحص الاستمارة، وعند النقص يمرّر إلى أوّل حقلٍ ناقص ويقول ما ينقصه.
bool validateForm(BuildContext context, GlobalKey<FormState> key) {
  final invalid = key.currentState?.validateGranularly() ?? const {};

  if (invalid.isEmpty) {
    return key.currentState != null;
  }

  Scrollable.ensureVisible(
    invalid.first.context,
    alignment: 0.2,
    duration: const Duration(milliseconds: 250),
  );
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(
      const SnackBar(content: Text('أكمل الحقول المطلوبة المعلَّمة بالأحمر.')),
    );

  return false;
}

/// بابٌ معنونٌ في استمارةِ مكتب — حقولُه تتدفّق في `Wrap` لا في عمود.
///
/// وهو ما يفرّق استمارةَ المكتب عن استمارة الهاتف: نافذةٌ من ١٤٤٠ بكسلاً تسع
/// أربعةَ حقولٍ في السطر، وعمودٌ واحد فيها يجعل استمارةَ الطالب عشرين شاشةَ
/// تمرير. ولذلك لم تُرفع الشاشاتُ إلى `mousqe_ui` في م.6.4
/// ([CHECKPOINT-PHASE-6.4.MD §2.1](../../../../../docs/checkpoints/CHECKPOINT-PHASE-6.4.MD)).
class FormSection extends StatelessWidget {
  const FormSection({
    super.key,
    required this.title,
    this.children = const [],
    this.child,
    this.trailing,
  });

  final String title;

  /// حقولٌ تتدفّق جنباً إلى جنب — أو [child] لمحتوى بابٍ لا ينقسم حقولاً.
  final List<Widget> children;

  final Widget? child;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.only(bottom: 28),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(child: Text(title, style: theme.textTheme.titleMedium)),
              ?trailing,
            ],
          ),
          const SizedBox(height: 4),
          const Divider(),
          const SizedBox(height: 12),
          // على الهاتف عمودٌ بعرض الشاشة: القيدُ المحكَم يغلب عرضَ الحقل
          // (300px) فيمتدّ كلُّ حقلٍ إلى الحافّتين.
          child ??
              (context.isCompact
                  ? Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: 16,
                      children: children,
                    )
                  : Wrap(spacing: 16, runSpacing: 16, children: children)),
        ],
      ),
    );
  }
}
