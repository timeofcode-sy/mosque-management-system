import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../../widgets/achievements_view.dart';
import '../../../widgets/badge_award_log.dart';
import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/sync_bar.dart';
import 'badge_form.dart';
import 'library/library_common.dart';

/// «الأوسمة» — كتالوجُ أوسمة المعهد في التطبيق كما في اللوحة: كلُّ وسامٍ بكيفيّة نيله وكم طالباً ناله، ولمستُه تفتح
/// تفاصيلَه ومن ناله، ومديرُ المعهد يعدّل ويوقف ويضيف وساماً من عنده.
///
/// متّصلٌ كالمكتبة: الأوسمةُ تُحسب وتُحفظ في الخادم.
class BadgesScreen extends StatefulWidget {
  const BadgesScreen({super.key});

  @override
  State<BadgesScreen> createState() => _BadgesScreenState();
}

class _BadgesScreenState extends State<BadgesScreen> {
  String _query = '';
  String? _category;

  /// يتبدّل بعد كلّ حفظٍ فتُقرأ القائمةُ من جديد.
  int _generation = 0;

  void _reload() => setState(() => _generation++);

  Future<void> _create() async {
    final saved = await showBadgeForm(context);

    if (saved != null && mounted) {
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text('أُضيف وسام «${saved.name}».')));
      _reload();
    }
  }

  Future<void> _open(BadgeInfo badge) async {
    await Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => BadgeStaffScreen(badge: badge)),
    );

    if (mounted) {
      _reload();
    }
  }

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);
    final canManage = deps.session.can('badges.manage');
    final compact = context.isCompact;

    return Scaffold(
      appBar: AppBar(
        title: const Text('الأوسمة'),
        actions: [
          AdaptiveAction(
            icon: NzIcons.list,
            label: 'سجل الأوسمة',
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute<void>(
                builder: (_) => BadgeAwardLogScreen(library: AppScope.of(context).library),
              ),
            ),
          ),
          const PhoneSyncAction(),
          if (canManage && !compact)
            AdaptiveAction(
              icon: NzIcons.plus,
              label: 'وسام جديد',
              filled: true,
              onPressed: _create,
            ),
        ],
      ),
      floatingActionButton: canManage && compact
          ? FloatingActionButton.extended(
              key: const ValueKey('new-badge'),
              onPressed: _create,
              icon: const NzIcon(NzIcons.plus),
              label: const Text('وسام جديد'),
            )
          : null,
      body: LibraryOnline<List<BadgeInfo>>(
        key: ValueKey('badges-$_generation'),
        load: deps.library.badges,
        builder: (context, badges, reload) {
          final categories = {
            for (final badge in badges)
              badge.category: badge.categoryLabel ?? badge.category,
          };
          final shown = [
            for (final badge in badges)
              if ((_category == null || badge.category == _category) &&
                  (_query.isEmpty ||
                      ArabicSearch.match(_query, [
                        badge.name,
                        badge.description,
                        badge.how,
                      ]).complete))
                badge,
          ];
          final groups = <String, List<BadgeInfo>>{};

          for (final badge in shown) {
            groups.putIfAbsent(badge.category, () => []).add(badge);
          }

          return CollapsingHeader(
            header: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Padding(
                  padding: EdgeInsets.fromLTRB(
                    context.gutter(),
                    12,
                    context.gutter(),
                    0,
                  ),
                  child: TextFormField(
                    key: const ValueKey('badge-search'),
                    initialValue: _query,
                    onChanged: (value) => setState(() => _query = value.trim()),
                    decoration: const InputDecoration(
                      isDense: true,
                      hintText: 'ابحث باسم الوسام',
                      prefixIcon: NzIcon(NzIcons.search, size: 20),
                      border: OutlineInputBorder(),
                    ),
                  ),
                ),
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  padding: EdgeInsets.symmetric(
                    horizontal: context.gutter(),
                    vertical: NzSpace.s2,
                  ),
                  child: Row(
                    spacing: NzSpace.s2,
                    children: [
                      ChoiceChip(
                        label: const Text('الكل'),
                        selected: _category == null,
                        onSelected: (_) => setState(() => _category = null),
                      ),
                      for (final MapEntry(key: value, value: label)
                          in categories.entries)
                        ChoiceChip(
                          label: Text(label),
                          selected: _category == value,
                          onSelected: (_) => setState(() => _category = value),
                        ),
                    ],
                  ),
                ),
              ],
            ),
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: EdgeInsets.fromLTRB(
                context.gutter(),
                NzSpace.s2,
                context.gutter(),
                96,
              ),
              children: [
                if (shown.isEmpty)
                  EmptyState(
                    message: badges.isEmpty
                        ? 'لا أوسمةَ في هذا المعهد بعد.'
                        : 'لا وسامَ مطابقاً.',
                    icon: NzIcons.medal,
                  ),
                for (final MapEntry(key: category, value: rows)
                    in groups.entries) ...[
                  Padding(
                    padding: const EdgeInsets.only(
                      top: NzSpace.s3,
                      bottom: NzSpace.s2,
                    ),
                    child: Text(
                      categories[category]!,
                      style: NzType.title.copyWith(color: context.nz.ink),
                    ),
                  ),
                  LayoutBuilder(
                    builder: (context, constraints) {
                      final columns = (constraints.maxWidth / 340)
                          .floor()
                          .clamp(1, 4);
                      final width =
                          (constraints.maxWidth - NzSpace.s3 * (columns - 1)) /
                          columns;

                      return Wrap(
                        spacing: NzSpace.s3,
                        runSpacing: NzSpace.s2,
                        children: [
                          for (final badge in rows)
                            SizedBox(
                              width: width,
                              child: _BadgeCard(
                                badge: badge,
                                onTap: () => _open(badge),
                              ),
                            ),
                        ],
                      );
                    },
                  ),
                ],
              ],
            ),
          );
        },
      ),
    );
  }
}

