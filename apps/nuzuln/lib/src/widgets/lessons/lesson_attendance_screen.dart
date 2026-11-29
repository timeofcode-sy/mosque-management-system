import 'dart:async';

import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import 'student_qr_scanner.dart';

/// ✅ م.12.4 — تسجيلُ حضور موعدٍ من مواعيد درسٍ جماعي، للإدارة وللأستاذ المأذون له، دون اتصال.
///
/// ثلاثُ طرق إلى الطالب:
/// - **المسح:** زرُّ «مسح البطاقات» يفتح الكاميرا (أندرويد)، فيُسجَّل كلُّ من تُمسح بطاقتُه.
/// - **البحث:** حقلٌ يُكتب فيه الاسمُ أو رقمُ المعرّف — ويكتب فيه قارئُ الباركود (USB) رمزَ البطاقة ثم Enter.
/// - **القائمة:** جمهورُ الموعد مجمّعاً بالحلقات، يُبدَّل حالُ كلٍّ منهم بنقرة.
///
/// و«إنهاء الدرس» يكتب الغيابَ لمن لم يُسجَّل من الجمهور.
class LessonAttendanceScreen extends StatefulWidget {
  const LessonAttendanceScreen({
    super.key,
    required this.repository,
    required this.lesson,
    required this.date,
    required this.graceMinutes,
  });

  final LessonRepository repository;
  final LessonView lesson;
  final DateTime date;
  final int graceMinutes;

  @override
  State<LessonAttendanceScreen> createState() => _LessonAttendanceScreenState();
}

class _LessonAttendanceScreenState extends State<LessonAttendanceScreen> {
  final _search = TextEditingController();
  final _focus = FocusNode();
  StreamSubscription<LessonSessionView>? _subscription;

  LessonSessionView? _latest;
  List<LessonStudentHit> _hits = const [];
  int _query = 0;

  LessonRepository get _repository => widget.repository;

  @override
  void initState() {
    super.initState();
    // مشتركٌ واحد يقود الشاشةَ كلَّها (العنوانُ والقائمة): التيّارُ لا يقبل مستمعَين.
    _subscription = widget.repository.watchSession(widget.lesson, widget.date).listen((session) {
      if (mounted) setState(() => _latest = session);
    });
  }

  @override
  void dispose() {
    _subscription?.cancel();
    _search.dispose();
    _focus.dispose();
    super.dispose();
  }

  Future<void> _onChanged(String text) async {
    final ticket = ++_query;
    final hits = parseStudentQr(text) != null ? const <LessonStudentHit>[] : await _repository.search(text);

    if (mounted && ticket == _query) {
      setState(() => _hits = hits);
    }
  }

  /// Enter: رمزُ بطاقةٍ أو رقمُ معرّفٍ تامّ يُسجَّل مباشرة، وإلا فالنتيجةُ الوحيدة.
  Future<void> _onSubmitted(String text) async {
    final input = text.trim();

    if (input.isEmpty) {
      return;
    }

    final student = await _repository.studentByCode(input);

    if (student != null) {
      await _record(student.id, parseStudentQr(input) != null ? 'scan' : 'search');
    } else if (parseStudentQr(input) != null) {
      _toast('بطاقةٌ ليست لطالبٍ في هذا المعهد، أو لم تُزامَن بعد.', ok: false);
    } else if (_hits.length == 1) {
      await _record(_hits.single.studentId, 'search');
    }

    _focus.requestFocus();
  }

  Future<ScanFeedback> _onScan(String code) async {
    final student = await _repository.studentByCode(code);

    if (student == null) {
      return const ScanFeedback(title: 'بطاقةٌ غير معروفة', detail: 'ليست لطالبٍ في هذا المعهد، أو لم تُزامَن بعد.', ok: false);
    }

    final session = await _repository.loadSession(widget.lesson, widget.date);
    final result = await _repository.record(
      session: session,
      studentId: student.id,
      method: 'scan',
      graceMinutes: widget.graceMinutes,
    );

    if (result == null) {
      return const ScanFeedback(title: 'الموعدُ مقفل', ok: false);
    }

    return ScanFeedback(title: result.fullName, detail: _describe(result));
  }

