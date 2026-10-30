import 'package:flutter/material.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

import 'snapshot_view.dart';
import 'status_badge.dart';
import 'student_avatar.dart';

/// بطاقةُ إعلانٍ واحدة — مشتركةٌ بين تطبيقات الطالب وولي الأمر والأستاذ وتطبيق الإدارة (كلٌّ يقرأ ما وُجِّه إليه).
///
/// 🔄 1.1.0 — بهوية نزلاً كبطاقة اللوحة (`x-announcement-card`): الصورةُ بنسبة 16:9، وبلا صورةٍ نقشُ الليل وعلامةُ
/// نزلاً؛ ثم العنوانُ بالكوفي، وشاراتُ الفئات بالشطف ([NzTag])، وتاريخُ النشر. وتُفتح بلمسةٍ في
/// [AnnouncementDetailScreen] بالصورة كاملةً والنصّ كلّه.
///
/// بلا اعتمادٍ على نماذج `mousqe_core` فتأخذ حقولَها جاهزة. والشارةُ ([circleBadge]) تقول للقارئ إن الإعلانَ
/// يخصّه هو لا المعهدَ كلَّه — فيقدّر أهميّتَه بلا أن يعرف بقيّةَ المشمولين.
class AnnouncementCard extends StatelessWidget {
  const AnnouncementCard({
    super.key,
    required this.title,
    required this.body,
    this.publishedAt,
    this.circleBadge,
    this.imagePath,
    this.audience = const [],
    this.trailing,
    this.onTap,
    this.margin = const EdgeInsets.fromLTRB(NzSpace.s4, NzSpace.s2, NzSpace.s4, 0),
  });

  final String title;
  final String body;

  /// تاريخُ النشر كما وصل (ISO) — يُنسَّق «اليوم 08:12».
  final String? publishedAt;

  /// نصُّ الشارة إن كان الإعلانُ لحلقةٍ بعينها («لحلقتي»، «لحلقة ابني»)، وإلا `null`.
  final String? circleBadge;

  /// مسارُ الصورة على الخادم، يحلّه [MediaScope] إلى رابط.
  final String? imagePath;

  /// الفئاتُ المستهدفة (`students` · `guardians` · `teachers`) — تُعرض شاراتٍ بالشطف.
  final List<String> audience;

  /// ما يُلحق بآخر البطاقة (أزرارُ الإدارة مثلاً).
  final Widget? trailing;

  /// `null` يفتح صفحةَ الإعلان.
  final VoidCallback? onTap;

  final EdgeInsetsGeometry margin;

  static const audienceLabels = {
    'students': 'الطلاب',
    'guardians': 'أولياء الأمور',
    'teachers': 'الأساتذة',
  };

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Card(
      margin: margin,
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap ?? () => _open(context),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            AspectRatio(
              aspectRatio: 16 / 9,
              child: AnnouncementImage(imagePath: imagePath),
            ),
            Padding(
              padding: const EdgeInsets.all(NzSpace.s4),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: NzSpace.s2,
                children: [
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: NzSpace.s2,
                    children: [
                      Expanded(
                        child: Text(
                          title,
                          style: NzType.display3.copyWith(fontSize: 18, height: 1.5, color: c.ink),
                        ),
                      ),
                      if (circleBadge != null) StatusBadge(circleBadge!, tone: StatusTone.bronze),
                    ],
                  ),
                  Text(
                    body,
                    maxLines: 3,
                    overflow: TextOverflow.ellipsis,
                    style: NzType.body.copyWith(color: c.inkMuted),
                  ),
                  _Footer(audience: audience, publishedAt: publishedAt),
                  ?trailing,
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  void _open(BuildContext context) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => AnnouncementDetailScreen(
          title: title,
          body: body,
          publishedAt: publishedAt,
          circleBadge: circleBadge,
          imagePath: imagePath,
          audience: audience,
        ),
      ),
    );
  }
}

/// صورةُ الإعلان، أو نقشُ الليل وعلامةُ نزلاً إن لم تكن له صورة (أو تعذّر تحميلُها).
class AnnouncementImage extends StatelessWidget {
  const AnnouncementImage({super.key, this.imagePath, this.fit = BoxFit.cover});

