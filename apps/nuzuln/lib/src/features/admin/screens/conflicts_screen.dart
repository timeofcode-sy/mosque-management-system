import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../config.dart';
import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/sync_bar.dart';

/// التعارضات — **رؤيةً وحكماً**، ✅ م.6.6 فوق نقطتَي م.6.1.
///
/// وهي البابُ الأخير من الخمسةَ عشر، وآخرُ ما كان يضطرّ المشرفَ إلى فتح المتصفّح.
///
/// ### 🔑 وما تفعله ليس «حلَّ التعارض» بل مراجعتَه
///
/// الحسمُ الآليّ يبقى قاعدةً في الخادم (`ResolveAttendanceConflicts` — «الأحدثُ
/// يفوز» بشروطه الأربعة)، لأنه يقع أثناء دفعةٍ لا أمام بشر. وما هنا **محكمةُ
/// استئناف**: تعرض القيمتين المتنازعتين وتسأل أيَّهما تبقى
/// ([APPS-FEATURES.md §4.3](../../../../../docs/APPS-FEATURES.md)).
///
/// ### 🔑 والقراءةُ من الشبكة — وهي الوحيدةُ في التطبيق مع سطح الإدارة
///
/// `sync_conflicts` جدولٌ **لا يُزامَن** ([SYNC-PROTOCOL.md §7](../../../../../docs/SYNC-PROTOCOL.md)):
/// هو أثرُ الدفعة لا بيانُ المعهد. فلها حالةُ فشلٍ صريحة تميّز «لا شبكة» من
/// «الخادم رفض» — نفسُ ما فعلته `users_screen` في م.6.5، وللسبب نفسِه.
class ConflictsScreen extends StatefulWidget {
  const ConflictsScreen({super.key});

  @override
  State<ConflictsScreen> createState() => _ConflictsScreenState();
}

class _ConflictsScreenState extends State<ConflictsScreen> {
  /// الافتراضيُّ **المعلَّقةُ وحدها** — شاشةُ عملٍ لا سجلّ، كما في «أعذار الغياب».
  String _status = 'pending';

  Future<List<SyncConflict>>? _conflicts;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();

    // لا في `initState`: `AppScope.of` تسجّل اعتماداً على `InheritedWidget`،
    // وهو ما لا يجوز قبل أن تُربط الشجرة.
    _conflicts ??= _load();
  }

  Future<List<SyncConflict>> _load() =>
      AppScope.of(context).conflicts.load(status: _status)..ignore();

  void _reload() {
    setState(() {
      _conflicts = _load();
    });
  }

  /// سحبُ القائمة إلى الأسفل يعيد قراءتها — على الهاتف بدل زرّ التحديث.
  Future<void> _pull() {
    _reload();

    return _conflicts!.then((_) {}, onError: (_) {});
  }

  @override
  Widget build(BuildContext context) {
    final compact = context.isCompact;
    final filter = SegmentedButton<String>(
      segments: const [
        ButtonSegment(value: 'pending', label: Text('المعلَّقة')),
        ButtonSegment(value: 'reviewed', label: Text('المراجَعة')),
        ButtonSegment(value: 'all', label: Text('الكل')),
      ],
      selected: {_status},
      expandedInsets: compact ? EdgeInsets.zero : null,
      onSelectionChanged: (value) {
        _status = value.first;
        _reload();
      },
    );
    final refresh = IconButton(
      onPressed: _reload,
      icon: const NzIcon(NzIcons.review),
      tooltip: 'تحديث',
    );

    return Scaffold(
      appBar: AppBar(
        title: const Text('التعارضات'),
        // على الهاتف المرشّحُ فوق القائمة بعرض الشاشة، وينطوي حين يُنزَل فيها.
        actions: compact
            ? [const PhoneSyncAction(), if (!AdminConfig.isPhone) refresh]
            : [
                Padding(
                  padding: const EdgeInsetsDirectional.only(end: 16),
                  child: Row(spacing: 12, children: [filter, refresh]),
                ),
              ],
      ),
      body: _foldable(
        compact,
        filter,
        RefreshIndicator(
          onRefresh: _pull,
          child: FutureBuilder<List<SyncConflict>>(
            future: _conflicts,
            builder: (context, snapshot) {
              if (snapshot.connectionState == ConnectionState.waiting) {
                return const Center(child: CircularProgressIndicator());
              }

              if (snapshot.hasError) {
                final error = snapshot.error!;

                return ErrorState(
                  message: isOffline(error)
                      ? 'التعارضاتُ تُقرأ من الخادم — لا من مخزن الجهاز — لأنها '
                            'أثرُ الدفعة لا بيانُ المعهد. أعِد المحاولة حين تعود الشبكة.'
                      : messageFor(error),
                  onRetry: _reload,
                );
              }

              final conflicts = snapshot.data ?? const <SyncConflict>[];

              if (conflicts.isEmpty) {
                return EmptyState(
                  message: _status == 'pending'
                      ? 'لا تعارضَ ينتظر المراجعة — وهذا هو الحال المعتاد.'
                      : 'لا تعارضَ في هذا المعهد.',
                  icon: NzIcons.attendance,
                  onRetry: _reload,
                );
              }

              return PagedView<SyncConflict>(
                items: conflicts,
                builder: (context, page) => ListView.separated(
                  padding: const EdgeInsets.all(16),
                  itemCount: page.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 8),
                  itemBuilder: (context, index) => _ConflictCard(
                    conflict: page[index],
                    canReview: AppScope.of(context).session
                        .can('conflicts.review'),
                    onResolved: _reload,
                  ),
                ),
              );
            },
          ),
        ),
      ),
    );
  }

  static Widget _foldable(bool compact, Widget filter, Widget child) => compact
      ? CollapsingHeader(
          header: Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
            child: filter,
          ),
          child: child,
        )
      : child;
}

