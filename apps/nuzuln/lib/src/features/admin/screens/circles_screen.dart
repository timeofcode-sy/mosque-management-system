import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/sync_bar.dart';
import 'circle_detail_screen.dart';
import 'circle_form.dart';

/// الحلقات — 🔄 1.1.0: **إدارةُ الحلقات** كما في اللوحة، لا مدخلٌ ثانٍ للتفقّد.
///
/// كان البابُ يفتح الحلقةَ في التفقّد بواجهةٍ تخالف باب «التفقّد» قليلاً، وكانت إضافةُ الحلقات وتعديلُها مخبّأةً في
/// باب «الدورات». فصار هنا: حلقاتُ الدورة الجارية **مقسّمةً حسب الدوام**، ثم المُعرَّفةُ التي لا تعمل فيها؛ وزرُّ
/// «حلقة جديدة»، ونموذجٌ واحد للحلقة (circle_form)، وصفحةٌ لكل حلقة بطلابها وأساتذتها ونقلِ طلابها. والتفقّدُ في
/// بابه وحده.
///
/// والقراءةُ من drift لا من الشبكة: الكشفُ يُفتح والشبكةُ مقطوعة، والكتابةُ (الحفظ والحذف) تحتاج اتصالاً.
class CirclesScreen extends StatefulWidget {
  const CirclesScreen({super.key});

  @override
  State<CirclesScreen> createState() => _CirclesScreenState();
}

class _CirclesScreenState extends State<CirclesScreen> {
  final _search = TextEditingController();
  String _query = '';

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);
    final canManage = deps.session.can('circles.manage');

    return Scaffold(
      appBar: AppBar(
        title: const Text('الحلقات'),
        actions: [
          const PhoneSyncAction(),
          if (canManage)
            AdaptiveAction(
              icon: NzIcons.plus,
              label: 'حلقة جديدة',
              filled: true,
              onPressed: () => showCircleForm(context),
            ),
        ],
      ),
      body: StreamBuilder<List<CircleDefinitionView>>(
        stream: deps.catalog.watchCircleDefinitions(),
        builder: (context, definitions) => StreamBuilder<List<CircleView>>(
          stream: deps.circles.watchCircles(),
          builder: (context, running) {
            if (!definitions.hasData || !running.hasData) {
              return const Center(child: CircularProgressIndicator());
            }

            final byUuid = {
              for (final definition in definitions.data!)
                definition.uuid: definition,
            };
            final runningUuids = {
              for (final circle in running.data!) circle.circleUuid,
            };
            final circles = running.data!.where(_matches).toList();
            final idle = definitions.data!
                .where((definition) => !runningUuids.contains(definition.uuid))
                .where(
                  (definition) =>
                      _query.isEmpty ||
                      ArabicSearch.match(_query, [
                        definition.name,
                        definition.level,
                      ]).complete,
                )
                .toList();

            if (definitions.data!.isEmpty) {
              return EmptyState(
                message: canManage
                    ? 'لا حلقات في هذا المعهد بعد.\nأضف أوّلها بزرّ «حلقة جديدة».'
                    : 'لا حلقات في هذا المعهد بعد.',
                icon: NzIcons.halaqa,
                onRetry: deps.sync.syncNow,
              );
            }

            // دوامٌ دوام بترتيبه (الاستعلامُ مرتّبٌ بالدوام ثم الاسم)، وكلُّ دوامٍ بعنوانه — كما في الرئيسية.
            final shifts = <String, List<CircleView>>{};
            for (final circle in circles) {
              shifts.putIfAbsent(circle.shiftName, () => []).add(circle);
            }

            return Column(
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                  child: TextField(
                    controller: _search,
                    onChanged: (value) => setState(() => _query = value.trim()),
                    decoration: InputDecoration(
                      isDense: true,
                      prefixIcon: const NzIcon(NzIcons.search, size: 20),
                      hintText: 'ابحث باسم الحلقة أو الأستاذ أو القاعة',
                      border: const OutlineInputBorder(),
                      suffixText:
                          '${running.data!.length} تعمل · ${definitions.data!.length - running.data!.length} لا تعمل',
                    ),
                  ),
                ),
                const Divider(height: 1),
                Expanded(
                  child: ListView(
                    padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
                    children: [
                      for (final entry in shifts.entries) ...[
                        _SectionHeader(
                          title: entry.key,
                          subtitle:
                              '${entry.value.first.shiftStartsAtLabel} · ${entry.value.length} حلقة',
                        ),
                        for (final circle in entry.value)
                          _RunningCircleCard(
                            circle: circle,
                            definition: byUuid[circle.circleUuid],
                          ),
                      ],
                      if (idle.isNotEmpty) ...[
                        const _SectionHeader(
                          title: 'لا تعمل في الدورة الجارية',
                          subtitle:
                              'مُعرَّفةٌ في المعهد — اختر لها دواماً لتعمل',
                        ),
                        for (final definition in idle)
                          _IdleCircleCard(
                            definition: definition,
                            canManage: canManage,
                          ),
                      ],
                      if (shifts.isEmpty && idle.isEmpty)
                        const Padding(
                          padding: EdgeInsets.only(top: 48),
                          child: EmptyState(
                            message: 'لا حلقة تطابق البحث.',
                            icon: NzIcons.search,
                          ),
                        ),
                    ],
                  ),
                ),
              ],
            );
          },
        ),
      ),
    );
  }

  /// البحثُ يشمل الأستاذَ والقاعةَ والمستوى لا اسمَ الحلقة وحده.
  bool _matches(CircleView circle) {
    if (_query.isEmpty) {
      return true;
    }

    return ArabicSearch.match(_query, [
      circle.circleName,
      circle.shiftName,
      circle.room,
      circle.level,
      circle.teachersLabel,
    ]).complete;
  }
}

