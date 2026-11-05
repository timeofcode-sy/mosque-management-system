import 'package:flutter/material.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

import 'student_avatar.dart';

/// غلافُ كتاب بنسبة 2:3 — م.10.5. الصورةُ إن رُفعت (عبر [MediaScope] المخزَّن، فالأغلفةُ كثيرة
/// وتُنزَّل مرّةً واحدة)، وإلا غلافٌ مولَّد بهوية نزلاً: ليلٌ متدرّج، وكعبٌ بلون التصنيف، وإطارٌ نحاسي،
/// والعنوانُ بالخط الكوفي.
class BookCover extends StatelessWidget {
  const BookCover({
    super.key,
    required this.title,
    this.author,
    this.coverPath,
    this.shelfColor,
    this.width = 96,
  });

  final String title;
  final String? author;
  final String? coverPath;

  /// `#RRGGBB` كما يحفظه الخادم للتصنيف.
  final String? shelfColor;
  final double width;

  static Color? parseHex(String? hex) {
    final value = hex?.replaceFirst('#', '');

    if (value == null || value.length != 6) {
      return null;
    }

    final parsed = int.tryParse(value, radix: 16);

    return parsed == null ? null : Color(0xFF000000 | parsed);
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final image = MediaScope.imageOf(context, coverPath);
    final stripe = parseHex(shelfColor) ?? NzBrand.bronzeDeep;
    final small = width < 64;

    // 🔄 1.2.1 — غلافٌ هادئ بدل النقش الكثيف: ليلٌ متدرّج، وكعبٌ بلون الرفّ يحدّه خطٌّ نحاسي، وإطارٌ
    // نحاسيٌّ رفيع، والعنوانُ بالكوفي، وتحته نجمةُ الهوية وحدها — فيُقرأ العنوانُ ولو صغر الغلاف.
    final spine = width * 0.09;
    final generated = DecoratedBox(
      decoration: const BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [NzBrand.nightRaised, NzBrand.night],
        ),
      ),
      child: Stack(
        children: [
          PositionedDirectional(start: 0, top: 0, bottom: 0, width: spine, child: ColoredBox(color: stripe)),
          PositionedDirectional(start: spine, top: 0, bottom: 0, width: 1, child: ColoredBox(color: NzBrand.bronze.withValues(alpha: 0.45))),
          if (!small)
            PositionedDirectional(
              start: spine + width * 0.07,
              end: width * 0.07,
              top: width * 0.07,
              bottom: width * 0.07,
              child: DecoratedBox(
                decoration: BoxDecoration(border: Border.all(color: NzBrand.bronze.withValues(alpha: 0.35))),
                child: Padding(
                  padding: EdgeInsets.all(width * 0.07),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Expanded(
                        child: Center(
                          child: Text(
                            title,
                            maxLines: 4,
                            overflow: TextOverflow.ellipsis,
                            textAlign: TextAlign.center,
                            style: NzType.label.copyWith(
                              fontFamily: NzFonts.display,
                              package: nzPackage,
                              color: NzBrand.bronze,
                              fontSize: (width / 7).clamp(12, 22),
                              height: 1.35,
                            ),
                          ),
                        ),
                      ),
                      NzIcon(NzIcons.star, size: (width / 9).clamp(10, 16), color: NzBrand.bronze.withValues(alpha: 0.7)),
                      if (author != null && width >= 80) ...[
                        SizedBox(height: width * 0.04),
                        Text(
                          author!,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          textAlign: TextAlign.center,
                          style: NzType.caption.copyWith(color: NzBrand.mist.withValues(alpha: 0.75)),
                        ),
                      ],
                    ],
                  ),
                ),
              ),
            ),
        ],
      ),
    );

    return Semantics(
      label: 'غلاف $title',
      image: true,
      child: Container(
        width: width,
        height: width * 1.5,
        decoration: BoxDecoration(
          color: NzBrand.night,
          borderRadius: BorderRadius.circular(NzRadius.sm),
          border: Border.all(color: c.line),
          boxShadow: const [BoxShadow(color: Color(0x290A241F), blurRadius: 6, offset: Offset(0, 3))],
        ),
        clipBehavior: Clip.antiAlias,
        child: image == null
            ? generated
            : Image(
                image: image,
                fit: BoxFit.cover,
                loadingBuilder: (context, child, progress) => progress == null ? child : generated,
                errorBuilder: (context, error, stackTrace) => generated,
              ),
      ),
    );
  }
}

/// رفٌّ خشبيّ تقف عليه أغلفةُ ما أنجزه القارئ — بنحاس الهوية الغامق خشباً.
class BookShelfRow extends StatelessWidget {
  const BookShelfRow({super.key, required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: NzSpace.s3),
          child: Row(crossAxisAlignment: CrossAxisAlignment.end, spacing: NzSpace.s3, children: children),
        ),
        Container(
          height: 10,
          margin: const EdgeInsets.symmetric(horizontal: NzSpace.s1),
          decoration: const BoxDecoration(
            gradient: LinearGradient(
              begin: Alignment.topCenter,
              end: Alignment.bottomCenter,
              colors: [NzBrand.bronzeShade, NzBrand.bronzeDeep],
            ),
            borderRadius: BorderRadius.all(Radius.circular(NzRadius.sm)),
          ),
        ),
      ],
    );
  }
}

/// كم بقي لموعد الإرجاع — أخضرُ في سعة، وكهرمانيٌّ حين يقترب (يومان فأقل)، وأحمرُ إن تأخّر.
class DueCountdownChip extends StatelessWidget {
  const DueCountdownChip({super.key, required this.daysLeft, this.overdue = false});

  final int daysLeft;
  final bool overdue;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final late = overdue || daysLeft < 0;
    final (ground, ink) = late
        ? (c.dangerSoft, c.danger)
        : daysLeft <= 2
            ? (c.warningSoft, c.warning)
            : (c.successSoft, c.success);

    final label = late
        ? 'متأخّر ${_days(-daysLeft)}'
        : daysLeft == 0
            ? 'موعدُه اليوم'
            : 'بقي ${_days(daysLeft)}';

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: NzSpace.s2, vertical: 2),
      decoration: BoxDecoration(color: ground, borderRadius: BorderRadius.circular(NzRadius.sm)),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        spacing: NzSpace.s1,
        children: [
          NzIcon(NzIcons.clock, size: 14, color: ink),
          Text(label, style: NzType.caption.copyWith(color: ink, fontWeight: FontWeight.w600)),
        ],
      ),
    );
  }

  /// «يومٌ واحد» · «يومان» · «3 أيام» · «11 يوماً» — العددُ بتمييزه العربي.
  static String _days(int count) => switch (count) {
        <= 1 => 'يومٌ واحد',
        2 => 'يومان',
        <= 10 => '$count أيام',
        _ => '$count يوماً',
      };
}
