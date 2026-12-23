import 'package:flutter/material.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

/// بطاقة إحصاء (`Metric` في الهوية): تسمية صغيرة ورقمٌ كبير بالكوفي، وأيقونةٌ اختيارية باسمها في [NzIcons].
///
/// الأرقام لاتينية (0–9) كما في كل النظام، بخانات متساوية العرض فتصطفّ الأعمدة.
class StatCard extends StatelessWidget {
  const StatCard({
    super.key,
    required this.value,
    required this.label,
    this.icon,
    this.hint,
    this.onTap,
    this.featured = false,
  });

  final String value;
  final String label;

  /// اسمُ أيقونةٍ من [NzIcons] — زخرفيةٌ فلا اسمَ لها في شجرة الإتاحة (التسمية تكفي).
  final String? icon;

  /// سطرٌ ثانوي تحت الرقم («من أصل 30 يوماً»).
  final String? hint;

  /// 🔄 1.1.0 — البطاقةُ تُفتح: «الطلاب» إلى بابهم، و«الحلقات» إلى بابها… ومعها سهمٌ يقول إنها تُضغط.
  final VoidCallback? onTap;

  /// الرقمُ الأهمّ تربوياً في لوحته: أيقونتُه ورقمُه أكبرُ من جاراته وإطارُه بلون الهوية. واحدةٌ في اللوحة لا أكثر.
  final bool featured;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    final card = Semantics(
      container: true,
      button: onTap != null,
      label: '$label: $value',
      excludeSemantics: true,
      child: Container(
        padding: const EdgeInsetsDirectional.symmetric(
          horizontal: NzSpace.s4,
          vertical: NzSpace.s3,
        ),
        decoration: BoxDecoration(
          color: c.surfaceRaised,
          border: featured ? Border.all(color: c.primary, width: 2) : Border.all(color: c.line),
          borderRadius: BorderRadius.circular(NzRadius.md),
        ),
        child: featured ? _featured(c) : _regular(c),
      ),
    );

    if (onTap == null) {
      return card;
    }

    return Material(
      type: MaterialType.transparency,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(NzRadius.md),
        child: card,
      ),
    );
  }

  Widget _featured(NzColorTokens c) => Row(
        spacing: NzSpace.s4,
        children: [
          if (icon != null)
            Container(
              width: 72,
              height: 72,
              alignment: Alignment.center,
              decoration: BoxDecoration(color: c.primary, borderRadius: BorderRadius.circular(NzRadius.md)),
              child: NzIcon(icon!, size: 44, color: c.onPrimary),
            ),
          Expanded(
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(label, style: NzType.body.copyWith(color: c.ink, fontWeight: FontWeight.w600)),
                FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: AlignmentDirectional.centerStart,
                  child: Text(
                    value,
                    maxLines: 1,
                    style: NzType.display1.copyWith(color: c.primary, fontFeatures: const [FontFeature.tabularFigures()]),
                  ),
                ),
                if (hint != null) Text(hint!, style: NzType.caption.copyWith(color: c.inkMuted)),
              ],
            ),
          ),
          if (onTap != null) NzIcon(NzIcons.chevronLeft, size: 20, color: c.inkMuted),
        ],
      );

  Widget _regular(NzColorTokens c) =>
        // بين التسمية والرقم ما بقي: بطاقةٌ مُدّت لتساوي جارتَها يبقى رقمُها على خطّ رقم جارتها.
        Column(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                if (icon != null) ...[
                  NzIcon(icon!, size: 18, color: c.bronzeInk),
                  const SizedBox(width: NzSpace.s2),
                ],
                Expanded(
                  child: Text(
                    label,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: NzType.label.copyWith(color: c.inkMuted),
                  ),
                ),
                if (onTap != null) NzIcon(NzIcons.chevronLeft, size: 16, color: c.inkMuted),
              ],
            ),
            Padding(
              padding: const EdgeInsets.only(top: NzSpace.s1),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  // خطٌّ كبير في خانةٍ ضيّقة يصغّر الرقمَ ولا يكسره على سطرين.
                  FittedBox(
                    fit: BoxFit.scaleDown,
                    alignment: AlignmentDirectional.centerStart,
                    child: Text(
                      value,
                      maxLines: 1,
                      style: NzType.display3.copyWith(
                        color: c.ink,
                        fontWeight: FontWeight.w700,
                        fontFeatures: const [FontFeature.tabularFigures()],
                      ),
                    ),
                  ),
                  if (hint != null)
                    Text(hint!, style: NzType.caption.copyWith(color: c.inkMuted)),
                ],
              ),
            ),
          ],
        );
}

/// بطاقاتٌ متجاورة بارتفاعٍ واحد: تسميةٌ في سطرين بجانب تسميةٍ في سطرٍ لا تترك بطاقتين متفاوتتين.
///
/// وحين يكبر خطُّ الجهاز فلا تسع الخانةُ كلمتَها تنقسم إلى صفّين بدل أن تتكسّر التسمياتُ حرفاً حرفاً:
/// أربعٌ في صفٍّ تصير اثنتين واثنتين.
class StatRow extends StatelessWidget {
  const StatRow({
    super.key,
    required this.children,
    this.spacing = 8,
    this.minCellWidth = 76,
  });

  final List<Widget> children;
  final double spacing;

  /// أضيقُ خانةٍ بخطٍّ عاديّ، وتتّسع بنسبة خطّ الجهاز.
  final double minCellWidth;

  @override
  Widget build(BuildContext context) {
    final scale = MediaQuery.textScalerOf(context).scale(1);

    return LayoutBuilder(
      builder: (context, constraints) {
        var columns = children.length;

        while (columns > 1 && constraints.maxWidth / columns < minCellWidth * scale) {
          columns = (columns / 2).ceil();
        }

        return Column(
          spacing: spacing,
          children: [
            for (var i = 0; i < children.length; i += columns)
              IntrinsicHeight(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: spacing,
                  children: [
                    for (final child in children.skip(i).take(columns))
                      Expanded(child: child),
                  ],
                ),
              ),
          ],
        );
      },
    );
  }
}