  final String? imagePath;
  final BoxFit fit;

  /// صورةُ الإعلان من رابطها مباشرةً: الإعلاناتُ محتوىً متّصل لا صورةٌ تُصفّ في الطابور، ومخزنُ الصور
  /// ([MediaScope.load]) لطلابٍ وأساتذةٍ يُعرضون بلا شبكة. وجُرّب على المحاكي أن أوّلَ تحميلٍ عبر المخزن بعد الرفع
  /// قد يعلق في كاش الصور فيبقى الإطارُ فارغاً حتى يُعاد تشغيلُ التطبيق.
  static ImageProvider? providerOf(BuildContext context, String? path) {
    final url = MediaScope.urlOf(context, path);

    return url == null ? MediaScope.imageOf(context, path) : NetworkImage(url);
  }

  @override
  Widget build(BuildContext context) {
    final image = providerOf(context, imagePath);
    const placeholder = NzPattern(
      child: Center(
        child: NzMark(height: 56, ribbons: NzBrand.bronze, lights: NzBrand.star, semanticLabel: null),
      ),
    );

    if (image == null) {
      return placeholder;
    }

    return ColoredBox(
      color: NzBrand.night,
      child: Image(
        image: image,
        fit: fit,
        // النقشُ إلى أن تصل الصورة، لا إطارٌ فارغ؛ وكذلك إن تعذّرت.
        frameBuilder: (_, child, frame, synchronous) =>
            frame == null && !synchronous ? placeholder : child,
        errorBuilder: (_, _, _) => placeholder,
      ),
    );
  }
}

class _Footer extends StatelessWidget {
  const _Footer({required this.audience, required this.publishedAt});

  final List<String> audience;
  final String? publishedAt;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final at = publishedAt == null ? null : DateTime.tryParse(publishedAt!);

    return Wrap(
      spacing: NzSpace.s2,
      runSpacing: NzSpace.s2,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        for (final key in audience) NzTag(AnnouncementCard.audienceLabels[key] ?? key, bronze: true),
        if (publishedAt != null)
          Text(
            at == null ? publishedAt! : formatStamp(at),
            style: NzType.caption.copyWith(color: c.inkMuted),
          ),
      ],
    );
  }
}

/// صفحةُ الإعلان (1.1.0): الصورةُ كاملةً، ثم العنوانُ والفئاتُ والتاريخُ والنصُّ كلّه — نظيرُ نافذة التفاصيل في
/// اللوحة. مشتركةٌ بين التطبيقات.
class AnnouncementDetailScreen extends StatelessWidget {
  const AnnouncementDetailScreen({
    super.key,
    required this.title,
    required this.body,
    this.publishedAt,
    this.circleBadge,
    this.imagePath,
    this.audience = const [],
    this.actions = const [],
  });

  final String title;
  final String body;
  final String? publishedAt;
  final String? circleBadge;
  final String? imagePath;
  final List<String> audience;

  /// أزرارٌ في الشريط العلوي (تعديلُ الإعلان في تطبيق الإدارة).
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final hasImage = MediaScope.imageOf(context, imagePath) != null;

    return Scaffold(
      appBar: AppBar(title: const Text('الإعلان'), actions: actions),
      body: ListView(
        children: [
          // الصورةُ كاملةً بلا قصّ؛ وبلا صورةٍ يبقى نقشُ البطاقة نفسُه رأساً للصفحة.
          if (hasImage)
            ConstrainedBox(
              constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.6),
              child: AnnouncementImage(imagePath: imagePath, fit: BoxFit.contain),
            )
          else
            const AspectRatio(aspectRatio: 16 / 9, child: AnnouncementImage()),
          Padding(
            padding: const EdgeInsets.all(NzSpace.s5),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: NzSpace.s3,
              children: [
                Text(
                  title,
                  style: NzType.display3.copyWith(fontSize: 24, color: c.ink),
                ),
                if (circleBadge != null) StatusBadge(circleBadge!, tone: StatusTone.bronze),
                _Footer(audience: audience, publishedAt: publishedAt),
                const Divider(),
                SelectableText(body, style: NzType.body.copyWith(color: c.ink, height: 1.9)),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
