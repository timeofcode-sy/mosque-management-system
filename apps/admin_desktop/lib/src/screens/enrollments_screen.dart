import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/sync_bar.dart';
import 'transfer_dialog.dart';

/// التسجيلُ والنقل — ✅ م.6.5.
///
/// **وهي شاشةٌ مقلوبةُ الترتيب عن «الطلاب»**: تلك تبدأ من الطالب وتسأل «أين
/// حلقته؟»، وهذه تبدأ من الحلقة وتسأل «من فيها ومن ينقصها». والمشرفُ يفتح هذه
/// أوّلَ الدورة حين يوزّع مئةَ طالبٍ على عشر حلقات، وتلك حين يسأل عن طالبٍ بعينه.
class EnrollmentsScreen extends StatefulWidget {
  const EnrollmentsScreen({super.key});

  @override
  State<EnrollmentsScreen> createState() => _EnrollmentsScreenState();
}

class _EnrollmentsScreenState extends State<EnrollmentsScreen> {
  String? _circle;

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);
    final canEnroll = deps.session.can('enrollments.manage');
    final canTransfer = deps.session.can('transfers.manage');

    return Scaffold(
      appBar: const _EnrollmentsBar(),
      body: FutureBuilder<List<CircleView>>(
        future: deps.circles.loadCircles(),
        builder: (context, circleSnapshot) {
          if (!circleSnapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }

          final circles = circleSnapshot.data!;

          if (circles.isEmpty) {
            return EmptyState(
              message:
                  'لا حلقات في الدورة الجارية.\n'
                  'هيّئ الدورةَ وأوقاتَ دوامها وحلقاتِها أوّلاً من باب «الدورات وأوقات الدوام».',
              icon: NzIcons.halaqa,
              onRetry: deps.sync.syncNow,
            );
          }

          return StreamBuilder<List<StudentListEntry>>(
            stream: deps.students.watchStudents(),
            builder: (context, snapshot) {
              if (!snapshot.hasData) {
                return const Center(child: CircularProgressIndicator());
              }

              final students = snapshot.data!
                  .where((student) => student.status == 'active')
                  .toList();

              final unassigned = students
                  .where((s) => s.circleName == null)
                  .toList();

              final content = _circle == null
                  ? _Unassigned(
                      students: unassigned,
                      circles: circles,
                      canEnroll: canEnroll,
                    )
                  : _Roster(
                      circle: circles.firstWhere((c) => c.uuid == _circle),
                      students: students,
                      canTransfer: canTransfer,
                    );

              // الهاتف: القائمةُ الجانبية (320px) لا تجاور المحتوى في 360px —
              // فتصير منتقياً فوقه بالخيارات نفسها.
              if (context.isCompact) {
                return Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Padding(
                      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                      child: _CirclePicker(
                        circles: circles,
                        selected: _circle,
                        onSelect: (uuid) => setState(() => _circle = uuid),
                        unassignedCount: unassigned.length,
                      ),
                    ),
                    const Divider(height: 1),
                    Expanded(child: content),
                  ],
                );
              }

              return Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  SizedBox(
                    width: 320,
                    child: _CircleList(
                      circles: circles,
                      selected: _circle,
                      onSelect: (uuid) => setState(() => _circle = uuid),
                      unassignedCount: unassigned.length,
                    ),
                  ),
                  const VerticalDivider(width: 1),
                  Expanded(child: content),
                ],
              );
            },
          );
        },
      ),
    );
  }
}

class _EnrollmentsBar extends StatelessWidget implements PreferredSizeWidget {
  const _EnrollmentsBar();

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight);

  @override
  Widget build(BuildContext context) => AppBar(
    title: const Text('التسجيل والنقل'),
    actions: const [PhoneSyncAction()],
  );
}

class _CircleList extends StatelessWidget {
  const _CircleList({
    required this.circles,
    required this.selected,
    required this.onSelect,
    required this.unassignedCount,
  });

  final List<CircleView> circles;
  final String? selected;
  final ValueChanged<String?> onSelect;
  final int unassignedCount;

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.symmetric(vertical: 8),
      children: [
        ListTile(
          selected: selected == null,
          leading: const NzIcon(NzIcons.students),
          title: const Text('بلا حلقة'),
          trailing: Text('$unassignedCount'),
          onTap: () => onSelect(null),
        ),
        const Divider(),
        for (final circle in circles)
          ListTile(
            selected: selected == circle.uuid,
            title: Text(circle.circleName),
            subtitle: Text(
              '${circle.shiftName} — ${circle.studentsCount} طالباً'
              '${circle.capacity == null ? '' : ' من ${circle.capacity}'}',
            ),
            // الحلقةُ الممتلئة تُقال قبل الضغط لا بعده: الطاقةُ الاستيعابية
            // يحرسها `EnrollStudent` على الخادم، وردُّه يصل بعد دورة مزامنة.
            trailing:
                circle.capacity != null &&
                    circle.studentsCount >= circle.capacity!
                ? Tooltip(
                    message: 'بلغت طاقتها الاستيعابية',
                    child: NzIcon(
                      NzIcons.xCircle,
                      size: 18,
                      color: Theme.of(context).colorScheme.error,
                    ),
                  )
                : null,
            onTap: () => onSelect(circle.uuid),
          ),
      ],
    );
  }
}

