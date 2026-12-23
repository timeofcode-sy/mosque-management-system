import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/sync_bar.dart';

/// مراجعةُ أعذار الغياب — ✅ م.6.5، نوعُ `excuse.review`.
///
/// وهي **الفجوةُ المسمّاة** في [APPS-FEATURES.md §4.2](../../../../../docs/APPS-FEATURES.md)
/// البند 4: كان في أنواع الطابور `excuse.submit` (تقديمٌ من وليّ الأمر) بلا
/// مراجعة، فكان على المشرف أن يفتح المتصفّح ليقبل إذناً — وهو يبتّ فيها وهو في
/// المسجد لا على مكتبه.
///
/// **وقبولُ الإذن يصحّح الماضي بنفسه:** `ReviewAbsenceExcuse` يحوّل غيابَ الجلسات
/// غيرِ المقفلة في مدّته إلى «غائب بعذر» داخل معاملته، فلا يفتح المشرفُ جلساتٍ
/// ويصحّحها واحدةً واحدة. **والمقفلةُ لا تُمسّ** — القفلُ نهائيّ.
class ExcusesScreen extends StatefulWidget {
  const ExcusesScreen({super.key});

  @override
  State<ExcusesScreen> createState() => _ExcusesScreenState();
}

class _ExcusesScreenState extends State<ExcusesScreen> {
  /// الافتراضيُّ **المعلَّقةُ وحدها**: هذه شاشةُ عملٍ لا سجلٌّ، وما بُتَّ فيه
  /// انتهى أمرُه.
  String _filter = 'pending';

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);
    final filter = SegmentedButton<String>(
      segments: const [
        ButtonSegment(value: 'pending', label: Text('المعلَّقة')),
        ButtonSegment(value: 'all', label: Text('الكل')),
      ],
      selected: {_filter},
      expandedInsets: context.isCompact ? EdgeInsets.zero : null,
      onSelectionChanged: (value) => setState(() => _filter = value.first),
    );

    return Scaffold(
      appBar: AppBar(
        title: const Text('أعذار الغياب'),
        // على الهاتف المرشّحُ فوق القائمة بعرض الشاشة، وينطوي حين يُنزَل فيها.
        actions: context.isCompact
            ? const [PhoneSyncAction()]
            : [
                Padding(
                  padding: const EdgeInsetsDirectional.only(end: 16),
                  child: filter,
                ),
              ],
      ),
      body: _foldable(
        context,
        filter,
        StreamBuilder<List<ExcuseView>>(
          stream: deps.students.watchExcuses(),
          builder: (context, snapshot) {
            if (!snapshot.hasData) {
              return const Center(child: CircularProgressIndicator());
            }

            final excuses = snapshot.data!
                .where((excuse) => _filter == 'all' || excuse.isPending)
                .toList();

            if (excuses.isEmpty) {
              return EmptyState(
                message: _filter == 'pending'
                    ? 'لا عذرَ ينتظر المراجعة.'
                    : 'لم يصل أيُّ عذرِ غيابٍ بعد.',
                icon: NzIcons.envelopeOpen,
                onRetry: deps.sync.syncNow,
              );
            }

            return PagedView<ExcuseView>(
              items: excuses,
              builder: (context, page) => ListView.separated(
                padding: const EdgeInsets.all(16),
                itemCount: page.length,
                separatorBuilder: (_, _) => const SizedBox(height: 8),
                itemBuilder: (context, index) => _ExcuseCard(
                  excuse: page[index],
                  canReview: deps.session.can('excuses.review'),
                ),
              ),
            );
          },
        ),
      ),
    );
  }

  static Widget _foldable(BuildContext context, Widget filter, Widget child) =>
      context.isCompact
      ? CollapsingHeader(
          header: Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
            child: filter,
          ),
          child: child,
        )
      : child;
}

class _ExcuseCard extends StatelessWidget {
  const _ExcuseCard({required this.excuse, required this.canReview});

