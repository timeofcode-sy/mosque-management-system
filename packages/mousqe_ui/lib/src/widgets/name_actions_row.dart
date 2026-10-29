import 'package:flutter/material.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

/// فعلٌ على صفّ — زرُّ أيقونةٍ ظاهر، أو بندٌ في قائمة «إجراءات» حين لا يتّسع الصفّ.
class NameAction {
  const NameAction({
    required this.icon,
    required this.label,
    required this.onPressed,
    this.color,
  });

  final String icon;

  /// تلميحُ الزرّ واسمُ البند.
  final String label;

  /// `null` يعطّله.
  final VoidCallback? onPressed;

  /// لونُ الأيقونة حين يكون مفعّلاً (ملاحظةُ ثناءٍ أو تنبيه).
  final Color? color;
}

/// اسمٌ وبجانبه أفعالُه في سطرٍ واحد — كاسم الطالب في التفقّد مع التسميع والنقاط والملاحظة.
///
/// الأفعالُ أزرارٌ ظاهرة بنقرةٍ واحدة ما دام الاسمُ وهي يسعها السطر **بخطّ الجهاز الحاليّ
/// وعرض الشاشة**؛ فإن لم يسعها (خطٌّ مكبَّر واسمٌ طويل) اجتمعت في زرّ «إجراءات» واحد، فيبقى
/// للاسم سطرُه ولا يتكسّر الصفّ. الحكمُ بقياس الاسم نفسه، لا بعتبةٍ على حجم الخط.
class NameActionsRow extends StatelessWidget {
  const NameActionsRow({
    super.key,
    required this.name,
    required this.actions,
    this.style,
    this.leading,
    this.leadingWidth = 0,
    this.badge,
    this.badgeWidth = 0,
    this.onNameTap,
  });

  final String name;
  final List<NameAction> actions;
  final TextStyle? style;

  /// قبل الاسم (صورةُ الطالب) بعرضه الثابت [leadingWidth].
  final Widget? leading;
  final double leadingWidth;

  /// بعد الاسم (علامةُ «بانتظار المزامنة») بعرضه [badgeWidth].
  final Widget? badge;
  final double badgeWidth;

  /// نقرةٌ على الاسم (ملفُّ الطالب).
  final VoidCallback? onNameTap;

  /// عرضُ زرّ الفعل: `IconButton` بكثافةٍ مضغوطة (48 − 8).
  static const double actionWidth = 40;
  static const double _gap = 6;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final textStyle = DefaultTextStyle.of(context).style.merge(style);
        final room = constraints.maxWidth -
            (leading == null ? 0 : leadingWidth + _gap) -
            (badge == null ? 0 : badgeWidth + _gap) -
            actions.length * actionWidth;
        final inline = _fitsOneLine(context, textStyle, room);

        Widget label = Text(
          name,
          style: style,
          maxLines: inline ? 1 : 2,
          overflow: TextOverflow.ellipsis,
        );
        if (onNameTap != null) {
          label = InkWell(onTap: onNameTap, child: label);
        }

        return Row(
          children: [
            if (leading != null) ...[leading!, const SizedBox(width: _gap)],
            Expanded(
              child: Row(
                children: [
                  Flexible(child: label),
                  if (badge != null) ...[const SizedBox(width: _gap), badge!],
                ],
              ),
            ),
            if (inline)
              for (final action in actions)
                IconButton(
                  tooltip: action.label,
                  visualDensity: VisualDensity.compact,
                  icon: NzIcon(
                    action.icon,
                    size: 20,
                    color: action.onPressed == null ? null : action.color,
                  ),
                  onPressed: action.onPressed,
                )
            else
              _ActionsMenu(actions: actions),
          ],
        );
      },
    );
  }

  bool _fitsOneLine(BuildContext context, TextStyle style, double room) {
    if (room <= 0) {
      return false;
    }

    final painter = TextPainter(
      text: TextSpan(text: name, style: style),
      textDirection: Directionality.of(context),
      textScaler: MediaQuery.textScalerOf(context),
      maxLines: 1,
    )..layout(maxWidth: room);
    final fits = !painter.didExceedMaxLines;
    painter.dispose();

    return fits;
  }
}

class _ActionsMenu extends StatelessWidget {
  const _ActionsMenu({required this.actions});

  final List<NameAction> actions;

  @override
  Widget build(BuildContext context) {
    return MenuAnchor(
      menuChildren: [
        for (final action in actions)
          MenuItemButton(
            leadingIcon: NzIcon(
              action.icon,
              size: 18,
              color: action.onPressed == null ? null : action.color,
            ),
            onPressed: action.onPressed,
            child: Text(action.label),
          ),
      ],
      builder: (context, controller, _) => IconButton(
        tooltip: 'إجراءات',
        visualDensity: VisualDensity.compact,
        icon: const NzIcon(NzIcons.more),
        onPressed: () => controller.isOpen ? controller.close() : controller.open(),
      ),
    );
  }
}
