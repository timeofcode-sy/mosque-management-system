import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';

/// سبرٌ جديد من برنامج الإدارة — ما يفعله الأستاذُ من تبويب «الاختبارات» في تطبيقه.
///
/// [student] يثبّت الطالب (من ملفّه)، وبدونه يُختار من طلاب المعهد في المخزن المحلي.
/// والحفظُ بالشبكة (`POST /admin/exams`)، ويعود بـ`true` إن حُفظ.
Future<bool> showExamDialog(BuildContext context, {({String uuid, String name})? student}) async {
  final saved = await showDialog<bool>(
    context: context,
    builder: (context) => _ExamDialog(student: student),
  );

  return saved ?? false;
}

/// من يملك الإجراء: صلاحيةُ الإنجاز ومعها إذنُ الاختبار — كحارس النقطة.
bool canRecordExams(BuildContext context) {
  final session = AppScope.of(context).session;

  return session.can('progress.manage') && session.can('exams.conduct');
}

class _ExamDialog extends StatefulWidget {
  const _ExamDialog({this.student});

  final ({String uuid, String name})? student;

  @override
  State<_ExamDialog> createState() => _ExamDialogState();
}

class _ExamDialogState extends State<_ExamDialog> {
  final _score = TextEditingController();
  final _notes = TextEditingController();
  Future<List<StudentListEntry>>? _students;
  String? _studentUuid;
  int? _juz;
  DateTime _date = DateTime.now();
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _studentUuid = widget.student?.uuid;
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();

    if (widget.student == null) {
      // طالبٌ لم يصل الخادمَ بعد لا يُسبر: النقطةُ لا تجده.
      _students ??= AppScope.of(context).students.loadStudents().then(
            (rows) => [for (final row in rows) if (!row.pending) row]
              ..sort((a, b) => a.fullName.compareTo(b.fullName)),
          );
    }
  }

  @override
  void dispose() {
    _score.dispose();
    _notes.dispose();
    super.dispose();
  }

  int? get _scoreValue {
    final value = int.tryParse(_score.text.trim());

    return value == null || value < 0 || value > 100 ? null : value;
  }

  Future<void> _save() async {
    final studentUuid = _studentUuid;
    final juz = _juz;
    final score = _scoreValue;

    if (studentUuid == null || juz == null || score == null) {
      return;
    }

    setState(() {
      _saving = true;
      _error = null;
    });

    try {
      await AppScope.of(context).content.recordExam(
            studentUuid: studentUuid,
            juz: juz,
            score: score,
            examinedOn: _date,
            notes: _notes.text,
          );

      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('سُجّل سبرُ الجزء $juz بعلامة $score.')),
        );
        Navigator.of(context).pop(true);
      }
    } on Object catch (error) {
      setState(() => _error = messageFor(error));
    } finally {
      if (mounted) {
        setState(() => _saving = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final ready = _studentUuid != null && _juz != null && _scoreValue != null && !_saving;

    return AlertDialog(
      title: Text(widget.student == null ? 'سبرٌ جديد' : 'سبرٌ جديد · ${widget.student!.name}'),
      content: SizedBox(
        width: 440,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              if (widget.student == null)
                FutureBuilder<List<StudentListEntry>>(
                  future: _students,
                  builder: (context, snapshot) {
                    if (!snapshot.hasData) {
                      return const LinearProgressIndicator();
                    }

                    return DropdownMenu<String>(
                      key: const ValueKey('exam-student'),
                      expandedInsets: EdgeInsets.zero,
                      enableFilter: true,
                      requestFocusOnTap: true,
                      label: const Text('الطالب'),
                      hintText: 'اختر الطالب أو ابحث باسمه',
                      dropdownMenuEntries: [
                        for (final student in snapshot.data!)
                          DropdownMenuEntry(
                            value: student.uuid,
                            label: student.fullName,
                            labelWidget: Text(
                              student.circleName == null
                                  ? student.fullName
                                  : '${student.fullName} · ${student.circleName}',
                            ),
                          ),
                      ],
                      onSelected: (uuid) => setState(() => _studentUuid = uuid),
                    );
                  },
                ),
              Row(
                spacing: 12,
                children: [
                  Expanded(
                    child: DropdownButtonFormField<int>(
                      initialValue: _juz,
                      isExpanded: true,
                      hint: const Text('اختر الجزء'),
                      decoration: const InputDecoration(labelText: 'الجزء', border: OutlineInputBorder()),
                      items: [
                        for (var juz = 1; juz <= 30; juz++)
                          DropdownMenuItem(value: juz, child: Text('الجزء $juz')),
                      ],
                      onChanged: (value) => setState(() => _juz = value),
                    ),
                  ),
                  Expanded(
                    child: TextField(
                      key: const ValueKey('exam-score'),
                      controller: _score,
                      keyboardType: TextInputType.number,
                      onChanged: (_) => setState(() {}),
                      decoration: InputDecoration(
                        labelText: 'العلامة من 100',
                        border: const OutlineInputBorder(),
                        errorText: _score.text.isNotEmpty && _scoreValue == null ? 'بين 0 و100' : null,
                      ),
                    ),
                  ),
                ],
              ),
              OutlinedButton.icon(
                onPressed: () async {
                  final picked = await showDatePicker(
                    context: context,
                    initialDate: _date,
                    firstDate: DateTime.now().subtract(const Duration(days: 365)),
                    lastDate: DateTime.now(),
                    locale: const Locale('ar'),
                  );

                  if (picked != null) {
                    setState(() => _date = picked);
                  }
                },
                icon: const NzIcon(NzIcons.calendar, size: 18),
                label: Text('تاريخ السبر: ${DateFormat('yyyy-MM-dd').format(_date)}'),
              ),
              TextField(
                controller: _notes,
                maxLines: 2,
                decoration: const InputDecoration(labelText: 'ملاحظات (اختياري)', border: OutlineInputBorder()),
              ),
              if (_error != null) Text(_error!, style: TextStyle(color: context.nz.danger)),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: _saving ? null : () => Navigator.of(context).pop(false),
          child: const Text('إلغاء'),
        ),
        FilledButton(
          key: const ValueKey('save-exam'),
          onPressed: ready ? _save : null,
          child: _saving
              ? const SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2))
              : const Text('حفظ السبر'),
        ),
      ],
    );
  }
}
