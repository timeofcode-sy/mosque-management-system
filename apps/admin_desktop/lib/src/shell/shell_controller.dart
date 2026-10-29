import 'package:flutter/widgets.dart';

/// 🔄 1.1.0 — بابٌ يفتح باباً آخر من داخله: بطاقاتُ الرئيسية تنقل إلى «الطلاب» و«الحلقات» و«الأساتذة».
///
/// يضعه الهيكلُ ([DesktopShell]) فوق الأبواب كلِّها. على المكتب يختار البابَ في القائمة الجانبية؛ وعلى الهاتف
/// يختار لسانَه إن كان في الشريط السفلي، وإلا فتحه فوق «المزيد» — فيبقى الرجوعُ كما يعرفه صاحبُ الهاتف.
///
/// و[open] يعيد `false` لبابٍ لا يراه صاحبُ الحساب، فيُبقي الداعي حيث هو أو يفتح الشاشةَ بنفسه.
class ShellController extends InheritedWidget {
  const ShellController({super.key, required this.open, required super.child});

  final bool Function(String sectionId) open;

  /// `null` خارج الهيكل (في اختبار شاشةٍ وحدها).
  static ShellController? maybeOf(BuildContext context) =>
      context.getInheritedWidgetOfExactType<ShellController>();

  @override
  bool updateShouldNotify(ShellController oldWidget) => false;
}
