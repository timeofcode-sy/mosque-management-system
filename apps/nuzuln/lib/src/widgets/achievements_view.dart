import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

/// «إنجازاتي» — م.10.5: خزانةُ الأوسمة مجمَّعةً بالمجال، ثم «في الطريق» إلى العتبات التالية،
/// ثم جدارُ شرف الحلقة لآخر أسبوعٍ أُغلق. يستعملها الطالب لنفسه ووليُّ الأمر لابنه.
class AchievementsScreen extends StatelessWidget {
  const AchievementsScreen({super.key, required this.load, this.title = 'إنجازاتي', this.ownerName});

  final Future<Loaded<BadgeCabinet>> Function() load;
  final String title;

  /// اسمُ الابن حين يقرؤها وليُّ أمره — «إنجازات عمر».
  final String? ownerName;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(ownerName == null ? title : '$title · $ownerName')),
      body: SnapshotView<BadgeCabinet>(
        load: load,
        errorMessageBuilder: messageFor,
        builder: (context, cabinet) => AchievementsBody(cabinet: cabinet),
      ),
    );
  }
}

class AchievementsBody extends StatelessWidget {
  const AchievementsBody({super.key, required this.cabinet});

  final BadgeCabinet cabinet;

  static const _categories = {
    'quran': 'القرآن',
    'hadith': 'الحديث',
    'mutun': 'المتون',
    'behavior': 'الأدب',
    'attendance': 'الحضور',
    'exams': 'الاختبارات',
    'library': 'المكتبة',
    'service': 'التطوّع والخدمة',
    'general': 'عامّة',
  };

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final groups = cabinet.grouped;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _Summary(total: cabinet.earned.length, kinds: groups.length),
        if (groups.isEmpty)
          const Padding(
            padding: EdgeInsets.all(NzSpace.s4),
            child: EmptyState(
              icon: NzIcons.medal,
              message: 'لم تُنل أوسمةٌ بعد.\nأوّلُ جزءٍ يُحفظ، وأوّلُ كتابٍ يُقرأ، وأدبُ الأسبوع — كلُّها أوسمة.',
            ),
          ),
        for (final MapEntry(key: category, value: label) in _categories.entries)
          if (groups.where((group) => group.latest.badge.category == category).toList() case final inCategory
              when inCategory.isNotEmpty) ...[
            _Heading(label),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: NzSpace.s4),
              child: Wrap(
                spacing: NzSpace.s3,
                runSpacing: NzSpace.s4,
                children: [
                  for (final group in inCategory)
                    _MedalTile(
                      award: group.latest,
                      count: group.count,
                      onTap: () => _showAward(context, group.latest, group.count),
                    ),
                ],
              ),
            ),
          ],
        if (cabinet.next.isNotEmpty) ...[
          const _Heading('في الطريق'),
          for (final progress in cabinet.next.take(6)) _ProgressTile(progress: progress),
        ],
        if (cabinet.honourWall.entries.isNotEmpty) ...[
          const _Heading('جدار شرف الحلقة'),
          _HonourWall(wall: cabinet.honourWall),
        ],
        SizedBox(height: NzSpace.s5, child: ColoredBox(color: c.surface)),
      ],
    );
  }

  static void _showAward(BuildContext context, BadgeAward award, int count) {
    final c = context.nz;
    final awardedOn = DateTime.tryParse(award.awardedOn ?? '');

    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (context) => Padding(
        padding: const EdgeInsets.fromLTRB(NzSpace.s5, 0, NzSpace.s5, NzSpace.s6),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          spacing: NzSpace.s2,
          children: [
            BadgeMedal(icon: award.badge.icon, tier: award.badge.tier, size: 88, count: count),
            const SizedBox(height: NzSpace.s2),
            Text(award.badge.name, style: NzType.display3.copyWith(color: c.ink)),
            if (award.badge.description != null)
              Text(award.badge.description!, textAlign: TextAlign.center, style: NzType.body.copyWith(color: c.inkMuted)),
            Wrap(
              alignment: WrapAlignment.center,
              spacing: NzSpace.s2,
              runSpacing: NzSpace.s2,
              children: [
                if (award.scope != null) NzTag(award.scope!),
                if (award.rank != null) NzTag('المرتبة ${award.rank}', bronze: true),
                if (award.valueLabel != null) NzTag(award.valueLabel!, bronze: true),
              ],
            ),
            if (awardedOn != null)
              Text('نالَه ${formatLongDate(awardedOn)}', style: NzType.caption.copyWith(color: c.inkMuted)),
            if (award.note != null)
              Container(
                width: double.infinity,
                padding: const EdgeInsets.all(NzSpace.s3),
                decoration: BoxDecoration(color: c.bronzeSoft, borderRadius: BorderRadius.circular(NzRadius.md)),
                child: Text(
                  award.awardedBy == null ? award.note! : '«${award.note!}» — ${award.awardedBy}',
                  style: NzType.body.copyWith(color: c.bronzeInk),
                ),
              ),
            if (count > 1)
              Text('ناله $count مرّات', style: NzType.label.copyWith(color: c.bronzeInk)),
          ],
        ),
      ),
    );
  }
}

