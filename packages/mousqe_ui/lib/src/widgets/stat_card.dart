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
  });

  final String value;
  final String label;

  /// اسمُ أيقونةٍ من [NzIcons] — زخرفيةٌ فلا اسمَ لها في شجرة الإتاحة (التسمية تكفي).
  final String? icon;

  /// سطرٌ ثانوي تحت الرقم («من أصل 30 يوماً»).
  final String? hint;

  /// 🔄 1.1.0 — البطاقةُ تُفتح: «الطلاب» إلى بابهم، و«الحلقات» إلى بابها… ومعها سهمٌ يقول إنها تُضغط.
  final VoidCallback? onTap;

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
          border: Border.all(color: c.line),
          borderRadius: BorderRadius.circular(NzRadius.md),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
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
            const SizedBox(height: NzSpace.s1),
            Text(
              value,
              style: NzType.display3.copyWith(
                color: c.ink,
                fontWeight: FontWeight.w700,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            ),
            if (hint != null)
              Text(hint!, style: NzType.caption.copyWith(color: c.inkMuted)),
          ],
        ),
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
}
