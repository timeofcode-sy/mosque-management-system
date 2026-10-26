import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/sync_bar.dart';
import 'exam_dialog.dart';

/// «الاختبارات»: أحدثُ ما سُبر في المعهد — يكتبه الأساتذةُ من تبويب «الاختبارات» في تطبيقهم.
///
/// سجلُّ السبر لا يُزامَن، فيُقرأ من الشبكة (`GET /admin/exams`) ويبقى آخرُ ما قُرئ معروضاً
/// بلا اتصال. والبحثُ باسم الطالب أو الحلقة يجري على ما قُرئ. ومن يملك `exams.conduct` يسبر
/// من هنا لأيّ طالبٍ في المعهد ([showExamDialog]).
class ExamsScreen extends StatefulWidget {
  const ExamsScreen({super.key});

  @override
  State<ExamsScreen> createState() => _ExamsScreenState();
}

class _ExamsScreenState extends State<ExamsScreen> {
  final _search = TextEditingController();

  /// يتبدّل بعد كل حفظ فيُقرأ السجلُّ من جديد.
  int _generation = 0;

  Future<void> _record() async {
    if (await showExamDialog(context)) {
      setState(() => _generation++);
    }
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final content = AppScope.of(context).content;

    return Scaffold(
      appBar: AppBar(
        title: const Text('الاختبارات'),
        actions: [
          if (canRecordExams(context))
            Padding(
              padding: const EdgeInsetsDirectional.only(end: 8),
              child: FilledButton.icon(
                key: const ValueKey('new-exam'),
                onPressed: _record,
                icon: const NzIcon(NzIcons.plus, size: 18),
                label: const Text('اختبار جديد'),
              ),
            ),
          const PhoneSyncAction(),
        ],
      ),
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
            child: TextField(
              controller: _search,
              onChanged: (_) => setState(() {}),
              decoration: const InputDecoration(
                labelText: 'بحث',
                hintText: 'اسم الطالب أو الحلقة',
                prefixIcon: Padding(
                  padding: EdgeInsets.all(12),
                  child: NzIcon(NzIcons.search, size: 20),
                ),
                border: OutlineInputBorder(),
              ),
            ),
          ),
          Expanded(
            child: SnapshotView<List<JuzExamEntry>>(
              key: ValueKey('exams-$_generation'),
              load: () async => (await content.loadExams()).ui,
              errorMessageBuilder: messageFor,
              emptyMessage: 'لم يُسبر أحدٌ بعد.',
              isEmpty: (exams) => exams.isEmpty,
              builder: (context, exams) {
                final query = _search.text.trim();
                final shown = [
                  for (final exam in exams)
                    if (query.isEmpty ||
                        exam.studentName.contains(query) ||
                        (exam.circleName ?? '').contains(query))
                      exam,
                ];

                if (shown.isEmpty) {
                  return Padding(
                    padding: const EdgeInsets.all(24),
                    child: Text(
                      'لا اختباراتَ مطابقة.',
                      textAlign: TextAlign.center,
                      style: TextStyle(color: context.nz.inkMuted),
                    ),
                  );
                }

                return Padding(
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      for (final exam in shown) ExamTile(exam: exam, showStudent: true),
                    ],
                  ),
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}

/// صفُّ سبرٍ واحد — في شاشة «الاختبارات» وفي ملفّ الطالب.
class ExamTile extends StatelessWidget {
  const ExamTile({super.key, required this.exam, this.showStudent = false});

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
            if (showStudent && exam.circleName != null) exam.circleName!,
            if (exam.teacherName != null) exam.teacherName!,
            if (exam.notes != null) exam.notes!,
          ].join(' · '),
        ),
      ),
    );
  }
}
