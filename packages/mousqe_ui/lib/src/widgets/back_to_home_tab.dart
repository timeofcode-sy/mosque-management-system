import 'package:flutter/widgets.dart';

/// زرُّ الرجوع على لسانٍ غير الأول يعود إلى الرئيسية ولا يُخرج من التطبيق — 1.2.1.
///
/// يُلفّ به هيكلُ الألسنة: ما دام اللسانُ الحاليّ غيرَ الأول يُعترض الرجوع ويُستدعى [onHome]،
/// ومن الرئيسية يمرّ الرجوعُ كما هو. والصفحاتُ المفتوحة فوق الهيكل تُغلق قبله كالعادة، لأن
/// هذا الاعتراض لا يعمل إلا والهيكلُ هو الصفحةُ الظاهرة.
class BackToHomeTab extends StatelessWidget {
  const BackToHomeTab({super.key, required this.atHome, required this.onHome, required this.child});

  final bool atHome;
  final VoidCallback onHome;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: atHome,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) {
          onHome();
        }
      },
      child: child,
    );
  }
}