/// منتقي الحلقة على الهاتف — «بلا حلقة» أوّلاً كما في القائمة الجانبية.
class _CirclePicker extends StatelessWidget {
  const _CirclePicker({
    required this.circles,
    required this.selected,
    required this.onSelect,
    required this.unassignedCount,
  });

  final List<CircleView> circles;
  final String? selected;
  final ValueChanged<String?> onSelect;
  final int unassignedCount;

  @override
  Widget build(BuildContext context) {
    return DropdownButtonFormField<String?>(
      initialValue: selected,
      isExpanded: true,
      decoration: const InputDecoration(
        labelText: 'الحلقة',
        prefixIcon: NzIcon(NzIcons.halaqa, size: 20),
        border: OutlineInputBorder(),
      ),
      items: [
        DropdownMenuItem<String?>(
          value: null,
          child: Text('بلا حلقة ($unassignedCount)'),
        ),
        for (final circle in circles)
          DropdownMenuItem<String?>(
            value: circle.uuid,
            child: Text(
              '${circle.circleName} — ${circle.studentsCount}'
              '${circle.capacity == null ? '' : '/${circle.capacity}'}',
              overflow: TextOverflow.ellipsis,
            ),
          ),
      ],
      onChanged: onSelect,
    );
  }
}

class _Unassigned extends StatelessWidget {
  const _Unassigned({
    required this.students,
    required this.circles,
    required this.canEnroll,
  });

  final List<StudentListEntry> students;
  final List<CircleView> circles;
  final bool canEnroll;

  @override
  Widget build(BuildContext context) {
    if (students.isEmpty) {
      return const EmptyState(
        message: 'كلُّ طالبٍ فعّال مسجَّلٌ في حلقة.',
        icon: NzIcons.check,
      );
    }

    return ListView.separated(
      padding: const EdgeInsets.all(16),
      itemCount: students.length,
      separatorBuilder: (_, _) => const Divider(height: 1),
      itemBuilder: (context, index) {
        final student = students[index];

        return ListTile(
          leading: StudentAvatar(photoPath: student.photoPath, size: 40),
          title: Text(student.fullName),
          subtitle: Text(student.registrationNo ?? 'بلا رقم بطاقة'),
          trailing: !canEnroll
              ? null
              : context.isCompact
              ? IconButton.filledTonal(
                  tooltip: 'تسجيل في حلقة',
                  onPressed: () => _enroll(context, student),
                  icon: const NzIcon(NzIcons.userPlus, size: 20),
                )
              : FilledButton.tonal(
                  onPressed: () => _enroll(context, student),
                  child: const Text('تسجيل في حلقة'),
                ),
        );
      },
    );
  }

  /// [context] سياقُ سطرٍ في القائمة، وقد يزول السطرُ والحوارُ مفتوح (سحبٌ أخرج الطالبَ من «غير المسجَّلين»).
  /// فما يلزم بعد الحوار يُؤخذ قبله، والحوارُ يُغلَق بسياقه هو.
  Future<void> _enroll(BuildContext context, StudentListEntry student) async {
    final students = AppScope.of(context).students;
    final messenger = ScaffoldMessenger.of(context);

    final target = await showDialog<String>(
      context: context,
      builder: (dialogContext) => SimpleDialog(
        title: Text('تسجيل ${student.fullName}'),
        children: [
          for (final circle in circles)
            SimpleDialogOption(
              onPressed: () => Navigator.of(dialogContext).pop(circle.uuid),
              child: Text('${circle.circleName} — ${circle.shiftName}'),
            ),
        ],
      ),
    );

    if (target == null) {
      return;
    }

    await students.enrollStudent(
      studentUuid: student.uuid,
      courseCircleUuid: target,
    );

    messenger.showSnackBar(
      const SnackBar(content: Text('صُفَّ التسجيلُ للمزامنة.')),
    );
  }
}

class _Roster extends StatelessWidget {
  const _Roster({
    required this.circle,
    required this.students,
    required this.canTransfer,
  });

  final CircleView circle;
  final List<StudentListEntry> students;
  final bool canTransfer;

  @override
  Widget build(BuildContext context) {
    final roster = students
        .where((student) => student.courseCircleUuid == circle.uuid)
        .toList();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 8),
          child: Text(
            '${circle.circleName} — ${roster.length} طالباً',
            style: Theme.of(context).textTheme.titleMedium,
          ),
        ),
        const Divider(height: 1),
        Expanded(
          child: roster.isEmpty
              ? const EmptyState(
                  message: 'لا طلاب في هذه الحلقة بعد.',
                  icon: NzIcons.userMinus,
                )
              : ListView.separated(
                  padding: const EdgeInsets.all(16),
                  itemCount: roster.length,
                  separatorBuilder: (_, _) => const Divider(height: 1),
                  itemBuilder: (context, index) => ListTile(
                    leading: StudentAvatar(photoPath: roster[index].photoPath, size: 40),
                    title: Text(roster[index].fullName),
                    subtitle: Text(roster[index].registrationNo ?? '—'),
                    trailing: canTransfer
                        ? IconButton(
                            tooltip: 'نقل إلى حلقة أخرى',
                            icon: const NzIcon(NzIcons.review),
                            onPressed: () => showTransferDialog(
                              context,
                              student: roster[index],
                            ),
                          )
                        : null,
                  ),
                ),
        ),
      ],
    );
  }
}
