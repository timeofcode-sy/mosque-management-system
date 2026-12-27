import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/sync_bar.dart';
import 'library/library_common.dart';

/// رقاقاتُ المدّة فوق شاشتَي المتابعة.
class _RangeBar extends StatelessWidget {
  const _RangeBar({required this.value, required this.options, required this.onChanged});

  final String value;
  final Map<String, String> options;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
      child: Wrap(
        spacing: 8,
        children: [
          for (final MapEntry(:key, value: label) in options.entries)
            ChoiceChip(label: Text(label), selected: value == key, onSelected: (_) => onChanged(key)),
        ],
      ),
    );
  }
}

/// «مقارنة المعاهد» — أعدادُ كلّ معهدٍ ونسبةُ حضوره، كلوحة المعاهد في الموقع.
class InstitutesOverviewScreen extends StatefulWidget {
  const InstitutesOverviewScreen({super.key});

  @override
  State<InstitutesOverviewScreen> createState() => _InstitutesOverviewScreenState();
}

class _InstitutesOverviewScreenState extends State<InstitutesOverviewScreen> {
  String _range = 'month';

  @override
  Widget build(BuildContext context) {
    final admin = AppScope.of(context).admin;

    return Scaffold(
      appBar: AppBar(title: const Text('مقارنة المعاهد'), actions: const [PhoneSyncAction()]),
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _RangeBar(
            value: _range,
            options: const {'week': 'الأسبوع', 'month': 'الشهر'},
            onChanged: (value) => setState(() => _range = value),
          ),
          Expanded(
            child: LibraryOnline<List<InstituteComparison>>(
              key: ValueKey(_range),
              load: () => admin.loadInstitutesOverview(_range),
              builder: (context, institutes, _) => ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
                children: [
                  if (institutes.isEmpty) const EmptyState(message: 'لا معاهد.', icon: NzIcons.mosque),
                  for (final institute in institutes)
                    Card(
                      margin: const EdgeInsets.only(bottom: 8),
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          spacing: 8,
                          children: [
                            Row(
                              spacing: 8,
                              children: [
                                Expanded(child: Text(institute.name, style: Theme.of(context).textTheme.titleMedium)),
                                if (!institute.isActive) const NzTag('موقوف'),
                                Text('${institute.rate.toStringAsFixed(1)}%'),
                              ],
                            ),
                            LinearProgressIndicator(
                              value: (institute.rate / 100).clamp(0, 1).toDouble(),
                              semanticsLabel: 'نسبة الحضور',
                            ),
                            Text(
                              '${institute.students} طالباً · ${institute.circles} حلقة · ${institute.teachers} أستاذاً · '
                              '${institute.sessions} جلسة · ${institute.points.toStringAsFixed(0)} نقطة',
                              style: Theme.of(context).textTheme.bodySmall,
                            ),
                          ],
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// «تفقّد الأساتذة» — حضورُ كلّ أستاذٍ في جلسات حلقاته، وسجلُّه يوماً بيوم.
class TeacherAttendanceScreen extends StatefulWidget {
  const TeacherAttendanceScreen({super.key});

  @override
  State<TeacherAttendanceScreen> createState() => _TeacherAttendanceScreenState();
}

class _TeacherAttendanceScreenState extends State<TeacherAttendanceScreen> {
  String _range = 'week';

  @override
  Widget build(BuildContext context) {
    final admin = AppScope.of(context).admin;

    return Scaffold(
      appBar: AppBar(title: const Text('تفقّد الأساتذة'), actions: const [PhoneSyncAction()]),
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _RangeBar(
            value: _range,
            options: const {'week': 'الأسبوع', 'month': 'الشهر', 'course': 'الدورة كاملة'},
            onChanged: (value) => setState(() => _range = value),
          ),
          Expanded(
            child: LibraryOnline<List<TeacherAttendanceSummary>>(
              key: ValueKey(_range),
              load: () => admin.loadTeacherAttendance(_range),
              builder: (context, teachers, _) => ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
                children: [
                  if (teachers.isEmpty)
                    const EmptyState(message: 'لا أساتذة مسندين في الدورة الجارية.', icon: NzIcons.user),
                  for (final teacher in teachers)
                    Card(
                      margin: const EdgeInsets.only(bottom: 8),
                      child: ListTile(
                        key: ValueKey('teacher-${teacher.uuid}'),
                        title: Text(teacher.name),
                        subtitle: Text(
                          [
                            teacher.circles.join('، '),
                            'حاضر ${teacher.present} · متأخّر ${teacher.late} · غائب ${teacher.absent} · بعذر ${teacher.excused}',
                            if (teacher.unrecorded > 0) 'بلا تسجيل ${teacher.unrecorded}',
                          ].join('\n'),
                        ),
                        isThreeLine: true,
                        trailing: Text(teacher.rate == null ? '—' : '${teacher.rate!.toStringAsFixed(0)}%'),
                        onTap: () => Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => _TeacherLogScreen(admin: admin, teacher: teacher, range: _range),
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _TeacherLogScreen extends StatelessWidget {
  const _TeacherLogScreen({required this.admin, required this.teacher, required this.range});

  final AdminRepository admin;
  final TeacherAttendanceSummary teacher;
  final String range;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(teacher.name)),
      body: LibraryOnline<List<TeacherAttendanceDay>>(
        load: () => admin.loadTeacherAttendanceLog(teacher.uuid, range),
        builder: (context, days, _) => ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.all(16),
          children: [
            if (days.isEmpty) const EmptyState(message: 'لا جلسات في هذه المدّة.', icon: NzIcons.calendar),
            for (final day in days)
              ListTile(
                title: Text('${day.date} · ${day.circle}'),
                subtitle: (day.note ?? '').isEmpty ? null : Text(day.note!),
                trailing: StatusBadge(
                  day.lateMinutes > 0 ? '${day.statusLabel} ${day.lateMinutes} د' : day.statusLabel,
                  tone: switch (day.status) {
                    'present' => StatusTone.success,
                    'late' => StatusTone.warning,
                    'absent' => StatusTone.danger,
                    _ => StatusTone.neutral,
                  },
                ),
              ),
          ],
        ),
      ),
    );
  }
}
