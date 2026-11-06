import 'package:flutter/material.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

/// اختيارُ النقاط: منحٌ أو خصم، ثم قيمةٌ من قيمٍ معدودة ظاهرةٍ كلُّها — لا رقمٌ يُكتب.
///
/// [remaining] ما بقي للأستاذ في حدّه اليومي، و`null` لمن لا حدَّ عليه؛ وما زاد عنه من القيم يظهر معطَّلاً
/// ليعرف لماذا لا يُختار. والخصمُ خارج الحدّ. وقيمةُ منحةٍ قديمة من خارج القائمة تُضاف إليها وهي تُصحَّح.
class PointsPicker extends StatelessWidget {
  const PointsPicker({
    super.key,
    required this.value,
    required this.deduct,
    required this.onValue,
    required this.onDeduct,
    this.remaining,
    this.limit,
  });

  /// نظيرُ `PointsSettings::AWARD_VALUES` في الخادم.
  static const List<double> values = [1, 2, 5, 10, 15, 25];

  static const int _columns = 3;

  /// القيمةُ موجبةً دائماً، و[deduct] يقول إنها خصم.
  final double? value;
  final bool deduct;
  final ValueChanged<double> onValue;
  final ValueChanged<bool> onDeduct;
  final double? remaining;
  final int? limit;

  static String label(double value) =>
      value == value.roundToDouble() ? '${value.round()}' : '$value';

  bool _allowed(double choice) {
    final remaining = this.remaining;

    return deduct || remaining == null || choice <= remaining || choice == value;
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final current = value;
    final choices = [
      ...values,
      if (current != null && !values.contains(current)) current,
    ]..sort();
    final remaining = this.remaining;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: NzSpace.s3,
      children: [
        SegmentedButton<bool>(
          key: const ValueKey('points-kind'),
          showSelectedIcon: false,
          segments: const [
            ButtonSegment(value: false, label: Text('منح')),
            ButtonSegment(value: true, label: Text('خصم')),
          ],
          selected: {deduct},
          onSelectionChanged: (selection) => onDeduct(selection.first),
        ),
        for (var i = 0; i < choices.length; i += _columns)
          Row(
            spacing: NzSpace.s2,
            children: [
              for (var j = i; j < i + _columns; j++)
                Expanded(
                  child: j < choices.length
                      ? _ValueTile(
                          label: label(choices[j]),
                          selected: choices[j] == current,
                          danger: deduct,
                          onTap: _allowed(choices[j]) ? () => onValue(choices[j]) : null,
                        )
                      : const SizedBox.shrink(),
                ),
            ],
          ),
        if (remaining != null && limit != null && !deduct)
          Text(
            remaining <= 0
                ? 'بلغت حدَّك اليومي (${limit!} نقطة). والخصمُ متاح.'
                : 'بقي لك ${label(remaining)} من ${limit!} نقطة لهذا اليوم.',
            style: NzType.caption.copyWith(color: remaining <= 0 ? c.danger : c.inkMuted),
          ),
      ],
    );
  }
}

class _ValueTile extends StatelessWidget {
  const _ValueTile({
    required this.label,
    required this.selected,
    required this.danger,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final bool danger;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final background = !selected
        ? c.surfaceRaised
        : danger
        ? c.danger
        : c.primary;
    final foreground = selected
        ? c.onPrimary
        : onTap == null
        ? c.inkMuted.withValues(alpha: 0.45)
        : c.ink;

    return Semantics(
      button: true,
      selected: selected,
      enabled: onTap != null,
      label: '$label نقطة',
      excludeSemantics: true,
      child: Material(
        color: background,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(NzRadius.sm),
          side: BorderSide(color: selected ? background : c.line),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: NzSpace.s3),
            child: Center(
              child: FittedBox(
                fit: BoxFit.scaleDown,
                child: Text(
                  label,
                  maxLines: 1,
                  style: NzType.label.copyWith(
                    color: foreground,
                    fontSize: 18,
                    fontWeight: FontWeight.w700,
                    fontFeatures: const [FontFeature.tabularFigures()],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