class _BadgeCard extends StatelessWidget {
  const _BadgeCard({required this.badge, required this.onTap});

  final BadgeInfo badge;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Card(
      key: ValueKey('badge-${badge.uuid}'),
      margin: EdgeInsets.zero,
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(NzSpace.s3),
          child: Row(
            spacing: NzSpace.s3,
            children: [
              BadgeMedal(
                icon: badge.icon,
                tier: badge.tier,
                locked: !badge.isActive,
              ),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: 4,
                  children: [
                    Text(
                      badge.name,
                      style: NzType.body.copyWith(
                        color: c.ink,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    if (badge.how != null)
                      Text(
                        badge.how!,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: NzType.caption.copyWith(color: c.inkMuted),
                      ),
                    Wrap(
                      spacing: NzSpace.s1,
                      runSpacing: NzSpace.s1,
                      children: [
                        if (!badge.isActive) const NzTag('موقوف'),
                        if (badge.kindLabel != null) NzTag(badge.kindLabel!),
                        if (badge.holders != null)
                          NzTag(badgeHolders(badge.holders!), bronze: true),
                      ],
                    ),
                  ],
                ),
              ),
              NzIcon(NzIcons.chevronLeft, size: 18, color: c.inkMuted),
            ],
          ),
        ),
      ),
    );
  }
}

/// تفاصيلُ الوسام لطاقم المعهد: [BadgeDetailScreen] نفسُها، ومعها من ناله، والتعديلُ لمن يملكه.
class BadgeStaffScreen extends StatefulWidget {
  const BadgeStaffScreen({super.key, required this.badge});

  final BadgeInfo badge;

  @override
  State<BadgeStaffScreen> createState() => _BadgeStaffScreenState();
}

class _BadgeStaffScreenState extends State<BadgeStaffScreen> {
  late BadgeInfo _badge = widget.badge;
  Future<List<BadgeAward>>? _awards;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _awards ??= AppScope.of(context).library.awardsOf(widget.badge.uuid)..ignore();
  }

  Future<void> _edit() async {
    var deleted = false;
    final saved = await showBadgeForm(
      context,
      badge: _badge,
      onDeleted: () => deleted = true,
    );

    if (!mounted) {
      return;
    }

    if (deleted) {
      Navigator.of(context).pop();
    } else if (saved != null) {
      // عددُ من ناله لا يعود مع الحفظ، فيبقى ما قُرئ.
      setState(
        () => _badge = saved.copyWith(holders: saved.holders ?? _badge.holders),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return BadgeDetailScreen(
      badge: _badge,
      staff: true,
      actions: [
        if (AppScope.of(context).session.can('badges.manage'))
          IconButton(
            key: const ValueKey('edit-badge'),
            tooltip: 'تعديل الوسام',
            onPressed: _edit,
            icon: const NzIcon(NzIcons.edit, semanticLabel: 'تعديل الوسام'),
          ),
      ],
      recipients: FutureBuilder<List<BadgeAward>>(
        future: _awards,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            return Text(
              messageFor(snapshot.error!),
              style: NzType.caption.copyWith(color: c.inkMuted),
            );
          }

          final awards = snapshot.data;

          if (awards == null) {
            return const LinearProgressIndicator();
          }

          if (awards.isEmpty) {
            return Text(
              'لم ينله أحدٌ بعد.',
              style: NzType.body.copyWith(color: c.ink),
            );
          }

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final award in awards)
                ListTile(
                  dense: true,
                  contentPadding: EdgeInsets.zero,
                  title: Text(award.student ?? '—'),
                  subtitle: Text(
                    [?award.scope, ?award.valueLabel, ?award.note].join(' · '),
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                  trailing: Text(
                    award.awardedOn ?? '',
                    style: NzType.caption.copyWith(color: c.inkMuted),
                  ),
                ),
            ],
          );
        },
      ),
    );
  }
}
