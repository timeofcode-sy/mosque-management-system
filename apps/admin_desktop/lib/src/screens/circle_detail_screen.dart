import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/connected_action.dart';
import '../widgets/sync_bar.dart';
import 'circle_form.dart';
import 'transfer_dialog.dart';

/// صفحةُ الحلقة (1.1.0) — نظيرُ `circles/show` في اللوحة: بياناتُها (الدوام والقاعة والطاقة والمستوى)، وأساتذتُها،
/// وطلابُها مع نقلهم، وتسجيلُ طالبٍ بلا حلقة فيها؛ وتعديلُها وحذفُها.
///
/// تُقرأ من drift فتُفتح بلا شبكة. والتسجيلُ والنقلُ يُصفّان للمزامنة كما في «التسجيل والنقل»، والتعديلُ والحذفُ
/// متّصلان.
class CircleDetailScreen extends StatelessWidget {
  const CircleDetailScreen({
    super.key,
    required this.courseCircleUuid,
    this.definition,
  });

  final String courseCircleUuid;
  final CircleDefinitionView? definition;

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);
    final canManage = deps.session.can('circles.manage');
    final canEnroll = deps.session.can('enrollments.manage');
    final canTransfer = deps.session.can('transfers.manage');

    return StreamBuilder<List<CircleView>>(
      stream: deps.circles.watchCircles(),
      builder: (context, circles) {
        final circle = circles.data
            ?.where((c) => c.uuid == courseCircleUuid)
            .firstOrNull;

        return Scaffold(
          appBar: AppBar(
            title: Text(circle?.circleName ?? 'الحلقة'),
            actions: [
              const PhoneSyncAction(),
              if (canManage && definition != null)
                AdaptiveAction(
                  icon: NzIcons.edit,
                  label: 'تعديل',
                  onPressed: () => showCircleForm(context, circle: definition),
                ),
              if (canManage && definition != null)
                IconButton(
                  tooltip: 'حذف الحلقة',
                  icon: NzIcon(NzIcons.trash, color: context.nz.danger),
                  onPressed: () => _delete(context),
                ),
            ],
          ),
          body: circle == null
              ? const Center(child: CircularProgressIndicator())
              : StreamBuilder<List<StudentListEntry>>(
                  stream: deps.students.watchStudents(),
                  builder: (context, snapshot) {
                    if (!snapshot.hasData) {
                      return const Center(child: CircularProgressIndicator());
                    }

                    final active = snapshot.data!.where(
                      (student) => student.status == 'active',
                    );
                    final roster = active
                        .where(
                          (student) => student.courseCircleUuid == circle.uuid,
                        )
                        .toList();
                    final unassigned = active
                        .where((student) => student.courseCircleUuid == null)
                        .toList();

                    return ListView(
                      padding: const EdgeInsets.all(16),
                      children: [
                        _Summary(circle: circle),
                        const SizedBox(height: 16),
                        Row(
                          children: [
                            Expanded(
                              child: Text(
                                'الطلاب (${roster.length})',
                                style: NzType.title.copyWith(
                                  color: context.nz.ink,
                                ),
                              ),
                            ),
                            if (canEnroll && unassigned.isNotEmpty)
                              TextButton.icon(
                                icon: const NzIcon(NzIcons.userPlus, size: 18),
                                label: const Text('تسجيل طالب'),
                                onPressed: () =>
                                    _enroll(context, circle, unassigned),
                              ),
                          ],
                        ),
                        const SizedBox(height: 8),
                        if (roster.isEmpty)
                          const Padding(
                            padding: EdgeInsets.symmetric(vertical: 24),
                            child: EmptyState(
                              message: 'لا طلاب في هذه الحلقة بعد.',
                              icon: NzIcons.userMinus,
                            ),
                          )
                        else
                          Card(
                            clipBehavior: Clip.antiAlias,
                            child: Column(
                              children: [
                                for (final (index, student)
                                    in roster.indexed) ...[
                                  if (index > 0) const Divider(height: 1),
                                  ListTile(
                                    leading: StudentAvatar(
                                      photoPath: student.photoPath,
                                      size: 40,
                                    ),
                                    title: Text(student.fullName),
                                    subtitle: Text(
                                      student.registrationNo ?? '—',
                                    ),
                                    trailing: canTransfer
                                        ? TextButton.icon(
                                            icon: const NzIcon(
                                              NzIcons.review,
                                              size: 18,
                                            ),
                                            label: const Text('نقل'),
                                            onPressed: () => showTransferDialog(
                                              context,
                                              student: student,
                                            ),
                                          )
                                        : null,
                                  ),
                                ],
                              ],
                            ),
                          ),
                      ],
                    );
                  },
                ),
        );
      },
    );
  }

  Future<void> _enroll(
    BuildContext context,
    CircleView circle,
    List<StudentListEntry> unassigned,
  ) async {
    final picked = await showDialog<StudentListEntry>(
      context: context,
      builder: (dialogContext) => SimpleDialog(
        title: Text('تسجيل طالب في ${circle.circleName}'),
        children: [
          for (final student in unassigned)
            SimpleDialogOption(
              onPressed: () => Navigator.of(dialogContext).pop(student),
              child: Text(student.fullName),
            ),
        ],
      ),
    );

    if (picked == null || !context.mounted) {
      return;
    }

    final messenger = ScaffoldMessenger.of(context);
    await AppScope.of(context).students
        .enrollStudent(studentUuid: picked.uuid, courseCircleUuid: circle.uuid);

    // الطاقةُ تنبيهٌ لا قيد: يُسجَّل، ويُقال إن تجاوزها.
    final over =
        circle.capacity != null && circle.studentsCount + 1 > circle.capacity!;
    messenger.showSnackBar(
      SnackBar(
        content: Text(
          over
              ? 'صُفَّ التسجيلُ للمزامنة — وتجاوزت الحلقةُ طاقتَها: ${circle.studentsCount + 1} من ${circle.capacity}.'
              : 'صُفَّ التسجيلُ للمزامنة.',
        ),
      ),
    );
  }

  /// حلقةٌ فيها طلابٌ مسجَّلون يرفضها الخادمُ برسالته (انقلهم أولاً)، فلا فحصَ هنا.
  Future<void> _delete(BuildContext context) async {
    final confirmed = await confirmAction(
      context,
      title: 'حذف الحلقة',
      message:
          'ستُحذف حلقة «${definition!.name}» من الدورة الجارية.\nويبقى سجلُّ حضورها وتسميعها السابق محفوظاً.',
      confirmLabel: 'حذف',
      destructive: true,
    );

    if (!confirmed || !context.mounted) {
      return;
    }

    final navigator = Navigator.of(context);
    final ok = await runConnected(
      context,
      () => AppScope.of(context).catalog.deleteCircle(definition!.uuid),
      success: 'حُذفت الحلقة.',
    );

    if (ok) {
      navigator.pop();
    }
  }
}

class _Summary extends StatelessWidget {
  const _Summary({required this.circle});

  final CircleView circle;

  @override
  Widget build(BuildContext context) {
    final rows = <(String, Widget)>[
      (
        'الدوام',
        Text('${circle.shiftName} · ${circle.shiftTimesOn(DateTime.now())}'),
      ),
      ('المستوى', Text(circle.level ?? '—')),
      ('القاعة', Text(circle.room ?? '—')),
      (
        'الطلاب',
        CapacityLabel(count: circle.studentsCount, capacity: circle.capacity),
      ),
      (
        'الأساتذة',
        Text(
          circle.teachers.isEmpty ? 'بلا أستاذ مسنَد' : circle.teachersLabel,
        ),
      ),
    ];

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          spacing: 10,
          children: [
            for (final (label, value) in rows)
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SizedBox(
                    width: 96,
                    child: Text(
                      label,
                      style: NzType.label.copyWith(color: context.nz.inkMuted),
                    ),
                  ),
                  Expanded(child: value),
                ],
              ),
          ],
        ),
      ),
    );
  }
}
