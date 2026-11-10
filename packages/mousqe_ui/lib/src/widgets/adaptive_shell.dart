import 'package:flutter/material.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

import '../brand/brand.dart';
import 'phone_nav_bar.dart';

/// عرضُ النافذة الذي تبدأ عنده الواجهةُ العريضة: قائمةٌ جانبية بدل الشريط السفلي.
bool isWideLayout(BuildContext context) => MediaQuery.sizeOf(context).width >= NzBreakpoint.medium;

/// أقصى عرضٍ لمحتوى صفحةٍ في الواجهة العريضة — سطورٌ تُقرأ لا تمتدّ على عرض الحاسوب.
const double nzReadableWidth = 960;

/// 🔄 1.3.0 — هيكلُ أسطح الأستاذ ووليّ الأمر والطالب على الهاتف والحاسوب.
///
/// دون 600px كما كان: الشريطُ السفلي ([PhoneNavBar]). ومن 600px قائمةٌ جانبية على اليمين — شريطٌ مطويّ
/// بالأيقونات دون 1024px، وقائمةٌ بالأسماء فوقها — والمحتوى في عمودٍ مقروء ([nzReadableWidth]) وسط ما بقي.
/// والأبوابُ في [trailing] (المزيد) تنزل إلى أسفل القائمة، حيث يتوقّعها صاحبُ الحاسوب.
///
/// الهيكلُ لا يملك الألسنة: [body] هو `IndexedStack` السطح نفسُه، فتبقى مكدّساتُه وزياراتُه كما هي.
class AdaptiveShell extends StatelessWidget {
  const AdaptiveShell({
    super.key,
    required this.items,
    required this.selectedId,
    required this.onSelect,
    required this.body,
    this.trailing = const [],
    this.title,
  });

  final List<PhoneNavItem> items;

  /// أبوابٌ تُرسم أسفلَ القائمة الجانبية، وفي آخر الشريط السفلي على الهاتف.
  final List<PhoneNavItem> trailing;

  final String selectedId;
  final ValueChanged<String> onSelect;
  final Widget body;

  /// عنوانٌ تحت العلامة في رأس القائمة — اسمُ الصفة («الأستاذ»).
  final String? title;

  @override
  Widget build(BuildContext context) {
    final width = MediaQuery.sizeOf(context).width;

    if (width < NzBreakpoint.medium) {
      return Scaffold(
        body: body,
        bottomNavigationBar: PhoneNavBar(
          selectedId: selectedId,
          onSelect: onSelect,
          items: [...items, ...trailing],
        ),
      );
    }

    final rail = width < NzBreakpoint.expanded;

    return Scaffold(
      body: Row(
        children: [
          SideNav(
            items: items,
            trailing: trailing,
            selectedId: selectedId,
            onSelect: onSelect,
            rail: rail,
            title: title,
          ),
          Expanded(child: ReadableWidth(child: body)),
        ],
      ),
    );
  }
}

/// لسانٌ في [AdaptiveShell] بملّاحه على الحاسوب: ما يُفتح منه يُفتح إلى جانب القائمة الجانبية وفي عمودها
/// المقروء، ويبقى مكدّسُ كلِّ لسانٍ حين يُترك ويُعاد إليه — كأبواب الإدارة.
///
/// وعلى الهاتف يُعاد [child] كما هو: الشاشةُ المفتوحة تغطّي الشريطَ السفلي كما كانت. والحواراتُ في
/// الحالين على الملّاح الجذر (افتراضيُّ `showDialog`).
class TabNavigator extends StatefulWidget {
  const TabNavigator({super.key, required this.child});

  final Widget child;

  @override
  State<TabNavigator> createState() => _TabNavigatorState();
}

class _TabNavigatorState extends State<TabNavigator> {
  final _navigator = GlobalKey<NavigatorState>();

  @override
  Widget build(BuildContext context) {
    if (!isWideLayout(context)) {
      return widget.child;
    }

    // صفحةٌ جذرٌ تُبنى من [child] في كل بناء — فما يتغيّر فوقه (ابنٌ اختير) يصلها — وما يُدفع فوقها
    // صفحاتٌ بلا Page كما في كل مكان.
    return NavigatorPopHandler(
      onPopWithResult: (_) => _navigator.currentState?.maybePop(),
      child: Navigator(
        key: _navigator,
        pages: [MaterialPage<void>(child: widget.child)],
        onDidRemovePage: (_) {},
      ),
    );
  }
}

/// المحتوى في عمودٍ لا يتجاوز [maxWidth] وسط المساحة — والأرضيةُ حوله بلون الصفحة.
class ReadableWidth extends StatelessWidget {
  const ReadableWidth({super.key, required this.child, this.maxWidth = nzReadableWidth});

  final Widget child;
  final double maxWidth;

  @override
  Widget build(BuildContext context) {
    return Align(
      alignment: Alignment.topCenter,
      child: ConstrainedBox(
        constraints: BoxConstraints(maxWidth: maxWidth),
        child: child,
      ),
    );
  }
}

/// القائمةُ الجانبية: العلامةُ، ثم الأبواب، ثم [trailing] في الأسفل.
class SideNav extends StatelessWidget {
  const SideNav({
    super.key,
    required this.items,
    required this.selectedId,
    required this.onSelect,
    this.trailing = const [],
    this.rail = false,
    this.title,
  });

