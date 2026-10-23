import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';

/// «الاختبارات»: سبرُ الأجزاء.
///
/// يُختار الطالبُ أوّلاً — من حلقات الأستاذ في المخزن المحلي — فيظهر نموذجُ السبر (الجزء والعلامة
/// والتاريخ) وسجلُّ اختباراته السابقة؛ وبلا طالبٍ يظهر أحدثُ ما سُبر في حلقاته.
/// والحفظُ بالشبكة: العلامةُ تعلّم الجزءَ محفوظاً في ملفّ الطالب فوراً.
class ExamsScreen extends StatefulWidget {
  const ExamsScreen({super.key});

  @override
  State<ExamsScreen> createState() => _ExamsScreenState();
}

class _ExamsScreenState extends State<ExamsScreen> {
  late final TeacherExamsRepository _repository;
  Future<List<ExamStudent>>? _students;
  ExamStudent? _student;

  /// يتبدّل بعد كل حفظ فيُعاد بناءُ السجلّ ويُقرأ من جديد.
  int _generation = 0;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();

    if (_students != null) {
      return;
    }

    final deps = AppScope.of(context);
    _repository = TeacherExamsRepository(
      db: deps.db,
      apiClient: deps.apiClient,
      circles: deps.repository,
    );
    final teacherUuid = deps.session.teacherUuid;
    _students = teacherUuid == null ? Future.value(const []) : _repository.students(teacherUuid);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('الاختبارات')),
      body: FutureBuilder<List<ExamStudent>>(
        future: _students,
        builder: (context, snapshot) {
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }

          final students = snapshot.data!;

          if (students.isEmpty) {
            return const EmptyState(
              message: 'لا طلابَ في حلقاتك بعد.\nزامِن ثم أعد الفتح.',
              icon: NzIcons.students,
            );
          }

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
                child: DropdownMenu<ExamStudent>(
                  key: const ValueKey('exam-student'),
                  expandedInsets: EdgeInsets.zero,
                  enableFilter: true,
                  requestFocusOnTap: true,
                  label: const Text('الطالب'),
                  hintText: 'اختر الطالب أو ابحث باسمه',
                  leadingIcon: const Padding(
                    padding: EdgeInsets.all(12),
                    child: NzIcon(NzIcons.user, size: 20),
                  ),
                  dropdownMenuEntries: [
                    for (final student in students)
                      DropdownMenuEntry(
                        value: student,
                        label: student.name,
                        labelWidget: Text('${student.name} · ${student.circleName}'),
                      ),
                  ],
                  onSelected: (student) => setState(() => _student = student),
                ),
              ),
              // قائمةٌ واحدة تتمرّر: النموذجُ فوق السجلّ، والسجلُّ يُقرأ من جديد بعد كل حفظ وبالسحب.
              Expanded(
                child: SnapshotView<List<JuzExamEntry>>(
                  key: ValueKey('history-${_student?.uuid}-$_generation'),
                  load: () async => (await _repository.exams(studentUuid: _student?.uuid)).ui,
                  errorMessageBuilder: messageFor,
                  isEmpty: (_) => false,
                  builder: (context, exams) => Padding(
                    padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        if (_student case final student?) ...[
                          // إجراءُ الاختبار إذنٌ يمنحه المعهدُ من بطاقة الأستاذ (`exams.conduct`)،
                          // والسجلُّ يبقى مقروءاً لمن لم يُؤذن له.
                          if (AppScope.of(context).session.can('exams.conduct'))
                            _ExamForm(
                              key: ValueKey('form-${student.uuid}'),
                              student: student,
                              repository: _repository,
                              onSaved: () => setState(() => _generation++),
                            )
                          else
                            Text(
                              'إجراءُ الاختبارات غيرُ مأذونٍ لك — يمنحه مدير المعهد من بطاقتك.',
                              style: TextStyle(color: context.nz.inkMuted),
                            ),
                          const SizedBox(height: 24),
                          Text('اختباراتُ ${student.name} السابقة', style: Theme.of(context).textTheme.titleMedium),
                        ] else
                          Text('أحدثُ ما سُبر في حلقاتك', style: Theme.of(context).textTheme.titleMedium),
                        const SizedBox(height: 8),
                        if (exams.isEmpty)
                          Padding(
                            padding: const EdgeInsets.symmetric(vertical: 24),
                            child: Text(
                              _student == null ? 'لم يُسبر أحدٌ بعد.' : 'لم يُسبر هذا الطالبُ بعد.',
                              textAlign: TextAlign.center,
                              style: TextStyle(color: context.nz.inkMuted),
                            ),
                          )
                        else
                          for (final exam in exams) _ExamTile(exam: exam, showStudent: _student == null),
                      ],
                    ),
                  ),
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _ExamForm extends StatefulWidget {
  const _ExamForm({
    super.key,
    required this.student,
    required this.repository,
    required this.onSaved,
  });

  final ExamStudent student;
  final TeacherExamsRepository repository;
  final VoidCallback onSaved;

  @override
  State<_ExamForm> createState() => _ExamFormState();
}

