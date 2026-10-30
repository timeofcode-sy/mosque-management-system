import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/custom_field_input.dart';
import '../widgets/sync_bar.dart';
import 'exam_dialog.dart';
import 'exams_screen.dart';

/// ملفُّ الطالب: حضورُه ونقاطُه ومحفوظاتُه — كلُّها من drift.
///
/// النِّسَبُ والمجاميعُ تُحسب هنا لا تُطلب من الخادم: الإحصاءاتُ المشتقّة خارج
/// المزامنة أصلاً ([SYNC-PROTOCOL.md §7](../../../../../docs/SYNC-PROTOCOL.md))،
/// وحسابُها في [StudentProfile] داخل `mousqe_core` — يستدعيه السطحان.
///
/// وما يختلف عن نظيرِه في تطبيق الأستاذ **التخطيطُ وحده**: الشاشةُ عريضة فتُعرض
/// الأقسامُ الثلاثة في عمودين متجاورين بدل قائمةٍ واحدة طويلة يُمرَّر فيها.
class StudentProfileScreen extends StatelessWidget {
  const StudentProfileScreen({super.key, required this.studentId});

  final int studentId;

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);

    return StreamBuilder<StudentProfile?>(
      stream: deps.circles.watchStudentProfile(studentId),
      builder: (context, snapshot) {
        final profile = snapshot.data;

        return Scaffold(
          appBar: AppBar(
            title: Row(
              spacing: 10,
              children: [
                if (profile != null) StudentAvatar(photoPath: profile.photoPath, size: 36),
                Flexible(child: Text(profile?.fullName ?? 'ملف الطالب')),
              ],
            ),
            actions: const [PhoneSyncAction()],
          ),
          body: profile == null
              ? const Center(child: CircularProgressIndicator())
              : _Body(profile: profile),
        );
      },
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({required this.profile});

  final StudentProfile profile;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final rate = profile.attendanceRate;

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        if (profile.registrationNo != null)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Text(
              'رقم التسجيل: ${profile.registrationNo}',
              style: theme.textTheme.bodySmall,
            ),
          ),
        // ستٌّ في صفٍّ على الشاشة العريضة، واثنتان في صفٍّ على الهاتف.
        StatGrid(
          spacing: 8,
          children: [
            StatCard(
              value: rate == null ? '—' : '${rate.toStringAsFixed(1)}%',
              label: 'نسبة الحضور',
              icon: NzIcons.percent,
            ),
            StatCard(
              value: profile.totalPoints.toStringAsFixed(1),
              label: 'مجموع النقاط',
              icon: NzIcons.star,
            ),
            StatCard(
              value: '${profile.countOf(AttendanceStatus.present)}',
              label: 'حاضر',
            ),
            StatCard(
              value: '${profile.countOf(AttendanceStatus.absent)}',
              label: 'غائب',
            ),
            StatCard(
              value: '${profile.countOf(AttendanceStatus.late)}',
              label: 'متأخر',
            ),
            StatCard(
              value: '${profile.countOf(AttendanceStatus.excused)}',
              label: 'غائب بعذر',
            ),
          ],
        ),
        if (profile.details.memorizedJuz.isNotEmpty ||
            profile.details.currentJuz != null) ...[
          const SizedBox(height: 16),
          JuzProgressCard(
            memorized: profile.details.memorizedJuz.toSet(),
            current: profile.details.currentJuz,
          ),
        ],
        const SizedBox(height: 20),
        // 🔄 1.1.0 — الواصفاتُ المخصّصة كما في صفحة الطالب في اللوحة.
        CustomFieldEntriesCard(
          entity: 'student',
          ownerUuid: profile.uuid,
          load: AppScope.of(context).content.loadCustomFieldEntries,
          bottom: 20,
        ),
        // عمودان على الشاشة العريضة، وعمودٌ واحد على الهاتف.
        Flex(
          direction: context.isCompact ? Axis.vertical : Axis.horizontal,
          crossAxisAlignment: context.isCompact
              ? CrossAxisAlignment.stretch
              : CrossAxisAlignment.start,
          spacing: 16,
          children: [
            _expand(
              context,
              _Section(
                title: 'المحفوظات',
                empty: 'لا تسميعَ مسجَّلاً بعد.',
                children: [
                  for (final row in profile.recitations.take(30))
                    ListTile(
                      dense: true,
                      title: Text(profile.rangeOf(row) ?? 'تسميع'),
                      subtitle: Text(
                        '${DateFormat('yyyy-MM-dd').format(row.date)} · '
                        '${recitationTypeLabelOf(row.type)}'
                        '${row.grade == null ? '' : ' · ${recitationGradeLabelOf(row.grade!)}'}',
                      ),
                      // الأسطر والنقاط محسوبةٌ على الخادم ومجمَّدة — تُعرض كما وصلت.
                      trailing: Text('${row.points.toStringAsFixed(1)} نقطة'),
                    ),
                ],
              ),
            ),
            _expand(
              context,
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  _ExamsSection(studentUuid: profile.uuid, studentName: profile.fullName),
                  const SizedBox(height: 16),
                  _Section(
                    title: 'النقاط اليدوية',
                    empty: 'لا نقاطَ يدوية.',
                    children: [
                      for (final row in profile.points.take(20))
                        ListTile(
                          dense: true,
                          title: Text(pointsReasonLabelOf(row.reason)),
                          subtitle: Text(
                            DateFormat('yyyy-MM-dd').format(row.awardedOn),
                          ),
                          trailing: Text('${row.points.toStringAsFixed(1)} نقطة'),
                        ),
                    ],
                  ),
                  const SizedBox(height: 16),
                  _Section(
                    title: 'سجل الحضور',
                    empty: 'لا سجلَّ حضور بعد.',
                    children: [
                      for (final entry in profile.attendance.take(30))
                        ListTile(
                          dense: true,
                          title: Text(
                            DateFormat('yyyy-MM-dd').format(entry.date),
                          ),
                          subtitle: entry.note == null
                              ? null
                              : Text(entry.note!),
                          trailing: Row(
                            mainAxisSize: MainAxisSize.min,
                            spacing: 8,
                            children: [
                              if (entry.lateMinutes != null)
                                Text('${entry.lateMinutes} دقيقة'),
                              AttendanceStatusBadge(
                                status: badgeOf(entry.status),
                              ),
                            ],
                          ),
                        ),
                    ],
                  ),
                ],
              ),
            ),
          ],
        ),
      ],
    );
  }

  /// عمودٌ يتقاسم العرضَ على الشاشة العريضة، وبطولِه على الهاتف.
  static Widget _expand(BuildContext context, Widget child) =>
      context.isCompact ? child : Expanded(child: child);
}