  final List<PhoneNavItem> items;
  final List<PhoneNavItem> trailing;
  final String selectedId;
  final ValueChanged<String> onSelect;
  final bool rail;
  final String? title;

  static const double fullWidth = 240;
  static const double railWidth = 80;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    Widget tile(PhoneNavItem item) => _SideNavTile(
          item: item,
          selected: item.id == selectedId,
          rail: rail,
          onTap: () => onSelect(item.id),
        );

    return Material(
      color: c.surfaceRaised,
      child: DecoratedBox(
        decoration: BoxDecoration(
          border: BorderDirectional(end: BorderSide(color: c.line)),
        ),
        child: SizedBox(
          width: rail ? railWidth : fullWidth,
          child: SafeArea(
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: NzSpace.s2, vertical: NzSpace.s4),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Padding(
                    padding: const EdgeInsets.only(bottom: NzSpace.s4),
                    child: Column(
                      children: [
                        const BrandGlyph(height: 40),
                        if (!rail && title != null) ...[
                          const SizedBox(height: NzSpace.s2),
                          Text(title!, style: NzType.caption.copyWith(color: c.inkMuted)),
                        ],
                      ],
                    ),
                  ),
                  Expanded(
                    child: ListView(
                      padding: EdgeInsets.zero,
                      children: [for (final item in items) tile(item)],
                    ),
                  ),
                  if (trailing.isNotEmpty) ...[
                    Divider(height: NzSpace.s4, color: c.line),
                    for (final item in trailing) tile(item),
                  ],
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _SideNavTile extends StatelessWidget {
  const _SideNavTile({required this.item, required this.selected, required this.rail, required this.onTap});

  final PhoneNavItem item;
  final bool selected;
  final bool rail;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final fg = selected ? c.bronzeInk : c.ink;
    final radius = BorderRadius.circular(NzRadius.sm);

    final tile = Semantics(
      selected: selected,
      button: true,
      label: item.label,
      child: Material(
        color: selected ? c.bronzeSoft : Colors.transparent,
        borderRadius: radius,
        child: InkWell(
          borderRadius: radius,
          hoverColor: c.surfaceSunken,
          onTap: onTap,
          child: SizedBox(
            height: rail ? 48 : 44,
            child: Padding(
              padding: EdgeInsetsDirectional.symmetric(horizontal: rail ? 0 : NzSpace.s3),
              child: Row(
                mainAxisAlignment: rail ? MainAxisAlignment.center : MainAxisAlignment.start,
                children: [
                  NzIcon(item.icon, size: 22, color: fg),
                  if (!rail) ...[
                    const SizedBox(width: NzSpace.s3),
                    Expanded(
                      child: Text(
                        item.label,
                        overflow: TextOverflow.ellipsis,
                        style: NzType.label.copyWith(
                          fontSize: 14,
                          color: fg,
                          fontWeight: selected ? FontWeight.w600 : FontWeight.w500,
                        ),
                      ),
                    ),
                  ],
                  if (item.badge > 0 && !rail) CountBadge(count: item.badge),
                ],
              ),
            ),
          ),
        ),
      ),
    );

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 1),
      child: rail ? Tooltip(message: item.label, child: tile) : tile,
    );
  }
}

/// ورقةٌ سفلية على الهاتف، وحوارٌ في وسط النافذة على الحاسوب — ورقةٌ بعرض الحاسوب تملأ أسفلَه بلا معنى.
Future<T?> showAdaptiveSheet<T>({
  required BuildContext context,
  required WidgetBuilder builder,
  bool useRootNavigator = false,
  double maxWidth = 520,
}) {
  if (!isWideLayout(context)) {
    return showModalBottomSheet<T>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      useRootNavigator: useRootNavigator,
      builder: builder,
    );
  }

  return showDialog<T>(
    context: context,
    useRootNavigator: useRootNavigator,
    builder: (dialog) => Dialog(
      child: ConstrainedBox(
        constraints: BoxConstraints(maxWidth: maxWidth),
        child: Padding(
          padding: const EdgeInsets.only(top: NzSpace.s4),
          child: SingleChildScrollView(child: builder(dialog)),
        ),
      ),
    ),
  );
}

/// بطاقاتٌ في عمودٍ على الهاتف، وفي عمودين أو أكثر حين يتّسع العرضُ لبطاقتين من [minTileWidth].
///
/// صفوفٌ لا شبكةٌ ثابتةُ الارتفاع: البطاقاتُ مختلفةُ الطول، وكلُّ صفٍّ بطولِ أطولِها.
class AdaptiveColumns extends StatelessWidget {
  const AdaptiveColumns({
    super.key,
    required this.children,
    this.minTileWidth = 360,
    this.spacing = NzSpace.s2,
    this.maxColumns = 3,
  });

  final List<Widget> children;
  final double minTileWidth;
  final double spacing;
  final int maxColumns;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final fit = ((constraints.maxWidth + spacing) / (minTileWidth + spacing)).floor();
        final columns = fit.clamp(1, maxColumns);

        if (columns == 1) {
          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: spacing,
            children: children,
          );
        }

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: spacing,
          children: [
            for (var start = 0; start < children.length; start += columns)
              IntrinsicHeight(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: spacing,
                  children: [
                    for (var i = start; i < start + columns; i++)
                      Expanded(child: i < children.length ? children[i] : const SizedBox.shrink()),
                  ],
                ),
              ),
          ],
        );
      },
    );
  }
}