  Future<void> _record(int studentId, String method) async {
    final session = _latest ?? await _repository.loadSession(widget.lesson, widget.date);
    final result = await _repository.record(
      session: session,
      studentId: studentId,
      method: method,
      graceMinutes: widget.graceMinutes,
    );

    _search.clear();
    setState(() => _hits = const []);

    if (result == null) {
      _toast('الموعدُ مقفل.', ok: false);
    } else {
      _toast('${result.fullName}: ${_describe(result)}');
    }
  }

  Future<void> _setStatus(LessonSessionView session, LessonRosterEntry entry, AttendanceStatus status) =>
      _repository.setStatus(session: session, studentId: entry.studentId, status: status);

  Future<void> _complete(LessonSessionView session) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('إنهاءُ الدرس؟'),
        content: Text('يُسجَّل الغيابُ لـ${session.unrecorded} لم يُسجَّلوا من جمهور الدرس، ويبقى تصحيحُ أيّ حالٍ ممكناً بعده.'),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('إلغاء')),
          FilledButton(onPressed: () => Navigator.of(context).pop(true), child: const Text('إنهاء')),
        ],
      ),
    );

    if (confirmed == true) {
      await _repository.complete(session);
      _toast('أُنهي الدرس — وسيُرسَل مع المزامنة.');
    }
  }

  String _describe(LessonRecordResult result) {
    final status = result.status == AttendanceStatus.late ? 'متأخّر ${result.lateMinutes ?? 0} د' : 'حاضر';

    if (result.repeated) {
      return 'مسجَّلٌ من قبل ($status)';
    }

    return result.guest ? '$status · ضيف' : status;
  }

  void _toast(String text, {bool ok = true}) {
    if (!mounted) {
      return;
    }

    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(
        content: Text(text),
        backgroundColor: ok ? null : context.nz.danger,
        duration: const Duration(seconds: 2),
      ));
  }

  @override
  Widget build(BuildContext context) {
    final lesson = widget.lesson;

    return Scaffold(
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(lesson.title),
            Text(
              '${formatLongDate(widget.date)}${lesson.startTime == null ? '' : ' · ${lesson.startTime}'}',
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ],
        ),
        actions: [
          if (_latest case final session? when !session.locked)
            Padding(
              padding: const EdgeInsetsDirectional.only(end: 8),
              child: TextButton.icon(
                key: const ValueKey('complete-lesson'),
                onPressed: () => _complete(session),
                icon: const NzIcon(NzIcons.check, size: 18),
                label: const Text('إنهاء الدرس'),
              ),
            ),
        ],
      ),
      body: Builder(
        builder: (context) {
          final session = _latest;

          if (session == null) {
            return const Center(child: CircularProgressIndicator());
          }

          return ListView(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
            children: [
              _Counts(session: session),
              const SizedBox(height: 12),
              if (session.locked)
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: Text('الموعدُ مقفل — لا تعديل.', style: TextStyle(color: context.nz.danger)),
                ),
              if (canScanWithCamera && !session.locked) ...[
                FilledButton.icon(
                  key: const ValueKey('scan-cards'),
                  style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(52)),
                  onPressed: () => StudentQrScanner.open(context, title: lesson.title, onCode: _onScan),
                  icon: const NzIcon(NzIcons.qrCode, size: 22),
                  label: const Text('مسح البطاقات'),
                ),
                const SizedBox(height: 12),
              ],
              TextField(
                key: const ValueKey('lesson-search'),
                controller: _search,
                focusNode: _focus,
                autofocus: !canScanWithCamera,
                enabled: !session.locked,
                onChanged: _onChanged,
                onSubmitted: _onSubmitted,
                textInputAction: TextInputAction.done,
                decoration: InputDecoration(
                  labelText: 'تسجيل طالب',
                  hintText: canScanWithCamera ? 'الاسم أو رقم المعرّف' : 'الاسم أو رقم المعرّف، أو امسح البطاقة بقارئ الباركود',
                  prefixIcon: const Padding(padding: EdgeInsets.all(12), child: NzIcon(NzIcons.search, size: 20)),
                  border: const OutlineInputBorder(),
                ),
              ),
              if (_hits.isNotEmpty)
                Card(
                  margin: const EdgeInsets.only(top: 4),
                  child: Column(
                    children: [
                      for (final hit in _hits)
                        ListTile(
                          dense: true,
                          leading: const NzIcon(NzIcons.userPlus, size: 20),
                          title: Text(hit.fullName),
                          subtitle: Text([?hit.circleName, ?hit.registrationNo].join(' · ')),
                          trailing: switch (session.entryFor(hit.studentId)) {
                            null => const NzTag('ضيف'),
                            LessonRosterEntry(status: null) => null,
                            _ => const NzTag('مسجَّل', bronze: true),
                          },
                          onTap: () => _record(hit.studentId, 'search'),
                        ),
                    ],
                  ),
                ),
              const SizedBox(height: 16),
              for (final group in _groups(session.entries).entries) ...[
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 8),
                  child: Text(
                    '${group.key} (${group.value.length})',
                    style: Theme.of(context).textTheme.titleSmall?.copyWith(color: context.nz.inkMuted),
                  ),
                ),
                for (final entry in group.value)
                  _RosterRow(
                    key: ValueKey('lesson-row-${entry.studentId}'),
                    entry: entry,
                    enabled: !session.locked,
                    onStatus: (status) => _setStatus(session, entry, status),
                  ),
              ],
              if (session.entries.isEmpty)
                Padding(
                  padding: const EdgeInsets.all(24),
                  child: Text('لا طلاب في جمهور هذا الدرس في هذا اليوم.', textAlign: TextAlign.center, style: TextStyle(color: context.nz.inkMuted)),
                ),
            ],
          );
        },
      ),
    );
  }

  static Map<String, List<LessonRosterEntry>> _groups(List<LessonRosterEntry> entries) {
    final groups = <String, List<LessonRosterEntry>>{};

    for (final entry in entries) {
      groups.putIfAbsent(entry.guest ? 'ضيوف' : (entry.circleName ?? 'بلا حلقة'), () => []).add(entry);
    }

    return groups;
  }
}

