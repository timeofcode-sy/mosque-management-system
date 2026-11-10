import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/connected_action.dart';
import '../widgets/custom_field_input.dart';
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
                        if (circle.circleUuid != null)
                          CustomFieldEntriesCard(
                            entity: 'circle',
                            ownerUuid: circle.circleUuid!,
                            load: deps.content.loadCustomFieldEntries,
                          ),
                        // 🔄 1.1.0 — أساتذةُ الحلقة كما في صفحتها في اللوحة: إسنادٌ وتبديلُ دورٍ وإنهاء.
                        _TeachersSection(circle: circle, canManage: canManage),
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

/// أساتذةُ الحلقة: كلٌّ بدوره (رئيسيّ أو مساعد)، ومعه تبديلُ الدور وإنهاءُ الإسناد؛ وزرُّ «إسناد أستاذ» لمن ليس فيها.
///
/// الكتابةُ متّصلة (`/admin/course-circles/{uuid}/teachers`) ويعود أثرُها في المزامنة فتتحدّث القائمة.
class _TeachersSection extends StatelessWidget {
  const _TeachersSection({required this.circle, required this.canManage});

  final CircleView circle;
  final bool canManage;

  static const roles = {'main': 'رئيسي', 'assistant': 'مساعد'};

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                'الأساتذة (${circle.teachers.length})',
                style: NzType.title.copyWith(color: context.nz.ink),
              ),
            ),
            if (canManage)
              TextButton.icon(
                icon: const NzIcon(NzIcons.userPlus, size: 18),
                label: const Text('إسناد أستاذ'),
                onPressed: () => _assign(context),
              ),
          ],
        ),
        if (circle.teachers.isEmpty)
          Text(
            'لا أستاذ مسنَد بعد.',
            style: NzType.body.copyWith(color: context.nz.inkMuted),
          )
        else
          Card(
            margin: EdgeInsets.zero,
            clipBehavior: Clip.antiAlias,
            child: Column(
              children: [
                for (final (index, teacher) in circle.teachers.indexed) ...[
                  if (index > 0) const Divider(height: 1),
                  ListTile(
                    leading: const NzIcon(NzIcons.user),
                    title: Text(teacher.fullName),
                    subtitle: Text(roles[teacher.role] ?? teacher.role),
                    trailing: canManage
                        ? RowActionsMenu(
                            actions: [
                              RowAction(
                                icon: NzIcons.review,
                                label: teacher.role == 'main' ? 'اجعله مساعداً' : 'اجعله رئيسياً',
                                onPressed: () => _save(
                                  context,
                                  teacherUuid: teacher.uuid,
                                  role: teacher.role == 'main' ? 'assistant' : 'main',
                                  success: 'تغيّر دورُ ${teacher.fullName}.',
                                ),
                              ),
                              RowAction(
                                icon: NzIcons.userMinus,
                                label: 'إنهاء الإسناد',
                                destructive: true,
                                onPressed: () => _end(context, teacher),
                              ),
                            ],
                          )
                        : null,
                  ),
                ],
              ],
            ),
          ),
      ],
    );
  }

  Future<void> _assign(BuildContext context) async {
    final deps = AppScope.of(context);
    final assigned = {for (final teacher in circle.teachers) teacher.uuid};
    final candidates = (await deps.content.loadTeachers())
        .where((teacher) => teacher.status == 'active' && !assigned.contains(teacher.uuid))
        .toList();

    if (!context.mounted) {
      return;
    }

    if (candidates.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('لا أستاذ مستمرّ غيرُ مسنَدٍ إلى هذه الحلقة.')),
      );

      return;
    }

    final picked = await showDialog<(String, String)>(
      context: context,
      builder: (_) => _AssignDialog(circleName: circle.circleName, teachers: candidates),
    );

    if (picked == null || !context.mounted) {
      return;
    }

    await _save(context, teacherUuid: picked.$1, role: picked.$2, success: 'أُسند الأستاذ إلى الحلقة.');
  }

  Future<void> _save(
    BuildContext context, {
    required String teacherUuid,
    required String role,
    required String success,
  }) async {
    final deps = AppScope.of(context);

    final ok = await runConnected(
      context,
      () => deps.catalog.assignCircleTeacher(
        courseCircleUuid: circle.uuid,
        teacherUuid: teacherUuid,
        role: role,
      ),
      success: success,
    );

    if (ok) {
      await deps.sync.syncNow();
    }
  }

  Future<void> _end(BuildContext context, TeacherView teacher) async {
    final confirmed = await confirmAction(
      context,
      title: 'إنهاء الإسناد',
      message: 'لن يبقى «${teacher.fullName}» أستاذاً لـ«${circle.circleName}» من اليوم.\n'
          'ويبقى تفقّدُه السابق فيها منسوباً إليه.',
      confirmLabel: 'إنهاء',
      destructive: true,
    );

    if (!confirmed || !context.mounted) {
      return;
    }

    final deps = AppScope.of(context);

    final ok = await runConnected(
      context,
      () => deps.catalog.unassignCircleTeacher(courseCircleUuid: circle.uuid, teacherUuid: teacher.uuid),
      success: 'أُنهي إسنادُ ${teacher.fullName}.',
    );

    if (ok) {
      await deps.sync.syncNow();
    }
  }
}

class _AssignDialog extends StatefulWidget {
  const _AssignDialog({required this.circleName, required this.teachers});

  final String circleName;
  final List<TeacherEntry> teachers;

  @override
  State<_AssignDialog> createState() => _AssignDialogState();
}

class _AssignDialogState extends State<_AssignDialog> {
  String? _teacher;
  String _role = 'main';

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text('إسناد أستاذ إلى ${widget.circleName}'),
      content: SizedBox(
        width: 420,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          spacing: 16,
          children: [
            DropdownButtonFormField<String>(
              initialValue: _teacher,
              isExpanded: true,
              decoration: const InputDecoration(labelText: 'الأستاذ', border: OutlineInputBorder()),
              items: [
                for (final teacher in widget.teachers)
                  DropdownMenuItem(value: teacher.uuid, child: Text(teacher.displayName)),
              ],
              onChanged: (value) => setState(() => _teacher = value),
            ),
            DropdownButtonFormField<String>(
              initialValue: _role,
              isExpanded: true,
              decoration: const InputDecoration(labelText: 'الدور', border: OutlineInputBorder()),
              items: [
                for (final entry in _TeachersSection.roles.entries)
                  DropdownMenuItem(value: entry.key, child: Text(entry.value)),
              ],
              onChanged: (value) => setState(() => _role = value ?? _role),
            ),
          ],
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('إلغاء')),
        FilledButton(
          onPressed: _teacher == null ? null : () => Navigator.of(context).pop((_teacher!, _role)),
          child: const Text('إسناد'),
        ),
      ],
    );
  }
}
