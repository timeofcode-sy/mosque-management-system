import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';

/// «الاختبارات»: سبرُ الأجزاء.
///
/// الشاشةُ سجلٌّ لا نموذج: أحدثُ ما سُبر في حلقات الأستاذ، ويضيّقه مرشّحُ الطالب فوقه ويعود إلى الكل
/// بنقرة. والاختبارُ الجديد ورقةٌ تُفتح من الزر العائم، ويأتيها الطالبُ المرشَّح جاهزاً.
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
    _students = teacherUuid == null ? Future.value(const []) : (_repository.students(teacherUuid)..ignore());
  }

  Future<void> _newExam(List<ExamStudent> students) async {
    final saved = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      useRootNavigator: true,
      showDragHandle: true,
      constraints: const BoxConstraints(maxWidth: 560),
      builder: (_) => _ExamForm(
        students: students,
        initial: _student,
        repository: _repository,
      ),
    );

    if (saved == true && mounted) {
      setState(() => _generation++);
    }
  }

  @override
  Widget build(BuildContext context) {
    // إجراءُ الاختبار إذنٌ يمنحه المعهدُ من بطاقة الأستاذ (`exams.conduct`)،
    // والسجلُّ يبقى مقروءاً لمن لم يُؤذن له.
    final canConduct = AppScope.of(context).session.can('exams.conduct');

    return FutureBuilder<List<ExamStudent>>(
      future: _students,
      builder: (context, snapshot) {
        final students = snapshot.data;

        return Scaffold(
          appBar: AppBar(title: const Text('الاختبارات')),
          floatingActionButton: canConduct && students != null && students.isNotEmpty
              // زرٌّ مصمتٌ بهوية التطبيق في موضع الزر العائم — لا `FloatingActionButton` الباهت المستدير.
              ? FilledButton.icon(
                  key: const ValueKey('new-exam'),
                  onPressed: () => _newExam(students),
                  icon: const NzIcon(NzIcons.plus),
                  label: const Text('اختبار جديد'),
                )
              : null,
          body: switch (students) {
            null => const Center(child: CircularProgressIndicator()),
            [] => const EmptyState(
              message: 'لا طلابَ في حلقاتك بعد.\nزامِن ثم أعد الفتح.',
              icon: NzIcons.students,
            ),
            final students => _log(students, canConduct),
          },
        );
      },
    );
  }

  Widget _log(List<ExamStudent> students, bool canConduct) {
    final student = _student;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
          child: StudentPickerField(
            key: const ValueKey('exam-student'),
            students: _choices(students),
            selectedId: student?.uuid,
            allLabel: 'كل الطلاب',
            normalize: ArabicSearch.normalize,
            onChanged: (uuid) => setState(() {
              _student = students.where((s) => s.uuid == uuid).firstOrNull;
            }),
          ),
        ),
        Expanded(
          child: SnapshotView<List<JuzExamEntry>>(
            key: ValueKey('history-${student?.uuid}-$_generation'),
            load: () async => (await _repository.exams(studentUuid: student?.uuid)).ui,
            errorMessageBuilder: messageFor,
            isEmpty: (_) => false,
            builder: (context, exams) => Padding(
              // من تحت: مسافةُ الزر العائم، فلا يغطّي آخرَ بطاقة.
              padding: EdgeInsets.fromLTRB(16, 12, 16, canConduct ? 64 : 0),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    student == null ? 'أحدثُ ما سُبر في حلقاتك' : 'اختبارات ${student.name}',
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  if (student != null && !canConduct)
                    Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Text(
                        'إجراءُ الاختبارات غيرُ مأذونٍ لك — يمنحه مدير المعهد من بطاقتك.',
                        style: TextStyle(color: context.nz.inkMuted),
                      ),
                    ),
                  const SizedBox(height: 8),
                  if (exams.isEmpty)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 24),
                      child: Text(
                        student == null ? 'لم يُسبر أحدٌ بعد.' : 'لم يُسبر هذا الطالبُ بعد.',
                        textAlign: TextAlign.center,
                        style: TextStyle(color: context.nz.inkMuted),
                      ),
                    )
                  else
                    for (final exam in exams)
                      ExamCard(
                        score: exam.score,
                        title: student == null ? exam.studentName : 'الجزء ${exam.juz}',
                        details: [if (student == null) 'الجزء ${exam.juz}'],
                        date: exam.examinedOn,
                        passed: exam.passed,
                        notes: exam.notes,
                      ),
                ],
              ),
            ),
          ),
        ),
      ],
    );
  }
}

