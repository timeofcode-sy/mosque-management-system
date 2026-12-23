import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/custom_field_input.dart';
import '../widgets/sync_bar.dart';
import 'badge_form.dart';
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
          featured: StatCard(
            featured: true,
            value: '${profile.details.memorizedJuz.length}',
            label: 'الأجزاء المحفوظة',
            icon: NzIcons.mushaf,
            hint: profile.details.currentJuz == null ? 'من 30 جزءاً' : 'يحفظ الآن الجزء ${profile.details.currentJuz}',
          ),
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
              label: 'بعذر',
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
        // م.10.5 — أوسمتُه، ومنحُ وسامٍ يدويّ لمن يملك badges.award.
        const SizedBox(height: 16),
        _BadgesCard(studentUuid: profile.uuid, studentName: profile.fullName),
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

/// أوسمةُ الطالب في ملفّه — م.10.5. متّصلةٌ كالمكتبة: الخزانةُ تُقرأ من الخادم، والمنحُ من هنا
/// REST مباشر (الأستاذُ وحده يمنح أوف-لاين من ورقة التفقّد في تطبيقه).
class _BadgesCard extends StatefulWidget {
  const _BadgesCard({required this.studentUuid, required this.studentName});

  final String studentUuid;
  final String studentName;

  @override
  State<_BadgesCard> createState() => _BadgesCardState();
}

class _BadgesCardState extends State<_BadgesCard> {
  Future<BadgeCabinet>? _future;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _reload());
  }

  void _reload() {
    final future = AppScope.of(context).library.cabinetOf(widget.studentUuid);

    setState(() {
      _future = future;
    });
  }

  Future<void> _award() async {
    final deps = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final note = TextEditingController();
    List<BadgeInfo> manual;

    try {
      manual = (await deps.library.badges()).where((badge) => badge.isManual && badge.isActive).toList();
    } on Object catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(messageFor(error))));

      return;
    }

    if (!mounted) {
      return;
    }

    BadgeInfo? chosen = manual.firstOrNull;
    final canManage = deps.session.can('badges.manage');

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setDialog) => AlertDialog(
          title: Text('منح وسام لـ${widget.studentName}'),
          content: SizedBox(
            width: 420,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                Wrap(
                  spacing: 8,
                  runSpacing: 12,
                  children: [
                    for (final badge in manual)
                      ChoiceChip(
                        avatar: NzIcon(badge.icon, size: 16),
                        label: Text(badge.name),
                        selected: chosen?.uuid == badge.uuid,
                        onSelected: (_) => setDialog(() => chosen = badge),
                      ),
                    // وسامٌ ليس في القائمة: يضيفه المديرُ من هنا ويمنحه في الحال.
                    if (canManage)
                      ActionChip(
                        key: const ValueKey('award-new-badge'),
                        avatar: const NzIcon(NzIcons.plus, size: 16),
                        label: const Text('وسام جديد'),
                        onPressed: () async {
                          final created = await showBadgeForm(context);

                          if (created != null && created.isManual && created.isActive && context.mounted) {
                            setDialog(() {
                              manual.add(created);
                              chosen = created;
                            });
                          }
                        },
                      ),
                  ],
                ),
                TextField(controller: note, decoration: const InputDecoration(labelText: 'لماذا؟ (اختياري)')),
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('إلغاء')),
            FilledButton(onPressed: chosen == null ? null : () => Navigator.pop(context, true), child: const Text('منح')),
          ],
        ),
      ),
    );

    if (confirmed != true || chosen == null) {
      return;
    }

    try {
      await deps.library.award(studentUuid: widget.studentUuid, badgeUuid: chosen!.uuid, note: note.text);
      messenger.showSnackBar(SnackBar(content: Text('نال ${widget.studentName} وسامَ «${chosen!.name}».')));
      _reload();
    } on Object catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(messageFor(error))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final canAward = AppScope.of(context).session.snapshot?.can('badges.award') ?? false;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 12,
          children: [
            Row(
              children: [
                Expanded(child: Text('الأوسمة', style: Theme.of(context).textTheme.titleMedium)),
                if (canAward)
                  TextButton.icon(onPressed: _award, icon: const NzIcon(NzIcons.medal, size: 18), label: const Text('منح وسام')),
              ],
            ),
            FutureBuilder<BadgeCabinet>(
              future: _future,
              builder: (context, snapshot) {
                if (snapshot.hasError) {
                  return Text(
                    isOffline(snapshot.error!) ? 'الأوسمةُ تحتاج اتصالاً.' : messageFor(snapshot.error!),
                    style: NzType.caption.copyWith(color: context.nz.inkMuted),
                  );
                }

                final cabinet = snapshot.data;

                if (cabinet == null) {
                  return const LinearProgressIndicator();
                }

                if (cabinet.earned.isEmpty) {
                  return Text('لم ينل وساماً بعد.', style: NzType.caption.copyWith(color: context.nz.inkMuted));
                }

                return Wrap(
                  spacing: 12,
                  runSpacing: 12,
                  children: [
                    for (final group in cabinet.grouped)
                      Tooltip(
                        message: [group.latest.badge.name, ?group.latest.scope, ?group.latest.note].join(' · '),
                        child: SizedBox(
                          width: 76,
                          child: Column(
                            spacing: 4,
                            children: [
                              BadgeMedal(icon: group.latest.badge.icon, tier: group.latest.badge.tier, size: 48, count: group.count),
                              Text(group.latest.badge.name, maxLines: 2, textAlign: TextAlign.center, style: NzType.caption),
                            ],
                          ),
                        ),
                      ),
                  ],
                );
              },
            ),
          ],
        ),
      ),
    );
  }
}
