import 'package:flutter/material.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

/// ما تزيده شاشاتُ الإدارة على ثيم الحزمة للّمس (الهاتف): الزرُّ العائم، والحوارُ يأخذ عرضَ الشاشة
/// إلا 16px من كل جانب — هامشُ الصفحة نفسُه — بدل 40px تأكل ربعَ هاتفٍ بعرض 360.
/// وثيمُ المكتب (الكثافةُ المضغوطة) يبقى كما هو.
///
/// 🔄 1.3.0 — يُطبَّق عند `MousqeApp` حين تكون صفةُ الحساب الإدارة ([NuzulApp])، لا بلفّ هيكلها:
/// الحواراتُ والشاشاتُ المدفوعة تُبنى تحت `MaterialApp` لا تحت `home`.
ThemeData adaptTheme(ThemeData theme) {
  if (theme.visualDensity == VisualDensity.compact) {
    return theme;
  }

  final c = theme.extension<NzPalette>()!.tokens;

  return theme.copyWith(
    // الزرُّ العائم بهوية الأزرار المصمتة: أخضرُ عميق (نحاسٌ ليلاً) بزاوية 3px،
    // مسطّحٌ كسائر الأسطح — لا ظلَّ Material الثقيل ولا كبسولة.
    floatingActionButtonTheme: FloatingActionButtonThemeData(
      backgroundColor: c.primary,
      foregroundColor: c.onPrimary,
      elevation: 1,
      focusElevation: 1,
      hoverElevation: 2,
      highlightElevation: 2,
      extendedTextStyle: NzType.label.copyWith(fontSize: 15),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(NzRadius.sm),
      ),
    ),
    dialogTheme: theme.dialogTheme.copyWith(
      insetPadding: const EdgeInsets.symmetric(
        horizontal: NzSpace.s4,
        vertical: NzSpace.s5,
      ),
    ),
  );
}