List<StudentChoice> _choices(List<ExamStudent> students) => [
  for (final student in students)
    StudentChoice(id: student.uuid, name: student.name, group: student.circleName),
];

class _ExamForm extends StatefulWidget {
  const _ExamForm({
    required this.students,
    required this.initial,
    required this.repository,
  });

  final List<ExamStudent> students;
  final ExamStudent? initial;
  final TeacherExamsRepository repository;

  @override
  State<_ExamForm> createState() => _ExamFormState();
}

class _ExamFormState extends State<_ExamForm> {
  final _score = TextEditingController();
  final _notes = TextEditingController();
  late String? _studentUuid = widget.initial?.uuid;
  int? _juz;
  DateTime _date = DateTime.now();
  bool _saving = false;
  String? _error;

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

    final messenger = ScaffoldMessenger.of(context);
    final navigator = Navigator.of(context);

    try {
      await widget.repository.record(
        studentUuid: studentUuid,
        juz: juz,
        score: score,
        examinedOn: _date,
        notes: _notes.text,
      );

      messenger.showSnackBar(SnackBar(content: Text('سُجّل سبرُ الجزء $juz بعلامة $score.')));
      navigator.pop(true);
    } on Object catch (error) {
      // في الورقة لا في شريطٍ أسفل الشاشة: الورقةُ تغطّيه.
      if (mounted) {
        setState(() {
          _saving = false;
          _error = messageFor(error);
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final ready = _studentUuid != null && _juz != null && _scoreValue != null && !_saving;
    final juz = DropdownButtonFormField<int>(
      initialValue: _juz,
      isExpanded: true,
      // افتراضيُّه خطُّ العناوين، فيبدو غريباً بين الحقول.
      style: NzType.body.copyWith(color: context.nz.ink),
      hint: Text('اختر الجزء', style: NzType.body.copyWith(color: context.nz.inkMuted)),
      decoration: const InputDecoration(
        labelText: 'الجزء',
        border: OutlineInputBorder(),
      ),
      items: [
        for (var juz = 1; juz <= 30; juz++)
          DropdownMenuItem(value: juz, child: Text('الجزء $juz')),
      ],
      onChanged: (value) => setState(() => _juz = value),
    );
    final score = TextField(
      key: const ValueKey('exam-score'),
      controller: _score,
      keyboardType: TextInputType.number,
      onChanged: (_) => setState(() {}),
      decoration: InputDecoration(
        labelText: 'العلامة من 100',
        border: const OutlineInputBorder(),
        errorText: _score.text.isNotEmpty && _scoreValue == null ? 'بين 0 و100' : null,
      ),
    );

    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      child: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 12,
          children: [
            Text('اختبار جديد', style: Theme.of(context).textTheme.titleMedium),
            StudentPickerField(
              key: const ValueKey('exam-form-student'),
              students: _choices(widget.students),
              selectedId: _studentUuid,
              normalize: ArabicSearch.normalize,
              onChanged: (uuid) => setState(() => _studentUuid = uuid),
            ),
            // خطٌّ كبير لا يسع الحقلين جنباً إلى جنب: كلٌّ في سطره.
            if (MediaQuery.textScalerOf(context).scale(1) > 1.2) ...[
              juz,
              score,
            ] else
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 12,
                children: [
                  Expanded(child: juz),
                  Expanded(child: score),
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
              label: Text('تاريخ السبر: ${formatLongDate(_date, withWeekday: false)}'),
            ),
            TextField(
              controller: _notes,
              maxLines: 2,
              decoration: const InputDecoration(
                labelText: 'ملاحظات (اختياري)',
                border: OutlineInputBorder(),
              ),
            ),
            if (_error != null) Text(_error!, style: TextStyle(color: context.nz.danger)),
            FilledButton.icon(
              key: const ValueKey('save-exam'),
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
