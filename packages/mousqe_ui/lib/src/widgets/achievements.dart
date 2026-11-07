import 'package:flutter/material.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

import '../format/dates.dart';
import 'student_avatar.dart';

/// وسامٌ سداسيٌّ بسداسية الهوية — م.10.5. الرتبةُ تحكم لونه وحده من ألوان نزلاً الثابتة:
/// الذهبيُّ ليلٌ بنحاس، والفضيُّ أرضيةٌ غائرة بحبر، والبرونزيُّ نحاسٌ فاتح بحبرٍ نحاسيّ.
/// والمقفلُ (لم يُنل بعد) باهتٌ بلا لون، و[count] يُظهر «×3» لما نيل مراراً.
class BadgeMedal extends StatelessWidget {
  const BadgeMedal({
    super.key,
    required this.icon,
    this.tier = 'bronze',
    this.size = 56,
    this.locked = false,
    this.count = 1,
    this.semanticLabel,
  });

  final String icon;
  final String tier;
  final double size;
  final bool locked;
  final int count;
  final String? semanticLabel;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    final (ground, ink, ring) = locked
        ? (c.surfaceSunken, c.inkMuted, c.line)
        : switch (tier) {
            'gold' => (NzBrand.night, NzBrand.bronze, NzBrand.bronze),
            'silver' => (c.surfaceSunken, c.ink, c.inkMuted),
            _ => (c.bronzeSoft, c.bronzeInk, c.bronzeInk),
          };

    final height = size * 50 / 44;

