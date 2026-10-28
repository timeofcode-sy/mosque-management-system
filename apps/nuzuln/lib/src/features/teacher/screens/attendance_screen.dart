import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/sync_button.dart';
import '../widgets/note_dialog.dart';
import 'points_screen.dart';
import 'recitation_screen.dart';
import 'student_profile_screen.dart';

/// شاشة التفقّد: ضغطةٌ واحدة لكل طالب.
///
/// ثلاث قواعد ملزمة تسكن هنا:
/// 1. **الحالة قرارُ الأستاذ والرقم تلقائي** — «متأخر» تملأ الدقائق من بداية
///    الدوام، وتبقى قابلةً للتصحيح اليدوي (§0 البند 2).
/// 2. **`editable` يُحترم محلياً** — جلسةٌ مكتملة أو مقفلة لا تُحرَّر، لأن الأستاذ
///    لا يملك `attendance.amend` وسيُرفض دفعُه بعد ساعات
///    ([SYNC-PROTOCOL.md §6](../../../../../../../docs/SYNC-PROTOCOL.md)).
/// 3. **لا شبكة في المسار** — الحفظ يصفّ عملية ويعود، ولا ينتظر خادماً.
class AttendanceScreen extends StatefulWidget {
  const AttendanceScreen({super.key, required this.circle, required this.date});

  final CircleView circle;
  final DateTime date;

  @override
  State<AttendanceScreen> createState() => _AttendanceScreenState();
}

class _AttendanceScreenState extends State<AttendanceScreen> {
  late DateTime _date = DateTime(
    widget.date.year,
    widget.date.month,
    widget.date.day,
  );

  /// تعديلاتٌ لم تُحفظ بعد، مفهرسةً بمعرّف الطالب — تعلو ما يعود من drift.
  final Map<int, RosterEntry> _edits = {};