  final ExcuseView excuse;
  final bool canReview;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 8,
          children: [
            Wrap(
              spacing: 8,
              runSpacing: 4,
              crossAxisAlignment: WrapCrossAlignment.center,
              alignment: WrapAlignment.spaceBetween,
              children: [
                Wrap(
                  spacing: 8,
                  runSpacing: 4,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    Text(
                      excuse.studentName,
                      style: theme.textTheme.titleMedium,
                    ),
                    _StatusChip(excuse: excuse),
                  ],
                ),
                Text(
                  '${_date(excuse.fromDate)} ← ${_date(excuse.toDate)}',
                  style: theme.textTheme.labelMedium,
                ),
              ],
            ),
            Text(excuse.reason),
            if (excuse.reviewNote != null)
              Text(
                'ملاحظة المراجعة: ${excuse.reviewNote}',
                style: theme.textTheme.bodySmall,
              ),
            // البتُّ يظهر لمن يملكه وحده، والمبتوتُ فيه لا يُعاد البتُّ فيه —
            // ولا زرَّ معطَّلاً في الحالتين.
            if (canReview && excuse.isPending)
              Wrap(
                spacing: 8,
                runSpacing: 8,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  FilledButton.icon(
                    onPressed: () => _review(context, approve: true),
                    icon: const NzIcon(NzIcons.check, size: 18),
                    label: const Text('قبول'),
                  ),
                  OutlinedButton.icon(
                    onPressed: () => _review(context, approve: false),
                    icon: const NzIcon(NzIcons.close, size: 18),
                    label: const Text('رفض'),
                  ),
                  Text(
                    'القبولُ يحوّل غيابَ الجلسات غير المقفلة في هذه المدّة إلى «غائب بعذر».',
                    style: theme.textTheme.bodySmall,
                  ),
                ],
              ),
          ],
        ),
      ),
    );
  }

  /// [context] سياقُ البطاقة، وقد تزول والحوارُ مفتوح: سحبٌ أسقطها أو خرجت من مدى ما تبنيه القائمة.
  /// فما يلزم بعد الحوار يُؤخذ قبله، ولا يضيع قرارُ المشرف.
  Future<void> _review(BuildContext context, {required bool approve}) async {
    final students = AppScope.of(context).students;
    final messenger = ScaffoldMessenger.of(context);

    final note = await _askNote(context, approve: approve);

    if (note == null) {
      return;
    }

    await students.reviewExcuse(
      excuseUuid: excuse.uuid,
      approve: approve,
      note: note,
    );

    messenger.showSnackBar(
      SnackBar(
        content: Text(
          approve
              ? 'قُبل العذر وصُفَّ للمزامنة.'
              : 'رُفض العذر وصُفَّ للمزامنة.',
        ),
      ),
    );
  }

  /// `null` تعني إلغاءً، والنصُّ الفارغ يعني «بلا ملاحظة» — والفرقُ بينهما هو
  /// ما يمنع أن يصير الضغطُ على «إلغاء» بتّاً صامتاً.
  Future<String?> _askNote(BuildContext context, {required bool approve}) {
    final controller = TextEditingController();

    return showDialog<String>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(approve ? 'قبول العذر' : 'رفض العذر'),
        content: SizedBox(
          width: 420,
          child: TextField(
            controller: controller,
            maxLines: 3,
            autofocus: true,
            decoration: const InputDecoration(
              labelText: 'ملاحظة (اختيارية)',
              border: OutlineInputBorder(),
            ),
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(),
            child: const Text('إلغاء'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(controller.text),
            child: Text(approve ? 'قبول' : 'رفض'),
          ),
        ],
      ),
    );
  }

  static String _date(DateTime value) =>
      '${value.year}/${value.month.toString().padLeft(2, '0')}/'
      '${value.day.toString().padLeft(2, '0')}';
}

class _StatusChip extends StatelessWidget {
  const _StatusChip({required this.excuse});

  final ExcuseView excuse;

  @override
  Widget build(BuildContext context) {
    return StatusBadge(
      excuse.statusLabel,
      tone: switch (excuse.status) {
        'approved' => StatusTone.success,
        'rejected' => StatusTone.danger,
        _ => StatusTone.warning,
      },
      icon: switch (excuse.status) {
        'approved' => NzIcons.checkCircle,
        'rejected' => NzIcons.xCircle,
        _ => NzIcons.clock,
      },
    );
  }
}