class _ExamFormState extends State<_ExamForm> {
  final _score = TextEditingController();
  final _notes = TextEditingController();
  int? _juz;
  DateTime _date = DateTime.now();
  bool _saving = false;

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
    final juz = _juz;
    final score = _scoreValue;

    if (juz == null || score == null) {
      return;
    }

    setState(() => _saving = true);
    final messenger = ScaffoldMessenger.of(context);

    try {
      await widget.repository.record(
        studentUuid: widget.student.uuid,
        juz: juz,
        score: score,
        examinedOn: _date,
        notes: _notes.text,
      );

      _score.clear();
      _notes.clear();
      // لا يعود التركيزُ إلى حقل الطالب فتقفز لوحةُ المفاتيح فوق السجلّ الذي يُراد رؤيته.
      FocusManager.instance.primaryFocus?.unfocus();
      setState(() => _juz = null);
      widget.onSaved();
      messenger.showSnackBar(SnackBar(content: Text('سُجّل سبرُ الجزء $juz بعلامة $score.')));
    } on Object catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(messageFor(error))));
    } finally {
      if (mounted) {
        setState(() => _saving = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final ready = _juz != null && _scoreValue != null && !_saving;

    return Card(
      margin: EdgeInsets.zero,
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 12,
          children: [
            Text('سبرٌ جديد', style: Theme.of(context).textTheme.titleSmall),
            Row(
              spacing: 12,
              children: [
                Expanded(
                  child: DropdownButtonFormField<int>(
                    initialValue: _juz,
                    isExpanded: true,
                    hint: const Text('اختر الجزء'),
                    decoration: const InputDecoration(
                      labelText: 'الجزء',
                      border: OutlineInputBorder(),
                    ),
                    items: [
                      for (var juz = 1; juz <= 30; juz++)
                        DropdownMenuItem(value: juz, child: Text('الجزء $juz')),
                    ],
                    onChanged: (value) => setState(() => _juz = value),
                  ),
                ),
                Expanded(
                  child: TextField(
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
              decoration: const InputDecoration(
                labelText: 'ملاحظات (اختياري)',
                border: OutlineInputBorder(),
              ),
            ),
            FilledButton.icon(
              onPressed: ready ? _save : null,
              icon: _saving
                  ? const SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2))
                  : const NzIcon(NzIcons.save),
              label: const Text('حفظ السبر'),
            ),
          ],
        ),
      ),
    );
  }
}

class _ExamTile extends StatelessWidget {
  const _ExamTile({required this.exam, required this.showStudent});

  final JuzExamEntry exam;
  final bool showStudent;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final color = switch (exam.passed) {
      true => c.success,
      false => c.danger,
      null => c.inkMuted,
    };

    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: ListTile(
        leading: CircleAvatar(
          backgroundColor: color.withValues(alpha: 0.12),
          child: Text('${exam.score}', style: TextStyle(color: color, fontWeight: FontWeight.w700)),
        ),
        title: Text(showStudent ? '${exam.studentName} · الجزء ${exam.juz}' : 'الجزء ${exam.juz}'),
        subtitle: Text(
          [
            exam.examinedOn,
            if (exam.passed != null) exam.passed! ? 'ناجح' : 'لم ينجح',
            if (exam.notes != null) exam.notes!,
          ].join(' · '),
        ),
      ),
    );
  }
}
