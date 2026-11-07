import 'package:flutter/material.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

import 'achievements.dart';

/// رقمٌ داخل سداسيةٍ ليلية بحافّةٍ نحاسية — أرقامُ بوّابة المكتبة (1.2.1).
class HexStat extends StatelessWidget {
  const HexStat({super.key, required this.value, required this.label, this.icon, this.alert = false, this.size = 72});

  final String value;
  final String label;
  final String? icon;

  /// رقمٌ يطلب انتباهاً (المتأخرات) — بلون الخطر.
  final bool alert;
  final double size;

  @override
  Widget build(BuildContext context) {
    final height = size * 50 / 44;

    return Column(
      mainAxisSize: MainAxisSize.min,
      spacing: 6,
      children: [
        SizedBox(
          width: size,
          height: height,
          child: Stack(
            children: [
              ClipPath(clipper: const HexClipper(), child: Container(color: NzBrand.bronze.withValues(alpha: 0.45))),
              Padding(
                padding: const EdgeInsets.all(2),
                child: ClipPath(
                  clipper: const HexClipper(),
                  child: Container(
                    color: NzBrand.night,
                    alignment: Alignment.center,
                    child: Text(
                      value,
                      style: (size < 56 ? NzType.title : NzType.display3).copyWith(color: alert ? context.nz.dangerSoft : NzBrand.bronze, height: 1),
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
        Row(
          mainAxisSize: MainAxisSize.min,
          spacing: 4,
          children: [
            if (icon != null) NzIcon(icon!, size: 13, color: NzBrand.mist.withValues(alpha: 0.75)),
            Flexible(
              child: Text(label, textAlign: TextAlign.center, style: NzType.caption.copyWith(color: NzBrand.mist.withValues(alpha: 0.8))),
            ),
          ],
        ),
      ],
    );
  }
}

/// اللوحةُ الليلية فوق بوّابة المكتبة: العنوانُ بالكوفي النحاسي، وسطرٌ عن الشهر، وأرقامٌ سداسية.
class LibraryHero extends StatelessWidget {
  const LibraryHero({
    super.key,
    required this.title,
    this.overline,
    this.line,
    this.stats = const [],
    this.actions = const [],
    this.compact = false,
  });

  final String title;
  final String? overline;
  final String? line;
  final List<HexStat> stats;
  final List<Widget> actions;

  /// لوحةٌ قصيرة للهاتف: الفعلان والأرقامُ صفٌّ واحد لكلٍّ منهما.
  final bool compact;

  @override
  Widget build(BuildContext context) {
    return Container(
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(color: NzBrand.night, borderRadius: BorderRadius.circular(NzRadius.md)),
      child: Stack(
        children: [
          const Positioned.fill(child: NzPattern(scale: 0.8)),
          Padding(
            padding: EdgeInsets.all(compact ? NzSpace.s4 : NzSpace.s5),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: NzSpace.s2,
              children: [
                if (overline != null) Text(overline!, style: NzType.caption.copyWith(color: NzBrand.mist.withValues(alpha: 0.7))),
                Text(title, style: (compact ? NzType.display3 : NzType.display2).copyWith(color: NzBrand.bronze, height: 1.2)),
                if (line != null) Text(line!, style: (compact ? NzType.caption : NzType.body).copyWith(color: NzBrand.mist.withValues(alpha: 0.9))),
                if (actions.isNotEmpty) ...[
                  const SizedBox(height: NzSpace.s1),
                  if (compact)
                    Row(spacing: NzSpace.s2, children: [for (final action in actions) Expanded(child: action)])
                  else
                    Wrap(spacing: NzSpace.s2, runSpacing: NzSpace.s2, children: actions),
                ],
                if (stats.isNotEmpty) ...[
                  SizedBox(height: compact ? NzSpace.s1 : NzSpace.s3),
                  if (compact)
                    Row(crossAxisAlignment: CrossAxisAlignment.start, children: [for (final stat in stats) Expanded(child: stat)])
                  else
                    Wrap(alignment: WrapAlignment.spaceAround, spacing: NzSpace.s4, runSpacing: NzSpace.s3, children: stats),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// زرٌّ نحاسيّ على اللوحة الليلية — الفعلُ الأول في البوّابة («إعارةٌ أو إرجاع»).
class HeroAction extends StatelessWidget {
  const HeroAction({super.key, required this.label, required this.icon, required this.onPressed, this.primary = true});

  final String label;
  final String icon;
  final VoidCallback onPressed;
  final bool primary;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: primary ? NzBrand.bronze : NzBrand.mist.withValues(alpha: 0.08),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(NzRadius.md),
        side: primary ? BorderSide.none : BorderSide(color: NzBrand.mist.withValues(alpha: 0.25)),
      ),
      child: InkWell(
        onTap: onPressed,
        borderRadius: BorderRadius.circular(NzRadius.md),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: NzSpace.s3, vertical: NzSpace.s3),
          child: Align(
            widthFactor: 1,
            heightFactor: 1,
            child: Row(
              mainAxisSize: MainAxisSize.min,
              spacing: NzSpace.s2,
              children: [
                NzIcon(icon, size: 18, color: primary ? NzBrand.night : NzBrand.mist),
                Flexible(
                  child: Text(label, style: NzType.label.copyWith(color: primary ? NzBrand.night : NzBrand.mist, fontWeight: FontWeight.w600)),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// نبرةُ خبر الباب تحت بطاقته.
enum DoorTone { neutral, bronze, danger }

/// بابٌ من أبواب المكتبة: سداسيةٌ ليلية بأيقونته، وعنوانٌ وشرحٌ، وخبرٌ حيّ من داخله («2 متأخرة»).
class DoorCard extends StatelessWidget {
  const DoorCard({
    super.key,
    required this.icon,
    required this.title,
    required this.about,
    required this.onTap,
    this.news,
    this.tone = DoorTone.neutral,
    this.compact = false,
  });

  final String icon;
  final String title;
  final String about;
  final String? news;
  final DoorTone tone;
  final VoidCallback onTap;

  /// خليّةٌ في شبكة الهاتف: الأيقونةُ والعنوانُ والخبرُ بلا الشرح.
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final (ground, ink) = switch (tone) {
      DoorTone.danger => (c.dangerSoft, c.danger),
      DoorTone.bronze => (c.bronzeSoft, c.bronzeInk),
      DoorTone.neutral => (c.surfaceSunken, c.inkMuted),
    };

    if (compact) {
      return Card(
        margin: EdgeInsets.zero,
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.all(NzSpace.s3),
            child: Column(
              spacing: NzSpace.s2,
              children: [
                BadgeMedal(icon: icon, tier: 'gold', size: 36),
                Text(title, textAlign: TextAlign.center, style: NzType.label.copyWith(color: c.ink, fontWeight: FontWeight.w700)),
                if (news != null) ...[
                  const Spacer(),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: NzSpace.s2, vertical: 2),
                    decoration: BoxDecoration(color: ground, borderRadius: BorderRadius.circular(NzRadius.sm)),
                    child: Text(news!, maxLines: 2, textAlign: TextAlign.center, overflow: TextOverflow.ellipsis, style: NzType.caption.copyWith(color: ink, fontWeight: FontWeight.w600)),
                  ),
                ],
              ],
            ),
          ),
        ),
      );
    }

    return Card(
      margin: EdgeInsets.zero,
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(NzSpace.s4),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: NzSpace.s3,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: NzSpace.s3,
                children: [
                  BadgeMedal(icon: icon, tier: 'gold', size: 48),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      spacing: 2,
                      children: [
                        Text(title, style: NzType.title.copyWith(color: c.ink)),
                        Text(about, style: NzType.caption.copyWith(color: c.inkMuted)),
                      ],
                    ),
                  ),
                  NzIcon(NzIcons.chevronLeft, size: 20, color: c.inkMuted),
                ],
              ),
              if (news != null)
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: NzSpace.s3, vertical: 4),
                  decoration: BoxDecoration(color: ground, borderRadius: BorderRadius.circular(NzRadius.sm)),
                  child: Text(news!, style: NzType.caption.copyWith(color: ink, fontWeight: FontWeight.w600)),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

/// شبكةُ أبوابٍ تتّسع بعرض الشاشة: عمودٌ على الهاتف، واثنان أو ثلاثة على الأوسع.
class DoorGrid extends StatelessWidget {
  const DoorGrid({super.key, required this.children, this.minWidth = 300, this.equalRows = false});

  final List<Widget> children;
  final double minWidth;

  /// خلايا كلِّ صفٍّ بارتفاعٍ واحد.
  final bool equalRows;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final columns = (constraints.maxWidth / minWidth).floor().clamp(1, 3);
        final width = (constraints.maxWidth - NzSpace.s3 * (columns - 1)) / columns;

        if (equalRows) {
          return Column(
            spacing: NzSpace.s3,
            children: [
              for (var start = 0; start < children.length; start += columns)
                IntrinsicHeight(
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: NzSpace.s3,
                    children: [
                      for (var index = start; index < start + columns; index++)
                        Expanded(child: index < children.length ? children[index] : const SizedBox.shrink()),
                    ],
                  ),
                ),
            ],
          );
        }

        return Wrap(
          spacing: NzSpace.s3,
          runSpacing: NzSpace.s3,
          children: [for (final child in children) SizedBox(width: width, child: child)],
        );
      },
    );
  }
}

/// بلاطةُ مستوى الإنجاز عند الإرجاع: سداسيةٌ بأيقونته، واسمُه، ومعاملُه بالنحاس، وسطرٌ يشرحه.
/// المختارةُ ليليةٌ مضيئة.
class LevelTile extends StatelessWidget {
  const LevelTile({
    super.key,
    required this.icon,
    required this.label,
    required this.multiplier,
    required this.hint,
    required this.selected,
    required this.onTap,
  });

  final String icon;
  final String label;
  final String multiplier;
  final String hint;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Semantics(
      selected: selected,
      button: true,
      label: label,
      child: Material(
        color: selected ? NzBrand.night : c.surfaceRaised,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(NzRadius.md),
          side: BorderSide(color: selected ? NzBrand.bronze : c.line, width: selected ? 1.5 : 1),
        ),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(NzRadius.md),
          child: Padding(
            padding: const EdgeInsets.all(NzSpace.s3),
            child: Column(
              spacing: 4,
              children: [
                BadgeMedal(icon: icon, tier: selected ? 'gold' : 'bronze', size: 40),
                Text(label, textAlign: TextAlign.center, style: NzType.label.copyWith(color: selected ? NzBrand.mist : c.ink, fontWeight: FontWeight.w600)),
                Text(multiplier, style: NzType.title.copyWith(color: selected ? NzBrand.bronze : c.bronzeInk)),
                Text(hint, textAlign: TextAlign.center, style: NzType.caption.copyWith(color: selected ? NzBrand.mist.withValues(alpha: 0.7) : c.inkMuted)),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// السداسيةُ المسطّحة الرأس في هوية نزلاً (44×50).
class HexClipper extends CustomClipper<Path> {
  const HexClipper();

  @override
  Path getClip(Size size) {
    final w = size.width;
    final h = size.height;

    return Path()
      ..moveTo(w / 2, 0)
      ..lineTo(w, h * 0.25)
      ..lineTo(w, h * 0.75)
      ..lineTo(w / 2, h)
      ..lineTo(0, h * 0.75)
      ..lineTo(0, h * 0.25)
      ..close();
  }

  @override
  bool shouldReclip(covariant CustomClipper<Path> oldClipper) => false;
}