class _ConflictCard extends StatelessWidget {
  const _ConflictCard({
    required this.conflict,
    required this.canReview,
    required this.onResolved,
  });

  final SyncConflict conflict;
  final bool canReview;
  final VoidCallback onResolved;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final differences = conflict.shownDifferences;
    // 🔄 1.6.5 — عمليةٌ رفضها الخادم: سببُها لا حمولتان، وحكمُها إعادةُ تطبيقها أو التخلّي عنها.
    final rejected = conflict.isRejectedOperation;
    final applyLabel = rejected
        ? 'أعِد تطبيقها'
        : ConflictDecision.clientWins.label;
    final dropLabel = rejected
        ? 'تخلَّ عنها'
        : ConflictDecision.serverWins.label;
    final hint = rejected
        ? 'رفضها الخادم فخرجت من طابور الجهاز. أصلِح سببَها ثم أعِد تطبيقَها، '
              'أو تخلَّ عنها فيبقى ما في الخادم.'
        : 'اعتمادُ قيمة الجهاز يكتبها فعلاً فتصل الأجهزةَ في سحبها '
              'التالي؛ وإبقاءُ قيمة الخادم ختمٌ بلا كتابة.';

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 12,
          children: [
            Row(
              spacing: 8,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        rejected
                            ? 'عمليةٌ مرفوضة · ${conflict.title ?? conflict.operationType ?? conflict.tableName}'
                            : conflict.title ?? conflict.tableName,
                        style: theme.textTheme.titleMedium,
                      ),
                      Text(
                        conflict.subject ?? conflict.rowUuid,
                        style: theme.textTheme.bodySmall,
                      ),
                    ],
                  ),
                ),
                if (conflict.isPending)
                  const Chip(
                    label: Text('ينتظر المراجعة'),
                    visualDensity: VisualDensity.compact,
                  )
                else
                  Chip(
                    label: Text('راجعها ${conflict.reviewedBy ?? '—'}'),
                    visualDensity: VisualDensity.compact,
                  ),
              ],
            ),
            if (conflict.createdAt != null)
              Text(
                'وقع في ${_moment(conflict.createdAt!)}'
                '${conflict.deviceLabel == null ? '' : ' · من ${conflict.deviceLabel}'}',
                style: theme.textTheme.bodySmall,
              ),
            // 🔑 المفاتيحُ المختلفةُ وحدها. حمولةُ صفِّ تفقّدٍ عشرون مفتاحاً
            // يتطابق تسعةَ عشرَ منها، وعرضُها كلَّها يدفن الخلافَ الذي وقع
            // الحكمُ عليه — ومن يقرّر على نصف الصورة يقرّر خطأً.
            if (rejected)
              Text(
                conflict.rejectionReason ?? 'رفضها الخادم.',
                style: theme.textTheme.bodyMedium?.copyWith(
                  color: theme.colorScheme.error,
                ),
              )
            else if (differences.isEmpty)
              Text(
                'لا فرقَ بين الحمولتين في هذا الصفّ.',
                style: theme.textTheme.bodySmall,
              )
            else
              _DiffTable(differences: differences),
            if (canReview && conflict.isPending && context.isCompact)
              // الهاتف: الحكمان زرّان بعرض الشاشة، والشرحُ فوقهما.
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 8,
                children: [
                  Text(hint, style: theme.textTheme.bodySmall),
                  FilledButton.icon(
                    onPressed: () =>
                        _resolve(context, ConflictDecision.clientWins),
                    icon: const NzIcon(NzIcons.phone, size: 18),
                    label: Text(applyLabel),
                  ),
                  OutlinedButton.icon(
                    onPressed: () =>
                        _resolve(context, ConflictDecision.serverWins),
                    icon: const NzIcon(NzIcons.server, size: 18),
                    label: Text(dropLabel),
                  ),
                ],
              )
            else if (canReview && conflict.isPending)
              Row(
                spacing: 8,
                children: [
                  FilledButton.icon(
                    onPressed: () =>
                        _resolve(context, ConflictDecision.clientWins),
                    icon: const NzIcon(NzIcons.phone, size: 18),
                    label: Text(applyLabel),
                  ),
                  OutlinedButton.icon(
                    onPressed: () =>
                        _resolve(context, ConflictDecision.serverWins),
                    icon: const NzIcon(NzIcons.server, size: 18),
                    label: Text(dropLabel),
                  ),
                  Expanded(child: Text(hint, style: theme.textTheme.bodySmall)),
                ],
              ),
          ],
        ),
      ),
    );
  }

  Future<void> _resolve(BuildContext context, ConflictDecision decision) async {
    final messenger = ScaffoldMessenger.of(context);
    final deps = AppScope.of(context);
    final errorColor = Theme.of(context).colorScheme.error;

    try {
      await deps.conflicts.resolve(uuid: conflict.uuid, decision: decision);
    } on Object catch (error) {
      messenger.showSnackBar(
        SnackBar(
          content: Text(
            isOffline(error)
                // الحكمُ متّصلٌ بطبعه فلا طابورَ له: من يقلب حكماً ينتظر نتيجته،
                // ولا معنى لأن يُصفّ قرارٌ على تعارضٍ قد يكون حُسم من جهازٍ آخر.
                ? 'الحكمُ في التعارض يحتاج اتصالاً — أعِد المحاولة حين تعود الشبكة.'
                : messageFor(error),
          ),
          backgroundColor: errorColor,
        ),
      );

      return;
    }

    messenger.showSnackBar(
      SnackBar(content: Text('حُسم التعارض: ${decision.label}.')),
    );

    // قلبُ الحكم كتابةٌ في الخادم، وأثرُها يعود في `sync/pull` لا في ردّ الطلب.
    await deps.sync.syncNow();

    onResolved();
  }

  static String _moment(DateTime value) =>
      '${value.year}/${value.month.toString().padLeft(2, '0')}/'
      '${value.day.toString().padLeft(2, '0')} '
      '${value.hour.toString().padLeft(2, '0')}:'
      '${value.minute.toString().padLeft(2, '0')}';
}

class _DiffTable extends StatelessWidget {
  const _DiffTable({required this.differences});

  final List<ConflictDifference> differences;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;

    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: DataTable(
        columnSpacing: 32,
        headingRowHeight: 36,
        dataRowMinHeight: 32,
        dataRowMaxHeight: 48,
        columns: const [
          DataColumn(label: Text('الحقل')),
          DataColumn(label: Text('قيمةُ الخادم')),
          DataColumn(label: Text('قيمةُ الجهاز')),
        ],
        rows: [
          for (final difference in differences)
            DataRow(
              cells: [
                DataCell(Text(difference.label, style: theme.textTheme.bodySmall)),
                DataCell(Text(difference.server)),
                DataCell(
                  Text(
                    difference.client,
                    style: TextStyle(color: scheme.primary),
                  ),
                ),
              ],
            ),
        ],
      ),
    );
  }
}
