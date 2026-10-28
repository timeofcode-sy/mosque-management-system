import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

/// عنصرٌ في الشريط السفلي.
class PhoneNavItem {
  const PhoneNavItem({
    required this.id,
    required this.icon,
    required this.label,
    this.badge = 0,
  });

  final String id;
  final String icon;
  final String label;

  /// عددٌ ينتظر صاحبَ الحساب (أعذارٌ لم يُبتّ فيها) — صفرٌ لا يُرسم.
  final int badge;
}

/// الشريطُ السفلي بهوية نزلاً في التطبيقين: سطحٌ مرفوع بحدٍّ علويّ، والبابُ الجاري بأرضيةٍ
/// نحاسية هادئة خلف أيقونته وشريطٍ نحاسيّ مائلٍ فوقها — الميلُ 35° نفسُه الذي تُرسم به
/// أشرطةُ الشعار. زوايا 3px لا كبسولات، وتسمياتٌ ظاهرةٌ دائماً.
///
/// بدلَ [NavigationBar]: تسميتُه تلتفّ على سطرين في خانةٍ بعرض خُمس الشاشة («سجل الجلسات»)
/// ولا يُمنع ذلك فيها. وهنا التسميةُ سطرٌ واحدٌ دائماً، تُصغَّر حتى تسعها خانتُها ولا تُقصّ،
/// وتكبر مع خطّ الجهاز إلى حدٍّ يُبقي الشريطَ على ارتفاعه.
class PhoneNavBar extends StatelessWidget {
  const PhoneNavBar({
    super.key,
    required this.items,
    required this.selectedId,
    required this.onSelect,
  });

  final List<PhoneNavItem> items;
  final String selectedId;
  final ValueChanged<String> onSelect;

  static const double height = 68;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return MediaQuery.withClampedTextScaling(
      maxScaleFactor: 1.3,
      child: Material(
        color: c.surfaceRaised,
        child: DecoratedBox(
          decoration: BoxDecoration(
            border: Border(top: BorderSide(color: c.line)),
          ),
          child: SafeArea(
            top: false,
            child: SizedBox(
              height: height,
              child: Row(
                children: [
                  for (final item in items)
                    Expanded(
                      child: _NavButton(
                        item: item,
                        selected: item.id == selectedId,
                        onTap: () => onSelect(item.id),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _NavButton extends StatelessWidget {
  const _NavButton({
    required this.item,
    required this.selected,
    required this.onTap,
  });

  final PhoneNavItem item;
  final bool selected;
  final VoidCallback onTap;

  static const _motion = Duration(milliseconds: 220);

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final fg = selected ? c.bronzeInk : c.inkMuted;

    return Semantics(
      button: true,
      selected: selected,
      label: item.badge > 0
          ? '${item.label}، ${item.badge} بانتظارك'
          : item.label,
      excludeSemantics: true,
      child: InkWell(
        onTap: () {
          HapticFeedback.selectionClick();
          onTap();
        },
        splashColor: c.bronzeSoft,
        highlightColor: Colors.transparent,
        child: Stack(
          alignment: Alignment.topCenter,
          children: [
            // الشريطُ النحاسيّ المائل فوق الباب الجاري.
            AnimatedContainer(
              duration: _motion,
              curve: Curves.easeOutCubic,
              width: selected ? 28 : 0,
              height: 4,
              child: CustomPaint(painter: _RibbonPainter(c.bronzeInk)),
            ),
            Center(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Stack(
                    clipBehavior: Clip.none,
                    children: [
                      AnimatedContainer(
                        duration: _motion,
                        curve: Curves.easeOutCubic,
                        width: selected ? 60 : 40,
                        height: 32,
                        decoration: BoxDecoration(
                          color: selected ? c.bronzeSoft : Colors.transparent,
                          borderRadius: BorderRadius.circular(NzRadius.sm),
                        ),
                        alignment: Alignment.center,
                        child: NzIcon(item.icon, size: 22, color: fg),
                      ),
                      if (item.badge > 0)
                        PositionedDirectional(
                          top: -4,
                          end: -2,
                          child: CountBadge(count: item.badge),
                        ),
                    ],
                  ),
                  const SizedBox(height: NzSpace.s1),
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 2),
                    child: FittedBox(
                      fit: BoxFit.scaleDown,
                      child: AnimatedDefaultTextStyle(
                        duration: _motion,
                        style: NzType.caption.copyWith(
                          color: fg,
                          height: 1.25,
                          fontWeight:
                              selected ? FontWeight.w700 : FontWeight.w500,
                        ),
                        child: Text(item.label, maxLines: 1, softWrap: false),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// متوازي أضلاعٍ بميل الهوية (`nzSlope`) — طرفا الشريط مقصوصان لا مدوَّران.
class _RibbonPainter extends CustomPainter {
  const _RibbonPainter(this.color);

  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    if (size.width < 8) {
      return;
    }

    final run = size.height / nzSlope;
    final path = Path()
      ..moveTo(run, 0)
      ..lineTo(size.width, 0)
      ..lineTo(size.width - run, size.height)
      ..lineTo(0, size.height)
      ..close();

    canvas.drawPath(path, Paint()..color = color);
  }

  @override
  bool shouldRepaint(_RibbonPainter old) => old.color != color;
}

/// عدّادٌ أحمر صغير — على باب الشريط، وبجانب البند في «المزيد».
class CountBadge extends StatelessWidget {
  const CountBadge({super.key, required this.count});

  final int count;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Container(
      constraints: const BoxConstraints(minWidth: 18),
      padding: const EdgeInsets.symmetric(horizontal: 4),
      decoration: BoxDecoration(
        color: c.danger,
        borderRadius: BorderRadius.circular(NzRadius.sm),
        border: Border.all(color: c.surfaceRaised, width: 1.5),
      ),
      child: Text(
        count > 99 ? '99+' : '$count',
        textAlign: TextAlign.center,
        style: NzType.caption.copyWith(
          color: c.surfaceRaised,
          fontWeight: FontWeight.w700,
          height: 1.3,
        ),
      ),
    );
  }
}