    return Semantics(
      label: semanticLabel,
      image: semanticLabel != null,
      child: SizedBox(
        width: size,
        height: height,
        child: Stack(
          clipBehavior: Clip.none,
          children: [
            ClipPath(clipper: const _Hex(), child: Container(color: ring)),
            Padding(
              padding: EdgeInsets.all(size * 0.05),
              child: ClipPath(
                clipper: const _Hex(),
                child: Container(
                  color: ground,
                  alignment: Alignment.center,
                  child: NzIcon(locked ? NzIcons.lockClosed : icon, size: size * 0.46, color: ink),
                ),
              ),
            ),
            if (count > 1)
              PositionedDirectional(
                bottom: -2,
                start: -4,
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
                  decoration: BoxDecoration(color: c.primary, borderRadius: BorderRadius.circular(NzRadius.sm)),
                  child: Text('×$count', style: NzType.caption.copyWith(color: c.onPrimary, fontWeight: FontWeight.w700)),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _Hex extends CustomClipper<Path> {
  const _Hex();

  @override
  Path getClip(Size s) => Path()
    ..moveTo(s.width / 2, 0)
    ..lineTo(s.width, s.height * .25)
    ..lineTo(s.width, s.height * .75)
    ..lineTo(s.width / 2, s.height)
    ..lineTo(0, s.height * .75)
    ..lineTo(0, s.height * .25)
    ..close();

  @override
  bool shouldReclip(covariant CustomClipper<Path> oldClipper) => false;
}

/// شريطٌ يُعلن آخرَ وسامٍ ناله الطالب — يظهر مرّةً في الرئيسية بحركة كشفٍ وبريق، على ليل الهوية.
class NewBadgeBanner extends StatefulWidget {
  const NewBadgeBanner({
    super.key,
    required this.name,
    required this.icon,
    this.tier = 'bronze',
    this.detail,
    this.onTap,
  });

  final String name;
  final String icon;
  final String tier;
  final String? detail;
  final VoidCallback? onTap;

  @override
  State<NewBadgeBanner> createState() => _NewBadgeBannerState();
}

class _NewBadgeBannerState extends State<NewBadgeBanner> with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(vsync: this, duration: const Duration(milliseconds: 900));

  @override
  void initState() {
    super.initState();

    // تقليلُ الحركة في الجهاز يُظهر الشريط ثابتاً.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) {
        return;
      }

      MediaQuery.disableAnimationsOf(context) ? _controller.value = 1 : _controller.forward();
    });
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final curve = CurvedAnimation(parent: _controller, curve: Curves.easeOutBack);

    return FadeTransition(
      opacity: _controller,
      child: ScaleTransition(
        scale: Tween(begin: 0.92, end: 1.0).animate(curve),
        child: Material(
          color: NzBrand.night,
          borderRadius: BorderRadius.circular(NzRadius.md),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: widget.onTap,
            child: Stack(
              children: [
                const Positioned.fill(child: NzPattern(scale: 0.8)),
                Padding(
                  padding: const EdgeInsets.all(NzSpace.s4),
                  child: Row(
                    spacing: NzSpace.s3,
                    children: [
                      RotationTransition(
                        turns: Tween(begin: -0.08, end: 0.0).animate(curve),
                        child: BadgeMedal(icon: widget.icon, tier: widget.tier, size: 52),
                      ),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          spacing: 2,
                          children: [
                            Text('وسامٌ جديد', style: NzType.caption.copyWith(color: NzBrand.bronze)),
                            Text(widget.name, style: NzType.title.copyWith(color: NzBrand.mist)),
                            if (widget.detail != null)
                              Text(widget.detail!, style: NzType.caption.copyWith(color: NzBrand.mist.withValues(alpha: 0.8))),
                          ],
                        ),
                      ),
                      const NzIcon(NzIcons.chevronLeft, size: 20, color: NzBrand.bronze),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// سطرٌ في المنصّة أو اللوحة: رتبةٌ واسمٌ وسطرٌ ثانٍ («80 نقطة · 4 كتب»).
typedef PodiumEntry = ({int rank, String name, String detail, String? photoPath, bool isMe});

/// منصّةُ الثلاثة الأوائل — الأوّلُ في الوسط أعلاهم على ليل الهوية، والثاني والثالث جانبيه.
class LeaderboardPodium extends StatelessWidget {
  const LeaderboardPodium({super.key, required this.entries, this.onTap});

  final List<PodiumEntry> entries;

  /// يفتح ملفَّ صاحب هذا المكان — الطاقمُ وحده يملكه، فالطالبُ لا يُمرَّر له.
  final ValueChanged<int>? onTap;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    Widget slot(int index, double height) {
      final entry = index < entries.length ? entries[index] : null;
      final first = index == 0;

      final slotBody = Column(
          mainAxisAlignment: MainAxisAlignment.end,
          spacing: NzSpace.s1,
          children: [
            if (entry != null) ...[
              StudentAvatar(photoPath: entry.photoPath, size: first ? 52 : 40),
              Text(
                entry.name,
                maxLines: 2,
                textAlign: TextAlign.center,
                overflow: TextOverflow.ellipsis,
                style: NzType.label.copyWith(color: c.ink, fontWeight: entry.isMe ? FontWeight.w800 : FontWeight.w600),
              ),
              Text(entry.detail, textAlign: TextAlign.center, style: NzType.caption.copyWith(color: c.inkMuted)),
            ],
            Container(
              height: height,
              width: double.infinity,
              alignment: Alignment.center,
              decoration: BoxDecoration(
                color: first ? NzBrand.night : (index == 1 ? c.surfaceSunken : c.bronzeSoft),
                borderRadius: const BorderRadius.vertical(top: Radius.circular(NzRadius.md)),
                border: entry?.isMe == true ? Border.all(color: c.primary, width: 2) : null,
              ),
              child: Text(
                entry == null ? '' : '${entry.rank}',
                style: NzType.display3.copyWith(color: first ? NzBrand.bronze : c.bronzeInk),
              ),
            ),
          ],
      );

      return Expanded(
        child: entry == null || onTap == null ? slotBody : InkWell(onTap: () => onTap!(index), child: slotBody),
      );
    }

    return Row(
      crossAxisAlignment: CrossAxisAlignment.end,
      spacing: NzSpace.s2,
      children: [slot(1, 64), slot(0, 92), slot(2, 48)],
    );
  }
}

/// صاحبُ وسامٍ على جدار الشرف — اسمُه والشارة، ونطاقُها إن عُرض الجدارُ لأكثر من حلقة.
typedef HonourWallLine = ({String student, String badge, String icon, String tier, String? scope});

/// جدارُ الشرف — م.10.5: أصحابُ شارات آخر فترةٍ أُغلقت بأسمائهم، على ليل الهوية ونقشها.
/// يعرضه الطالبُ ووليُّ الأمر لحلقته في «الإنجازات»، والمشرفُ للمعهد كلّه في رئيسية الإدارة.
class HonourWallPanel extends StatelessWidget {
  const HonourWallPanel({super.key, required this.lines, this.from, this.to, this.margin = EdgeInsets.zero});

  final List<HonourWallLine> lines;
  final DateTime? from;
  final DateTime? to;
  final EdgeInsetsGeometry margin;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: margin,
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(color: NzBrand.night, borderRadius: BorderRadius.circular(NzRadius.md)),
      child: Stack(
        children: [
          const Positioned.fill(child: NzPattern(scale: 0.8)),
          Padding(
            padding: const EdgeInsets.all(NzSpace.s4),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: NzSpace.s3,
              children: [
                if (from != null && to != null)
                  Text(
                    'من ${formatLongDate(from!, withWeekday: false, withYear: false)} إلى ${formatLongDate(to!, withWeekday: false, withYear: false)}',
                    style: NzType.caption.copyWith(color: NzBrand.bronze),
                  ),
                for (final line in lines)
                  Row(
                    spacing: NzSpace.s3,
                    children: [
                      BadgeMedal(icon: line.icon, tier: line.tier, size: 40),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(line.student, style: NzType.label.copyWith(color: NzBrand.mist, fontWeight: FontWeight.w600)),
                            Text(
                              line.scope == null ? line.badge : '${line.badge} · ${line.scope}',
                              style: NzType.caption.copyWith(color: NzBrand.bronze),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
