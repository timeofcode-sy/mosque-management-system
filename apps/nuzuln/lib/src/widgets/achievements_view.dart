import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

/// «إنجازاتي» — م.10.5، و🔄 1.2.1: أبرزُ الأوسمة (والباقي في صفحة)، ثم الأقربُ في الطريق (والباقي في
/// صفحة)، ثم جدارُ شرف الحلقة لآخر أسبوعٍ أُغلق. ولكلّ وسامٍ صفحتُه. يستعملها الطالب لنفسه ووليُّ الأمر لابنه.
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

  static const _tierRank = {'gold': 0, 'silver': 1, 'bronze': 2};

  /// الأوسمةُ مرتّبةً بلا أقسام — 🔄 1.2.1: الأرفعُ رتبةً أوّلاً، ثم الأكثرُ تكراراً، ثم الأحدث.
  static List<({BadgeAward latest, int count})> ranked(BadgeCabinet cabinet) {
    final groups = [...cabinet.grouped];
    groups.sort((a, b) {
      final tier = (_tierRank[a.latest.badge.tier] ?? 3).compareTo(_tierRank[b.latest.badge.tier] ?? 3);
      if (tier != 0) {
        return tier;
      }
      final count = b.count.compareTo(a.count);
      if (count != 0) {
        return count;
      }

      return (b.latest.awardedOn ?? '').compareTo(a.latest.awardedOn ?? '');
    });

    return groups;
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final medals = ranked(cabinet);
    final highlights = medals.take(6).toList();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _Summary(total: cabinet.earned.length, kinds: medals.length),
        if (medals.isEmpty)
          const Padding(
            padding: EdgeInsets.all(NzSpace.s4),
            child: EmptyState(
              icon: NzIcons.medal,
              message: 'لم تُنل أوسمةٌ بعد.\nأوّلُ جزءٍ يُحفظ، وأوّلُ كتابٍ يُقرأ، وأدبُ الأسبوع — كلُّها أوسمة.',
            ),
          )
        else ...[
          _Heading(
            'أبرز الأوسمة',
            action: medals.length > highlights.length ? 'كلُّ الأوسمة (${medals.length})' : null,
            onAction: () => _open(context, 'كلُّ الأوسمة', [
              const SizedBox(height: NzSpace.s4),
              _MedalGrid(cabinet: cabinet, medals: medals),
            ]),
          ),
          _MedalGrid(cabinet: cabinet, medals: highlights),
        ],
        if (cabinet.next.isNotEmpty) ...[
          _Heading(
            'في الطريق',
            action: cabinet.next.length > 3 ? 'كلُّ ما في الطريق (${cabinet.next.length})' : null,
            onAction: () => _open(context, 'في الطريق', [
              const SizedBox(height: NzSpace.s3),
              for (final progress in cabinet.next) _ProgressTile(progress: progress),
            ]),
          ),
          // الأقربُ إلى النيل أوّلاً — الخادمُ يرتّبها بالنسبة.
          for (final progress in cabinet.next.take(3)) _ProgressTile(progress: progress),
        ],
        if (cabinet.honourWall.entries.isNotEmpty) ...[
          const _Heading('جدار شرف الحلقة'),
          _HonourWall(wall: cabinet.honourWall),
        ],
        SizedBox(height: NzSpace.s5, child: ColoredBox(color: c.surface)),
      ],
    );
  }

  static void _open(BuildContext context, String title, List<Widget> children) => Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => Scaffold(
            appBar: AppBar(title: Text(title)),
            body: ListView(padding: const EdgeInsets.only(bottom: NzSpace.s6), children: children),
          ),
        ),
      );
}

/// شبكةُ أوسمةٍ بثلاثة أعمدة: الوسامُ واسمُه وعددُ مرّاته، ولمستُه تفتح صفحته.
class _MedalGrid extends StatelessWidget {
  const _MedalGrid({required this.cabinet, required this.medals});