  bool _saving = false;

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);

    return Scaffold(
      appBar: AppBar(
        title: Text(widget.circle.circleName),
        actions: const [AppSyncButton()],
        bottom: PreferredSize(
          preferredSize: const Size.fromHeight(40),
          child: _DateBar(date: _date, onPick: _pickDate),
        ),
      ),
      body: Column(
        children: [
          Expanded(
            child: StreamBuilder<SessionView>(
              stream: deps.repository.watchSession(
                circle: widget.circle,
                date: _date,
                graceMinutes: deps.session.graceMinutes,
              ),
              builder: (context, snapshot) {
                if (!snapshot.hasData) {
                  return const Center(child: CircularProgressIndicator());
                }

                return _body(context, snapshot.data!);
              },
            ),
          ),
        ],
      ),
    );
  }

  Widget _body(BuildContext context, SessionView session) {
    // الأستاذُ لا يملك `attendance.amend` في البذرة، فالمكتملةُ لا تُحرَّر من جهازه.
    // والحكمُ يُقرأ من اللقطة لا يُفترض في الشيفرة: هو نفسُه الذي يطبّقه الخادم في
    // `SyncPush::assertPermitted`، فما يُصفّ هنا لا يُرفض بعد ساعات (م.6.4).
    final editable = session.editableBy(
      canAmend: AppScope.of(context).session.snapshot?.can('attendance.amend') ??
          false,
    );

    if (session.roster.isEmpty) {
      return const EmptyState(
        message: 'لا طلاب مسجَّلون في هذه الحلقة بهذا التاريخ.',
        icon: NzIcons.students,
      );
    }

    final roster = [
      for (final entry in session.roster) _edits[entry.studentId] ?? entry,
    ];

    final dirty = _edits.isNotEmpty;

    return Column(
      children: [
        _Summary(roster: roster),
        if (!editable) _LockedBanner(status: session.status!),
        Expanded(
          // بطاقةٌ لكل طالب، وفي شبكةٍ من عمودين حين يتّسع العرض (لوحيٌّ أو هاتفٌ بالعرض).
          child: LayoutBuilder(
            builder: (context, constraints) {
              final columns = constraints.maxWidth >= 720 ? 2 : 1;
              final width = (constraints.maxWidth - 24 - (columns - 1) * 8) / columns;

              return SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(12, 0, 12, 16),
                child: Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    for (final entry in roster)
                      SizedBox(
                        width: width,
                        child: _StudentTile(
                          entry: entry,
                          editable: editable,
                          onStatus: (status) => _setStatus(session, entry, status, editable),
                          onOpenRecitation: () => _openRecitation(session, entry, null),
                          onOpenPoints: () => _openPoints(session, entry, null),
                          onNote: () => _editNote(entry),
                          onProfile: () => _openProfile(entry),
                          onLateMinutes: () => _editLateMinutes(entry),
                          onRecitation: (recitation) => _openRecitation(session, entry, recitation),
                          onDeleteRecitation: (recitation) => _deleteRecitation(session, entry, recitation),
                          onPoint: (award) => _openPoints(session, entry, award),
                          onDeletePoint: (award) => _deletePoints(session, entry, award),
                        ),
                      ),
                  ],
                ),
              );
            },
          ),
        ),
        if (editable)
          SafeArea(
            top: false,
            child: Padding(
              padding: const EdgeInsets.all(12),
              // الزرّان بارتفاعٍ واحد وتسميةٍ في سطرٍ واحد مهما كان خطُّ الجهاز: الطويلةُ
              // تُصغَّر لتسع زرَّها (FittedBox) بدل أن تلتفّ فيطول زرُّها عن جاره.
              child: IntrinsicHeight(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 8,
                  children: [
                    Expanded(
                      flex: 3,
                      child: FilledButton.icon(
                        onPressed: _saving || !(dirty || !session.exists)
                            ? null
                            : () => _save(session),
                        icon: const NzIcon(NzIcons.save),
                        // «فتح الجلسة» و«حفظ» فعلٌ واحد: الفتحُ يصفّ
                        // attendance.session.open وحدها، والحفظ يُتبعها
                        // attendance.take بنفس الطابور وبنفس الترتيب.
                        label: _OneLine(
                          session.exists
                              ? 'حفظ التفقّد'
                              : 'فتح الجلسة وحفظ التفقّد',
                        ),
                      ),
                    ),
                    // 🔴 `Expanded` لا زرٌّ عارٍ: ثيمُ الهاتف يعطي كلَّ زرٍّ
                    // `minimumSize: Size.fromHeight(52)` — أي عرضاً **لا نهائياً**
                    // مقصوداً به «بعرض الشاشة» يكسر الصفّ (م.6.4). ونسبةٌ ثابتة لا عرضُ
                    // التسمية: بخطٍّ مكبَّر تطلب «إقفال» أكثرَ من نصف الصفّ.
                    Expanded(
                      flex: 2,
                      child: OutlinedButton.icon(
                        onPressed: _saving
                            ? null
                            : () => _confirmComplete(session),
                        icon: const NzIcon(NzIcons.lockClosed),
                        label: const _OneLine('إقفال'),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
      ],
    );
  }

  Future<void> _confirmComplete(SessionView session) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('إقفال الجلسة'),
        // تحذيرٌ صريح: الأستاذ لا يملك attendance.amend، فالإقفال بابٌ لا يفتحه
        // إلا المشرف (SYNC-PROTOCOL §6).
        content: const Text(
          'بعد الإقفال لن تستطيع تعديل هذا التفقّد من التطبيق — التصحيح يحتاج صلاحية المشرف.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: const Text('إلغاء'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('إقفال'),
          ),
        ],
      ),
    );

    if ((confirmed ?? false) && mounted) {
      await _save(session, andComplete: true);
    }
  }

  /// ضغطةٌ على حالة: تُثبّت زمن الحدث فوراً وتحسب الدقائق محلياً إن كانت «متأخر».
  void _setStatus(
    SessionView session,
    RosterEntry entry,
    AttendanceStatus status,
    bool editable,
  ) {
    if (!editable) {
      return;
    }

    if (status.isAbsence && entry.presenceRecords.isNotEmpty) {
      _explainAbsence(entry);
      return;
    }

    final now = DateTime.now();
    final computed = status == AttendanceStatus.late
        ? LateMinutes.afterGrace(
            LateMinutes.forSession(
              // بدايةُ دوام ذلك اليوم: ساعةٌ ثابتة أو صلاةٌ بإزاحة.
              shiftStartsAt: widget.circle.shiftStartsOn(session.date),
              sessionDate: session.date,
              recordedAt: now,
            ),
            AppScope.of(context).session.graceMinutes,
          )
        : null;

    setState(() {
      _edits[entry.studentId] = entry.copyWith(
        status: status,
        origin: AttendanceOrigin.pending,
        // `recordedAt` زمنُ الضغط لا زمنُ الحفظ ولا زمنُ الإرسال — هو مفتاح حسم
        // التعارض على الخادم (SYNC-PROTOCOL §5).
        recordedAt: now,
        clearLateMinutes: true,
        lateMinutes: computed,
      );
    });
  }

  Future<void> _openProfile(RosterEntry entry) => Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => StudentProfileScreen(studentId: entry.studentId),
        ),
      );

  /// شاشةُ التسميع واحدة للتسجيل وللتصحيح: [recitation] فارغاً تسجيلٌ جديد،
  /// ومملوءاً تصحيحُ ما سُجّل — والمعرّف هو ما يفرّق بينهما على الخادم.
  Future<void> _openRecitation(
    SessionView session,
    RosterEntry entry,
    RecitationEntry? recitation,
  ) async {
    if (entry.status.isAbsence) {
      return;
    }

    // التسميع الجديد يُفتح حيث وقف الطالب في آخر تسميعٍ له، لا من أول الجزء.
    final last = recitation == null
        ? await AppScope.of(context).repository.lastRecitationOf(entry.studentId)
        : null;

    if (!mounted) {
      return;
    }

    await Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => RecitationScreen(
          session: session,
          entry: entry,
          recitation: recitation,
          last: last,
        ),
      ),
    );
  }

  Future<void> _openPoints(
    SessionView session,
    RosterEntry entry,
    PointEntry? award,
  ) async {
    if (entry.status.isAbsence) {
      return;
    }

    await Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) =>
            PointsScreen(session: session, entry: entry, award: award),
      ),
    );
  }

  Future<void> _deleteRecitation(
    SessionView session,
    RosterEntry entry,
    RecitationEntry recitation,
  ) async {
    // يُقرآن قبل الحوار: بعده قد يكون السياق زال، وهما لا يتغيّران بانتظاره.
    final deps = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);

    if (!await _confirmDelete('حذف التسميع', recitation.rangeLabel)) {
      return;
    }

    await deps.repository.deleteRecitation(
      session: session,
      studentId: entry.studentId,
      recitation: recitation,
    );

    deps.sync.syncNow();
    messenger.showSnackBar(
      const SnackBar(content: Text('حُذف التسميع وصُفَّ الحذف للمزامنة.')),
    );
  }

  Future<void> _deletePoints(
    SessionView session,
    RosterEntry entry,
    PointEntry award,
  ) async {
    final deps = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);

    if (!await _confirmDelete('حذف النقاط', _pointsLabel(award))) {
      return;
    }

    await deps.repository.deletePoints(
      session: session,
      studentId: entry.studentId,
      award: award,
    );

    deps.sync.syncNow();
    messenger.showSnackBar(
      const SnackBar(content: Text('حُذفت النقاط وصُفَّ الحذف للمزامنة.')),
    );
  }

  /// الحذف على شاشةٍ صغيرة ضغطةٌ واحدة قريبة من غيرها، فيُسأل عنه قبل وقوعه.
  Future<bool> _confirmDelete(String title, String what) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(title),
        content: Text('سيُحذف «$what». لا يمكن التراجع بعد المزامنة.'),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: const Text('إلغاء'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('حذف'),
          ),
        ],
      ),
    );

    return (confirmed ?? false) && mounted;
  }

  Future<void> _editLateMinutes(RosterEntry entry) async {
    final controller = TextEditingController(
      text: entry.lateMinutes?.toString() ?? '',
    );

    final value = await showDialog<int>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('دقائق التأخير'),
        content: TextField(
          controller: controller,
          keyboardType: TextInputType.number,
          autofocus: true,
          decoration: const InputDecoration(
            helperText: 'اتركها فارغة ليحسبها الخادم من بداية الدوام',
            suffixText: 'دقيقة',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(-1),
            child: const Text('احسبها تلقائياً'),
          ),
          FilledButton(
            onPressed: () =>
                Navigator.of(context)
                    .pop(int.tryParse(controller.text.trim()) ?? -1),
            child: const Text('حفظ'),
          ),
        ],
      ),
    );

    controller.dispose();

    if (!mounted || value == null) {
      return;
    }

    setState(() {
      _edits[entry.studentId] = entry.copyWith(
        origin: AttendanceOrigin.pending,
        recordedAt: entry.recordedAt ?? DateTime.now(),
        clearLateMinutes: true,
        // `-1` علامةُ «اتركه للخادم»: التصحيح اليدوي وحده يُرسَل، فالقيمة المرسَلة
        // تغلب المحسوبة دائماً (API.md §6).
        lateMinutes: value < 0 ? null : value,
        lateMinutesOverride: value < 0 ? null : value,
      );
    });
  }

  Future<void> _editNote(RosterEntry entry) async {
    if (entry.status.isAbsence) {
      return;
    }

    final result = await showDialog<(String, NotePolarity?)>(
      context: context,
      builder: (context) => NoteDialog(
        title: 'ملاحظة على ${entry.fullName}',
        note: entry.note ?? '',
        polarity: entry.notePolarity,
      ),
    );

    if (!mounted || result == null) {
      return;
    }

    final (value, polarity) = result;

    setState(() {
      _edits[entry.studentId] = entry.copyWith(
        origin: AttendanceOrigin.pending,
        recordedAt: entry.recordedAt ?? DateTime.now(),
        note: value.isEmpty ? null : value,
        clearNote: value.isEmpty,
        notePolarity: polarity,
        clearNotePolarity: polarity == null,
      );
    });
  }

  /// لماذا لا يُعلَّم غائباً: ما سُجّل له في الجلسة يشهد بحضوره، فيُحذف أولاً.
  void _explainAbsence(RosterEntry entry) {
    showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('لا يُسجَّل غائباً'),
        content: Text(
          'سُجّل لـ${entry.fullName} في هذه الجلسة: '
          '${entry.presenceRecords.join('، ')}.\n'
          'الغائبُ لا ملاحظةَ له ولا نقاطَ ولا تسميع — احذفها أولاً ثم غيّر حالته.',
        ),
        actions: [
          FilledButton(
            onPressed: () => Navigator.of(context).pop(),
            child: const Text('حسناً'),
          ),
        ],
      ),
    );
  }

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _date,
      firstDate: DateTime.now().subtract(const Duration(days: 365)),
      lastDate: DateTime.now(),
      locale: const Locale('ar'),
    );

    if (picked == null) {
      return;
    }

    setState(() {
      _date = DateTime(picked.year, picked.month, picked.day);
      // تعديلاتُ يومٍ لا تُنقل إلى يومٍ آخر.
      _edits.clear();
    });
  }

  Future<void> _save(SessionView session, {bool andComplete = false}) async {
    if (_saving) {
      return;
    }

    setState(() => _saving = true);
    final deps = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);

    try {
      final roster = [
        for (final entry in session.roster) _edits[entry.studentId] ?? entry,
      ];

      await deps.repository.saveAttendance(session: session, entries: roster);

      if (andComplete) {
        // تُقرأ الجلسة من جديد: الحفظ قد يكون هو ما أنشأ صفَّ المسودّة المحلية،
        // فالمعرّف الذي تُقفل به لم يكن موجوداً قبل السطر السابق.
        final refreshed = await deps.repository.loadSession(
          circle: widget.circle,
          date: _date,
          graceMinutes: deps.session.graceMinutes,
        );
        await deps.repository.completeSession(refreshed);
      }

      _edits.clear();
      unawaitedSync(deps);

      messenger.showSnackBar(
        SnackBar(
          content: Text(
            andComplete
                ? 'أُقفلت الجلسة وصُفَّت للمزامنة.'
                : 'حُفظ التفقّد محلياً وصُفَّ للمزامنة.',
          ),
        ),
      );
    } finally {
      if (mounted) {
        setState(() => _saving = false);
      }
    }
  }

  /// المزامنة محاولةٌ لا شرط: الحفظ تمّ في drift قبلها، وفشلُها لا يلغيه.
  void unawaitedSync(AppDependencies deps) {
    deps.sync.syncNow();
  }

  /// `+2 مشاركة` أو `-1.5 سلوك` — الإشارة جزءٌ من المعنى، فالخصم يُقرأ خصماً.
  static String _pointsLabel(PointEntry award) {
    final value = award.points == award.points.roundToDouble()
        ? '${award.points.round()}'
        : '${award.points}';

    return '${award.points > 0 ? '+' : ''}$value '
        '${pointsReasonLabels[award.reason] ?? ''}'.trim();
  }

}