class _Summary extends StatelessWidget {
  const _Summary({required this.total, required this.kinds});

  final int total;
  final int kinds;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.fromLTRB(NzSpace.s4, NzSpace.s4, NzSpace.s4, 0),
      height: 116,
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(color: NzBrand.night, borderRadius: BorderRadius.circular(NzRadius.md)),
      child: Stack(
        children: [
          const Positioned.fill(child: NzPattern(scale: 0.8)),
          Padding(
            padding: const EdgeInsets.all(NzSpace.s4),
            child: Row(
              spacing: NzSpace.s4,
              children: [
                const BadgeMedal(icon: NzIcons.trophy, tier: 'gold', size: 64),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisAlignment: MainAxisAlignment.center,
                    spacing: 2,
                    children: [
                      Text('$total', style: NzType.display2.copyWith(color: NzBrand.bronze, height: 1.1)),
                      Text(
                        total == 0 ? 'لا أوسمة بعد' : 'وساماً من $kinds شارة',
                        style: NzType.label.copyWith(color: NzBrand.mist),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _Heading extends StatelessWidget {
  const _Heading(this.text);

  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(NzSpace.s4, NzSpace.s5, NzSpace.s4, NzSpace.s3),
      child: Text(text, style: Theme.of(context).textTheme.titleMedium),
    );
  }
}

class _MedalTile extends StatelessWidget {
  const _MedalTile({required this.award, required this.count, required this.onTap});

  final BadgeAward award;
  final int count;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: 88,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(NzRadius.md),
        child: Column(
          spacing: NzSpace.s1,
          children: [
            BadgeMedal(icon: award.badge.icon, tier: award.badge.tier, count: count, semanticLabel: award.badge.name),
            Text(
              award.badge.name,
              maxLines: 2,
              textAlign: TextAlign.center,
              overflow: TextOverflow.ellipsis,
              style: NzType.caption.copyWith(color: context.nz.ink, fontWeight: FontWeight.w600),
            ),
          ],
        ),
      ),
    );
  }
}

class _ProgressTile extends StatelessWidget {
  const _ProgressTile({required this.progress});

  final BadgeProgress progress;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final remaining = progress.remaining == progress.remaining.roundToDouble()
        ? '${progress.remaining.round()}'
        : '${progress.remaining}';

    return Card(
      margin: const EdgeInsets.fromLTRB(NzSpace.s4, 0, NzSpace.s4, NzSpace.s2),
      child: Padding(
        padding: const EdgeInsets.all(NzSpace.s3),
        child: Row(
          spacing: NzSpace.s3,
          children: [
            BadgeMedal(icon: progress.badge.icon, tier: progress.badge.tier, size: 44, locked: true),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: NzSpace.s1,
                children: [
                  Text(progress.badge.name, style: NzType.label.copyWith(color: c.ink, fontWeight: FontWeight.w600)),
                  ClipRRect(
                    borderRadius: BorderRadius.circular(NzRadius.sm),
                    child: LinearProgressIndicator(
                      value: progress.percent / 100,
                      minHeight: 6,
                      color: c.bronzeInk,
                      backgroundColor: c.surfaceSunken,
                    ),
                  ),
                  Text(
                    'بقي $remaining ${progress.badge.unit ?? ''}',
                    style: NzType.caption.copyWith(color: c.inkMuted),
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

class _HonourWall extends StatelessWidget {
  const _HonourWall({required this.wall});

  final HonourWall wall;

  @override
  Widget build(BuildContext context) {
    final from = DateTime.tryParse(wall.from ?? '');
    final to = DateTime.tryParse(wall.to ?? '');

    return Container(
      margin: const EdgeInsets.symmetric(horizontal: NzSpace.s4),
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
                    'من ${formatLongDate(from, withWeekday: false, withYear: false)} إلى ${formatLongDate(to, withWeekday: false, withYear: false)}',
                    style: NzType.caption.copyWith(color: NzBrand.bronze),
                  ),
                for (final entry in wall.entries)
                  Row(
                    spacing: NzSpace.s3,
                    children: [
                      BadgeMedal(icon: entry.icon, tier: entry.tier, size: 40),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(entry.student ?? '—', style: NzType.label.copyWith(color: NzBrand.mist, fontWeight: FontWeight.w600)),
                            Text(entry.badge, style: NzType.caption.copyWith(color: NzBrand.bronze)),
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