/// سجلُّ سبر الطالب — من الشبكة لا من drift (لا يُزامَن)، ويبقى آخرُ ما قُرئ بلا اتصال.
class _ExamsSection extends StatefulWidget {
  const _ExamsSection({required this.studentUuid, required this.studentName});

  final String studentUuid;
  final String studentName;

  @override
  State<_ExamsSection> createState() => _ExamsSectionState();
}

class _ExamsSectionState extends State<_ExamsSection> {
  Future<Snapshot<List<JuzExamEntry>>>? _exams;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _exams ??= AppScope.of(context).content.loadExams(studentUuid: widget.studentUuid);
  }

  Future<void> _record() async {
    final saved = await showExamDialog(context, student: (uuid: widget.studentUuid, name: widget.studentName));

    if (saved && mounted) {
      setState(() => _exams = AppScope.of(context).content.loadExams(studentUuid: widget.studentUuid));
    }
  }

  @override
  Widget build(BuildContext context) {
    final action = canRecordExams(context)
        ? TextButton.icon(
            key: const ValueKey('new-student-exam'),
            onPressed: _record,
            icon: const NzIcon(NzIcons.plus, size: 18),
            label: const Text('اختبار جديد'),
          )
        : null;

    return FutureBuilder<Snapshot<List<JuzExamEntry>>>(
      future: _exams,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return _Section(
            title: 'الاختبارات',
            action: action,
            empty: '',
            children: const [LinearProgressIndicator()],
          );
        }

        return _Section(
          title: 'الاختبارات',
          action: action,
          empty: snapshot.hasError ? messageFor(snapshot.error!) : 'لم يُسبر هذا الطالبُ بعد.',
          children: [
            for (final exam in snapshot.data?.value ?? const <JuzExamEntry>[])
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 8),
                child: ExamTile(exam: exam),
              ),
          ],
        );
      },
    );
  }
}

class _Section extends StatelessWidget {
  const _Section({
    required this.title,
    required this.empty,
    required this.children,
    this.action,
  });

  final String title;

  /// زرٌّ بجوار العنوان — «اختبار جديد» في قسم الاختبارات.
  final Widget? action;
  final String empty;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Card(
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 8),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
              child: Row(
                children: [
                  Expanded(child: Text(title, style: theme.textTheme.titleSmall)),
                  ?action,
                ],
              ),
            ),
            if (children.isEmpty)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
                child: Text(empty, style: theme.textTheme.bodySmall),
              )
            else
              ...children,
          ],
        ),
      ),
    );
  }
}

/// `AttendanceStatus` ⇒ شارةُ `mousqe_ui` — والحزمةُ لا تعرف تعدادات `mousqe_core`
/// عمداً ([CHECKPOINT-PHASE-6.3.MD §3.1]).
BadgeStatus badgeOf(AttendanceStatus status) => switch (status) {
  AttendanceStatus.present => BadgeStatus.present,
  AttendanceStatus.absent => BadgeStatus.absent,
  AttendanceStatus.late => BadgeStatus.late,
  AttendanceStatus.excused => BadgeStatus.excused,
};