/// تسميةُ زرٍّ في سطرٍ واحد، تُصغَّر حتى تسعه ولا تُقصّ.
class _OneLine extends StatelessWidget {
  const _OneLine(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => FittedBox(
        fit: BoxFit.scaleDown,
        child: Text(text, maxLines: 1, softWrap: false),
      );
}

class _DateBar extends StatelessWidget {
  const _DateBar({required this.date, required this.onPick});

  final DateTime date;
  final VoidCallback onPick;

  @override
  Widget build(BuildContext context) {
    // AppBar.bottom لا يورّث foregroundColor إلى أبنائه كما يفعل مع العنوان، فيقرؤه
    // هذا الشريط بنفسه — وإلا خرج نصُّه بلون النصّ العادي فوق ترويسةٍ ملوّنة.
    final onHeader =
        AppBarTheme.of(context).foregroundColor ??
        Theme.of(context).colorScheme.onSurface;

    return InkWell(
      onTap: onPick,
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 8),
        child: IconTheme(
          data: IconThemeData(color: onHeader),
          child: DefaultTextStyle.merge(
            style: TextStyle(color: onHeader),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                const NzIcon(NzIcons.calendar, size: 18),
                const SizedBox(width: 8),
                Text(DateFormat('yyyy-MM-dd').format(date)),
                const SizedBox(width: 4),
                const NzIcon(NzIcons.chevronDown, size: 18),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _Summary extends StatelessWidget {
  const _Summary({required this.roster});

  final List<RosterEntry> roster;

  @override
  Widget build(BuildContext context) {
    int count(AttendanceStatus status) =>
        roster.where((entry) => entry.status == status).length;

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
      child: Row(
        spacing: 8,
        children: [
          Expanded(
            child: StatCard(
              value: '${count(AttendanceStatus.present)}',
              label: 'حاضر',
            ),
          ),
          Expanded(
            // الغائبُ بعذرٍ مقبول غائبٌ هنا أيضاً: الأستاذُ لا يعلّمه، يأتي من عذرٍ قبلته الإدارة.
            child: StatCard(
              value: '${count(AttendanceStatus.absent) + count(AttendanceStatus.excused)}',
              label: 'غائب',
            ),
          ),
          Expanded(
            child: StatCard(
              value: '${count(AttendanceStatus.late)}',
              label: 'متأخر',
            ),
          ),
        ],
      ),
    );
  }
}

class _LockedBanner extends StatelessWidget {
  const _LockedBanner({required this.status});

  final String status;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Container(
      width: double.infinity,
      color: theme.colorScheme.secondary.withValues(alpha: 0.18),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      child: Text(
        status == 'locked'
            ? 'الجلسة مقفلة — التصحيح من صلاحية المشرف.'
            : 'الجلسة مكتملة — تصحيحُها يحتاج صلاحية المشرف.',
        style: theme.textTheme.bodySmall,
      ),
    );
  }
}

/// بطاقةُ الطالب: اسمُه وبجانبه أبوابُه (تسميع · نقاط · ملاحظة · ملفّه)، ثم حالتُه بضغطة —
/// حاضر · غائب · متأخر — ودقائقُ التأخّر ظاهرةٌ تُصحَّح بنقرة.
///
/// «غائب بعذر» ليس خياراً هنا: يصل من عذرٍ قبلته الإدارة، فيُعرض ولا يُختار.
class _StudentTile extends StatelessWidget {
  const _StudentTile({
    required this.entry,
    required this.editable,
    required this.onStatus,
    required this.onOpenRecitation,
    required this.onOpenPoints,
    required this.onNote,
    required this.onProfile,
    required this.onLateMinutes,
    required this.onRecitation,
    required this.onDeleteRecitation,
    required this.onPoint,
    required this.onDeletePoint,
  });

  final RosterEntry entry;
  final bool editable;
  final ValueChanged<AttendanceStatus> onStatus;
  final VoidCallback onOpenRecitation;
  final VoidCallback onOpenPoints;
  final VoidCallback onNote;
  final VoidCallback onProfile;
  final VoidCallback onLateMinutes;
  final ValueChanged<RecitationEntry> onRecitation;
  final ValueChanged<RecitationEntry> onDeleteRecitation;
  final ValueChanged<PointEntry> onPoint;
  final ValueChanged<PointEntry> onDeletePoint;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final c = context.nz;
    // الغائبُ لم يحضر: لا تسميعَ له في الجلسة ولا نقاطَ ولا ملاحظةَ سلوك.
    final absent = entry.status.isAbsence;
    final noteColor = switch (entry.notePolarity) {
      NotePolarity.positive => c.success,
      NotePolarity.negative => c.danger,
      null => null,
    };

    Widget door(String icon, String tooltip, VoidCallback? onPressed, {Color? color}) => IconButton(
          tooltip: tooltip,
          visualDensity: VisualDensity.compact,
          icon: NzIcon(icon, size: 20, color: onPressed == null ? null : color),
          onPressed: onPressed,
        );

    return Card(
      margin: EdgeInsets.zero,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 6, 6, 10),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            // الاسمُ وبجانبه الأبوابُ ما دام يسعه سطرٌ؛ فإن لم يسعه (خطٌّ مكبَّر أو اسمٌ طويل)
            // أخذ سطرَه كاملاً ونزلت الأبوابُ تحته — بدل أن يلتفّ الاسمُ في زاويةٍ ضيّقة.
            LayoutBuilder(
              builder: (context, constraints) {
                final pending = entry.origin == AttendanceOrigin.pending;
                final name = Row(
                  spacing: 6,
                  children: [
                    StudentAvatar(photoPath: entry.photoPath, size: 36),
                    Flexible(
                      child: Text(entry.fullName, style: theme.textTheme.titleSmall),
                    ),
                    if (pending)
                      const NzIcon(NzIcons.clock, size: 14, semanticLabel: 'بانتظار المزامنة'),
                  ],
                );
                final doors = [
                  door(NzIcons.mushaf, 'تسميع', absent ? null : onOpenRecitation),
                  door(NzIcons.star, 'نقاط', absent ? null : onOpenPoints),
                  door(
                    NzIcons.note,
                    entry.note == null ? 'ملاحظة' : 'تعديل الملاحظة',
                    absent || !editable ? null : onNote,
                    color: noteColor,
                  ),
                  door(NzIcons.user, 'ملف الطالب', onProfile),
                ];

                final nameRoom = constraints.maxWidth -
                    36 - 6 - (pending ? 14 + 6 : 0) - doors.length * _doorWidth;

                if (_fitsOneLine(context, entry.fullName, theme.textTheme.titleSmall, nameRoom)) {
                  return Row(children: [Expanded(child: name), ...doors]);
                }

                return Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Padding(padding: const EdgeInsets.only(top: 4), child: name),
                    Row(mainAxisAlignment: MainAxisAlignment.end, children: doors),
                  ],
                );
              },
            ),
            const SizedBox(height: 6),
            Padding(
              padding: const EdgeInsetsDirectional.only(end: 6),
              child: SegmentedButton<AttendanceStatus>(
                showSelectedIcon: false,
                emptySelectionAllowed: true,
                segments: const [
                  ButtonSegment(value: AttendanceStatus.present, label: Text('حاضر')),
                  ButtonSegment(value: AttendanceStatus.absent, label: Text('غائب')),
                  ButtonSegment(value: AttendanceStatus.late, label: Text('متأخر')),
                ],
                selected: {
                  if (entry.status != AttendanceStatus.excused) entry.status,
                },
                onSelectionChanged: editable
                    ? (values) {
                        if (values.isNotEmpty) {
                          onStatus(values.first);
                        }
                      }
                    : null,
              ),
            ),
            if (entry.status == AttendanceStatus.excused)
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Text(
                  'غائب بعذرٍ قبلته الإدارة',
                  style: theme.textTheme.bodySmall?.copyWith(color: c.inkMuted),
                ),
              ),
            if (entry.status == AttendanceStatus.late)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: TextButton.icon(
                  onPressed: editable ? onLateMinutes : null,
                  icon: const NzIcon(NzIcons.clock, size: 16),
                  label: Text(
                    entry.lateMinutes == null
                        ? 'دقائق التأخّر: تُحسب عند المزامنة — اضغط لإدخالها'
                        : entry.lateMinutesOverride == null
                            ? 'تأخّر ${entry.lateMinutes} دقيقة (محسوبة) — اضغط للتعديل'
                            : 'تأخّر ${entry.lateMinutes} دقيقة (مُدخَلة يدوياً) — اضغط للتعديل',
                  ),
                ),
              ),
            if (entry.note != null)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text(
                  '${noteKindLabel(entry.notePolarity)}: ${entry.note}',
                  style: theme.textTheme.bodySmall?.copyWith(color: noteColor),
                ),
              ),
            // ما سُجّل للطالب في هذه الجلسة، معروضاً تحت اسمه: الأستاذ يرى أثر ما
            // أدخله قبل أن يُزامَن، وينقر عليه فيصحّحه بدل أن يحذفه ويعيده.
            if (entry.recitations.isNotEmpty || entry.points.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: Wrap(
                  spacing: 6,
                  runSpacing: 6,
                  children: [
                    for (final recitation in entry.recitations)
                      _RecordChip(
                        label: _recitationLabel(recitation),
                        pending: recitation.pending,
                        // تسميعُ الحديث والمتون لا يمسّه إلا من أُذن له بقسمه.
                        editable: editable && _mayTouch(context, recitation),
                        // ما بقي لغائبٍ يُحذف ولا يُصحَّح: الخادمُ يرفض تصحيحَه.
                        correctable: !absent,
                        onTap: () => onRecitation(recitation),
                        onDelete: () => onDeleteRecitation(recitation),
                      ),
                    for (final award in entry.points)
                      _RecordChip(
                        label: _awardLabel(award),
                        pending: award.pending,
                        editable: editable,
                        correctable: !absent,
                        color: award.points < 0 ? theme.colorScheme.error : null,
                        onTap: () => onPoint(award),
                        onDelete: () => onDeletePoint(award),
                      ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }

  /// عرضُ زرّ الباب: `IconButton` بكثافةٍ مضغوطة (48 − 8).
  static const double _doorWidth = 40;

  /// هل يسع الاسمَ سطرٌ واحدٌ في [room] بخطّ الجهاز الحاليّ؟
  static bool _fitsOneLine(BuildContext context, String text, TextStyle? style, double room) {
    if (room <= 0) {
      return false;
    }

    final painter = TextPainter(
      text: TextSpan(text: text, style: style),
      textDirection: Directionality.of(context),
      textScaler: MediaQuery.textScalerOf(context),
      maxLines: 1,
    )..layout(maxWidth: room);
    final fits = !painter.didExceedMaxLines;
    painter.dispose();

    return fits;
  }

  static bool _mayTouch(BuildContext context, RecitationEntry recitation) {
    final permission = recitation.category.permission;

    return permission == null || AppScope.of(context).session.can(permission);
  }

  /// «الملك 1–30 · ممتاز · 20.67 نقطة» — والنقاط تُترك لمسودّةٍ لم يحسبها الخادم بعد.
  static String _recitationLabel(RecitationEntry recitation) {
    final parts = <String>[
      recitation.rangeLabel,
      ?recitationGradeLabels[recitation.grade],
      if (recitation.points != null) '${_number(recitation.points!)} نقطة',
    ];

    return parts.join(' · ');
  }

  static String _awardLabel(PointEntry award) {
    final reason = pointsReasonLabels[award.reason];
    final value = '${award.points > 0 ? '+' : ''}${_number(award.points)}';

    return reason == null ? value : '$value $reason';
  }

  static String _number(double value) =>
      value == value.roundToDouble() ? '${value.round()}' : '$value';
}

/// شارةُ ما سُجّل: نقرةٌ تفتحه للتصحيح، وعلامةٌ تحذفه، وساعةٌ تقول إنه لم يُزامَن.
class _RecordChip extends StatelessWidget {
  const _RecordChip({
    required this.label,
    required this.pending,
    required this.editable,
    required this.onTap,
    required this.onDelete,
    this.correctable = true,
    this.color,
  });

  final String label;
  final bool pending;
  final bool editable;
  final bool correctable;
  final VoidCallback onTap;
  final VoidCallback onDelete;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return InputChip(
      label: Text(label, style: TextStyle(color: color)),
      avatar: pending ? const NzIcon(NzIcons.clock, size: 16) : null,
      visualDensity: VisualDensity.compact,
      labelStyle: theme.textTheme.bodySmall,
      // جلسةٌ مقفلة تُعرَض ولا تُحرَّر: الأستاذ لا يملك attendance.amend، وعمليةٌ
      // مصيرُها الرفض بعد ساعات لا تُصفّ من الأصل.
      onPressed: editable && correctable ? onTap : null,
      onDeleted: editable ? onDelete : null,
      deleteIcon: const NzIcon(NzIcons.close, size: 16),
      tooltip: editable && correctable ? 'اضغط للتعديل' : null,
    );
  }
}
