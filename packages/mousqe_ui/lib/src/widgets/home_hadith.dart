import 'package:flutter/material.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

import 'hadith_screen.dart';

/// الحديثُ الذي أُخذ منه اسمُ النظام — «نُزُلاً» — كما يعرضه الموقع، في رأس الشاشة الرئيسية لكل
/// تطبيق وعلى شاشة البدء.
abstract final class BrandHadith {
  static const String text =
      'مَن غدا إلى المسجدِ أو راحَ، أعدَّ اللهُ له نُزُلاً من الجنّةِ كلّما غدا أو راحَ';
  static const String source = 'متفق عليه';
}

/// بطاقةُ الحديث ([NzHadithQuote]) بمسافتها في رأس قائمة — تُوضع أولَ عنصرٍ في الشاشة الرئيسية.
/// يظهر الحديثُ كلمةً بعد كلمة ثم مصدرُه، كما في الموقع.
///
/// 🔄 1.1.0 — وتُفتح بلمسةٍ في [HadithScreen]: الروايتان بلفظيهما وتخريجهما، وغريبُ الحديث، ومنه الاسم.
class HomeHadith extends StatelessWidget {
  const HomeHadith({super.key, this.night = false, this.padding, this.opensDetail = true});

  /// `false` على شاشة البدء: لا صفحةَ تُفتح قبل الدخول.
  final bool opensDetail;

  /// على أرضية الليل.
  final bool night;

  /// الافتراضيُّ هامشُ الصفحة (16) من الجوانب والأعلى.
  final EdgeInsetsGeometry? padding;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: padding ??
          const EdgeInsets.fromLTRB(NzSpace.s4, NzSpace.s4, NzSpace.s4, 0),
      child: Semantics(
        container: true,
        label: 'حديث',
        button: opensDetail,
        hint: opensDetail ? 'يفتح الروايات والتخريج' : null,
        child: _tappable(
          context,
          NzHadithQuote(
            BrandHadith.text,
            source: opensDetail ? '${BrandHadith.source} · الروايات والتخريج ›' : BrandHadith.source,
            night: night,
            reveal: true,
          ),
        ),
      ),
    );
  }

  Widget _tappable(BuildContext context, Widget child) {
    if (!opensDetail) {
      return child;
    }

    return Material(
      type: MaterialType.transparency,
      child: InkWell(
        borderRadius: BorderRadius.circular(NzRadius.md),
        onTap: () => Navigator.of(context).push(
          MaterialPageRoute<void>(builder: (_) => const HadithScreen()),
        ),
        child: child,
      ),
    );
  }
}
