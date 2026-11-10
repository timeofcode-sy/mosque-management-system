import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/connected_action.dart';
import '../widgets/sync_bar.dart';
import 'teacher_form_screen.dart';

/// الأساتذة — كانوا في لوحة الويب وحدها، خلف `teachers.manage`.
///
/// القراءةُ من drift والكتابةُ REST كـ«الدورات وأوقات الدوام».
///
/// 🔄 1.1.0 — الإضافةُ والتعديلُ في استمارةٍ واحدة كما في اللوحة ([TeacherFormScreen]): الحقولُ كلّها والواصفاتُ
/// المخصّصة والصورة. وزرّا «الصورة» و«إنشاء حساب دخول» أُزيلا: الصورةُ في الاستمارة، والحسابُ يُنشأ مع الأستاذ
/// وتديره «بيانات الدخول».
class TeachersScreen extends StatelessWidget {
  const TeachersScreen({super.key});

  static const statuses = TeacherFormScreen.statuses;

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('الأساتذة'),
        actions: const [PhoneSyncAction()],
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _open(context),
        icon: const NzIcon(NzIcons.userPlus),
        label: const Text('أستاذ جديد'),
      ),
      body: StreamBuilder<List<TeacherEntry>>(
        stream: deps.content.watchTeachers(),
        builder: (context, snapshot) {
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }

          final teachers = snapshot.data!;

          if (teachers.isEmpty) {
            return const EmptyState(
              message: 'لا أساتذة في هذا المعهد بعد.',
              icon: NzIcons.user,
            );
          }

          return ListView.separated(
            padding: EdgeInsets.fromLTRB(context.gutter(), 16, context.gutter(), 96),
            itemCount: teachers.length,
            separatorBuilder: (_, _) => const Divider(height: 1),
            itemBuilder: (context, index) => _row(context, teachers[index]),
          );
        },
      ),
    );
  }

  Widget _row(BuildContext context, TeacherEntry teacher) {
    final actions = [
      RowAction(
        icon: NzIcons.edit,
        label: 'تعديل',
        onPressed: () => _open(context, teacher),
      ),
      RowAction(
        icon: NzIcons.trash,
        label: 'حذف',
        destructive: true,
        onPressed: () => _delete(context, teacher),
      ),
    ];

    return ListTile(
      leading: StudentAvatar(photoPath: teacher.photoPath, size: 40, icon: NzIcons.user),
      title: Text(teacher.displayName),
      subtitle: Text(
        [
          statuses[teacher.status] ?? teacher.status,
          if (teacher.phone != null && teacher.phone!.isNotEmpty) teacher.phone!,
        ].join(' · '),
      ),
      onTap: () => _open(context, teacher),
      trailing: context.isCompact
          ? RowActionsMenu(actions: actions)
          : Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                for (final action in actions)
                  IconButton(
                    tooltip: action.label,
                    onPressed: action.onPressed,
                    icon: NzIcon(
                      action.icon,
                      size: 18,
                      color: action.destructive ? context.nz.danger : null,
                    ),
                  ),
              ],
            ),
    );
  }

  Future<void> _open(BuildContext context, [TeacherEntry? teacher]) {
    return Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => TeacherFormScreen(uuid: teacher?.uuid)),
    );
  }

  Future<void> _delete(BuildContext context, TeacherEntry teacher) async {
    final confirmed = await confirmAction(
      context,
      title: 'حذف الأستاذ',
      message: 'سيُحذف «${teacher.displayName}» من قائمة الأساتذة.\n'
          'وتبقى جلساتُه وتفقّداتُه السابقة في السجلّ.',
      confirmLabel: 'حذف',
      destructive: true,
    );

    if (!confirmed || !context.mounted) {
      return;
    }

    final deps = AppScope.of(context);

    await runConnected(
      context,
      () => deps.content.deleteTeacher(teacher.uuid),
      success: 'حُذف الأستاذ.',
    );
  }
}