class _Counts extends StatelessWidget {
  const _Counts({required this.session});

  final LessonSessionView session;

  @override
  Widget build(BuildContext context) {
    final items = [
      ('حاضر', session.count(AttendanceStatus.present), context.nz.success),
      ('متأخر', session.count(AttendanceStatus.late), context.nz.warning),
      ('معذور', session.count(AttendanceStatus.excused), context.nz.inkMuted),
      ('غائب', session.count(AttendanceStatus.absent), context.nz.danger),
      ('لم يُسجَّل', session.unrecorded, context.nz.ink),
    ];

    return Row(
      children: [
        for (final (label, value, color) in items)
          Expanded(
            child: Card(
              margin: const EdgeInsets.symmetric(horizontal: 2),
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: 10),
                child: Column(
                  children: [
                    Text('$value', style: Theme.of(context).textTheme.titleLarge?.copyWith(color: color, fontWeight: FontWeight.w700)),
                    Text(label, style: Theme.of(context).textTheme.bodySmall),
                  ],
                ),
              ),
            ),
          ),
      ],
    );
  }
}

class _RosterRow extends StatelessWidget {
  const _RosterRow({super.key, required this.entry, required this.enabled, required this.onStatus});

  final LessonRosterEntry entry;
  final bool enabled;
  final ValueChanged<AttendanceStatus> onStatus;

  static const _labels = {
    AttendanceStatus.present: 'حاضر',
    AttendanceStatus.late: 'متأخر',
    AttendanceStatus.excused: 'معذور',
    AttendanceStatus.absent: 'غائب',
  };

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: const EdgeInsets.only(bottom: 6),
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Expanded(child: Text(entry.fullName, style: const TextStyle(fontWeight: FontWeight.w600))),
                if (entry.pending)
                  Padding(
                    padding: const EdgeInsetsDirectional.only(start: 6),
                    child: Tooltip(message: 'بانتظار المزامنة', child: NzIcon(NzIcons.offline, size: 16, color: context.nz.inkMuted)),
                  ),
                if (entry.lateMinutes != null && entry.status == AttendanceStatus.late)
                  Padding(
                    padding: const EdgeInsetsDirectional.only(start: 6),
                    child: Text('${entry.lateMinutes} د', style: TextStyle(color: context.nz.inkMuted)),
                  ),
              ],
            ),
            const SizedBox(height: 6),
            Wrap(
              spacing: 6,
              children: [
                for (final status in _labels.keys)
                  ChoiceChip(
                    label: Text(_labels[status]!),
                    selected: entry.status == status,
                    visualDensity: VisualDensity.compact,
                    onSelected: enabled ? (_) => onStatus(status) : null,
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