class _SectionHeader extends StatelessWidget {
  const _SectionHeader({required this.title, required this.subtitle});

  final String title;
  final String subtitle;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(4, 16, 4, 8),
      child: Row(
        spacing: 8,
        crossAxisAlignment: CrossAxisAlignment.baseline,
        textBaseline: TextBaseline.alphabetic,
        children: [
          Text(title, style: NzType.title.copyWith(color: context.nz.ink)),
          Flexible(
            child: Text(
              subtitle,
              style: NzType.caption.copyWith(color: context.nz.inkMuted),
              overflow: TextOverflow.ellipsis,
            ),
          ),
        ],
      ),
    );
  }
}

class _RunningCircleCard extends StatelessWidget {
  const _RunningCircleCard({required this.circle, required this.definition});

  final CircleView circle;
  final CircleDefinitionView? definition;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Card(
      clipBehavior: Clip.antiAlias,
      child: ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
        title: Row(
          spacing: 8,
          children: [
            Flexible(
              child: Text(
                circle.circleName,
                style: theme.textTheme.titleMedium,
              ),
            ),
            if (circle.level != null)
              StatusBadge(circle.level!, tone: StatusTone.bronze),
          ],
        ),
        subtitle: Padding(
          padding: const EdgeInsets.only(top: 4),
          child: Wrap(
            spacing: 12,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              CapacityLabel(
                count: circle.studentsCount,
                capacity: circle.capacity,
              ),
              if (circle.room != null)
                Text(
                  circle.room!.contains('قاعة')
                      ? circle.room!
                      : 'قاعة ${circle.room}',
                ),
              // حلقةٌ بلا أستاذ عملٌ ينتظر المشرف، فتُقال صراحةً.
              Text(
                circle.teachers.isEmpty
                    ? 'بلا أستاذ مسنَد'
                    : circle.teachersLabel,
              ),
            ],
          ),
        ),
        trailing: const NzIcon(NzIcons.chevronLeft),
        onTap: () => Navigator.of(context).push(
          MaterialPageRoute<void>(
            builder: (_) => CircleDetailScreen(
              courseCircleUuid: circle.uuid,
              definition: definition,
            ),
          ),
        ),
      ),
    );
  }
}

class _IdleCircleCard extends StatelessWidget {
  const _IdleCircleCard({required this.definition, required this.canManage});

  final CircleDefinitionView definition;
  final bool canManage;

  @override
  Widget build(BuildContext context) {
    return Card(
      clipBehavior: Clip.antiAlias,
      child: ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
        title: Text(definition.name),
        subtitle: Text(
          [
            if (definition.level != null) definition.level!,
            if (!definition.isActive) 'غير فعّالة',
          ].join(' · ').ifEmpty('بلا مستوى'),
        ),
        trailing: canManage ? const NzIcon(NzIcons.edit, size: 18) : null,
        onTap: canManage
            ? () => showCircleForm(context, circle: definition)
            : null,
      ),
    );
  }
}

extension on String {
  String ifEmpty(String fallback) => isEmpty ? fallback : this;
}