  final BadgeCabinet cabinet;
  final List<({BadgeAward latest, int count})> medals;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: NzSpace.s4),
      child: LayoutBuilder(
        builder: (context, constraints) {
          final columns = (constraints.maxWidth / 110).floor().clamp(3, 6);
          final width = (constraints.maxWidth - NzSpace.s2 * (columns - 1)) / columns;

          return Wrap(
            spacing: NzSpace.s2,
            runSpacing: NzSpace.s2,
            children: [
              for (final group in medals)
                SizedBox(
                  width: width,
                  child: _MedalTile(
                    award: group.latest,
                    count: group.count,
                    onTap: () => Navigator.of(context).push(
                      MaterialPageRoute<void>(
                        builder: (_) => BadgeDetailScreen(
                          badge: group.latest.badge,
                          awards: [
                            for (final award in cabinet.earned)
                              if (award.badge.uuid == group.latest.badge.uuid) award,
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
            ],
          );
        },
      ),
    );
  }
}

/// «ناله 12 طالباً» — بتمييز العدد.
String badgeHolders(int holders) => switch (holders) {
      0 => 'لم ينله أحدٌ بعد',
      1 => 'ناله طالبٌ واحد',
      2 => 'ناله طالبان',
      final n when n <= 10 => 'ناله $n طلاب',
      final n => 'ناله $n طالباً',
    };

/// صفحةُ الوسام — 1.2.1: ما هو، وكيف يُنال، ومتى نلتَه (كلَّ مرّة)، وأين أنت منه إن لم تنله،
/// وكم طالباً في المعهد ناله.
class BadgeDetailScreen extends StatelessWidget {
  const BadgeDetailScreen({
    super.key,
    required this.badge,
    this.awards = const [],
    this.progress,
    this.staff = false,
    this.recipients,
    this.actions = const [],
  });

  final BadgeInfo badge;
  final List<BadgeAward> awards;
  final BadgeProgress? progress;

  /// يقرؤها طاقمُ المعهد لا صاحبُ الوسام: لا «نلتَه» ولا «لم تنله»، ويُرسم الوسامُ بلونه.
  final bool staff;

  /// من ناله — للطاقم وحده.
  final Widget? recipients;
  final List<Widget> actions;

  static const _tiers = {'gold': 'ذهبي', 'silver': 'فضي', 'bronze': 'برونزي'};

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final earned = awards.isNotEmpty;
    final reach = progress;
    final holders = badge.holders;

    Widget section(String title, String icon, Widget child) => Card(
          margin: const EdgeInsets.fromLTRB(NzSpace.s4, NzSpace.s3, NzSpace.s4, 0),
          child: Padding(
            padding: const EdgeInsets.all(NzSpace.s4),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: NzSpace.s2,
              children: [
                Row(
                  spacing: NzSpace.s2,
                  children: [
                    NzIcon(icon, size: 18, color: c.bronzeInk),
                    Text(title, style: NzType.title.copyWith(color: c.ink)),
                  ],
                ),
                child,
              ],
            ),
          ),
        );

    return Scaffold(
      appBar: AppBar(title: Text(badge.name), actions: actions),
      body: ListView(
        padding: const EdgeInsets.only(bottom: NzSpace.s6),
        children: [
          Container(
            margin: const EdgeInsets.fromLTRB(NzSpace.s4, NzSpace.s4, NzSpace.s4, 0),
            clipBehavior: Clip.antiAlias,
            decoration: BoxDecoration(color: NzBrand.night, borderRadius: BorderRadius.circular(NzRadius.md)),
            child: Stack(
              children: [
                const Positioned.fill(child: NzPattern(scale: 0.8)),
                // بعرض البطاقة كلِّه، وإلا انحاز الوسامُ إلى طرفها حين يقصر النص.
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.all(NzSpace.s5),
                  child: Column(
                    spacing: NzSpace.s2,
                    children: [
                      BadgeMedal(icon: badge.icon, tier: badge.tier, size: 104, locked: staff ? !badge.isActive : !earned, count: awards.length),
                      const SizedBox(height: NzSpace.s1),
                      Text(badge.name, textAlign: TextAlign.center, style: NzType.display3.copyWith(color: NzBrand.bronze)),
                      Wrap(
                        alignment: WrapAlignment.center,
                        spacing: NzSpace.s2,
                        runSpacing: NzSpace.s1,
                        children: [
                          _Chip(_tiers[badge.tier] ?? badge.tier),
                          if (badge.kindLabel != null) _Chip(badge.kindLabel!),
                          if (badge.categoryLabel != null) _Chip(badge.categoryLabel!),
                        ],
                      ),
                      Text(
                        staff
                            ? (badge.isActive ? 'فعّال' : 'موقوف — لا يُمنح الآن')
                            : earned
                                ? (awards.length > 1 ? 'نلتَه ${awards.length} مرّات' : 'نلتَه')
                                : 'لم تنله بعد',
                        style: NzType.label.copyWith(color: NzBrand.mist),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          if (badge.description != null && badge.description!.isNotEmpty)
            section('ما هو', NzIcons.informationCircle, Text(badge.description!, style: NzType.body.copyWith(color: c.ink))),
          if (badge.how != null) section('كيف يُنال', NzIcons.lightbulb, Text(badge.how!, style: NzType.body.copyWith(color: c.ink))),
          if (reach != null)
            section(
              'أين أنت منه',
              NzIcons.trend,
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: NzSpace.s2,
                children: [
                  ClipRRect(
                    borderRadius: BorderRadius.circular(NzRadius.sm),
                    child: LinearProgressIndicator(
                      value: reach.percent / 100,
                      minHeight: 10,
                      color: c.bronzeInk,
                      backgroundColor: c.surfaceSunken,
                    ),
                  ),
                  Text(
                    '${_number(reach.current)} من ${_number(reach.threshold)} — بقي ${_number(reach.remaining)} ${badge.unit ?? ''}',
                    style: NzType.label.copyWith(color: c.inkMuted),
                  ),
                ],
              ),
            ),
          if (earned)
            section(
              'متى نلتَه',
              NzIcons.calendar,
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final (index, award) in awards.indexed) ...[
                    if (index > 0) Divider(color: c.line, height: NzSpace.s5),
                    _AwardLine(award: award),
                  ],
                ],
              ),
            ),
          if (holders != null)
            section(
              'في المعهد',
              NzIcons.students,
              Text(
                switch (holders) {
                  0 when !staff => 'لم ينله أحدٌ بعد — كن الأول.',
                  1 when earned => 'أنت وحدك من ناله في المعهد.',
                  _ => '${badgeHolders(holders)} في المعهد.',
                },
                style: NzType.body.copyWith(color: c.ink),
              ),
            ),
          if (recipients != null) section('من ناله', NzIcons.trophy, SizedBox(width: double.infinity, child: recipients)),
        ],
      ),
    );
  }

  static String _number(num value) => value == value.roundToDouble() ? '${value.round()}' : '$value';
}

/// مرّةٌ نِيل فيها الوسام: تاريخُها، ونطاقُها ورتبتُه وقيمتُه، وكلمةُ من منحه.
class _AwardLine extends StatelessWidget {
  const _AwardLine({required this.award});

  final BadgeAward award;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final on = DateTime.tryParse(award.awardedOn ?? '');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: NzSpace.s1,
      children: [
        Text(on == null ? '—' : formatLongDate(on), style: NzType.label.copyWith(color: c.ink, fontWeight: FontWeight.w600)),
        Wrap(
          spacing: NzSpace.s2,
          runSpacing: NzSpace.s1,
          children: [
            if (award.scope != null) NzTag(award.scope!),
            if (award.rank != null) NzTag('المرتبة ${award.rank}', bronze: true),
            if (award.valueLabel != null) NzTag(award.valueLabel!, bronze: true),
            if (award.automatic) const NzTag('آلي') else if (award.awardedBy != null) NzTag('منحه ${award.awardedBy}'),
          ],
        ),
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
      ],
    );
  }
}

/// وسمٌ صغير على اللوحة الليلية.
class _Chip extends StatelessWidget {
  const _Chip(this.text);

  final String text;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: NzSpace.s2, vertical: 2),
      decoration: BoxDecoration(
        border: Border.all(color: NzBrand.bronze.withValues(alpha: 0.5)),
        borderRadius: BorderRadius.circular(NzRadius.sm),
      ),
      child: Text(text, style: NzType.caption.copyWith(color: NzBrand.bronze)),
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
                        // بلا تمييزٍ للعدد، فلا تختلّ مطابقتُه («7 وساماً من 7 شارة»).
                        switch (total) {
                          0 => 'لا أوسمة بعد',
                          _ when total > kinds => 'عددُ أوسمتي، وبعضُها نلتُه أكثر من مرّة',
                          _ => 'عددُ أوسمتي',
                        },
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
  const _Heading(this.text, {this.action, this.onAction});

  final String text;
  final String? action;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(NzSpace.s4, NzSpace.s5, NzSpace.s2, NzSpace.s2),
      child: Row(
        children: [
          Expanded(child: Text(text, style: Theme.of(context).textTheme.titleMedium)),
          if (action != null) TextButton(onPressed: onAction, child: Text(action!)),
        ],
      ),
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
    return Card(
      margin: EdgeInsets.zero,
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: NzSpace.s2, vertical: NzSpace.s3),
          child: Column(
            spacing: NzSpace.s2,
            children: [
              BadgeMedal(icon: award.badge.icon, tier: award.badge.tier, count: count, size: 60, semanticLabel: award.badge.name),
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
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => Navigator.of(context).push(
          MaterialPageRoute<void>(builder: (_) => BadgeDetailScreen(badge: progress.badge, progress: progress)),
        ),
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
      ),
    );
  }
}

class _HonourWall extends StatelessWidget {
  const _HonourWall({required this.wall});

  final HonourWall wall;

  @override
  Widget build(BuildContext context) {
    return HonourWallPanel(
      margin: const EdgeInsets.symmetric(horizontal: NzSpace.s4),
      from: DateTime.tryParse(wall.from ?? ''),
      to: DateTime.tryParse(wall.to ?? ''),
      lines: [
        for (final entry in wall.entries)
          (student: entry.student ?? '—', badge: entry.badge, icon: entry.icon, tier: entry.tier, scope: null),
      ],
    );
  }
}
