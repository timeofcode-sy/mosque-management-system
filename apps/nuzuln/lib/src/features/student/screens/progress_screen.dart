import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../../widgets/exam_log.dart';
import '../../../widgets/recitation_log.dart';
import '../di/app_scope.dart';
import 'announcements_screen.dart';

/// حفظي: شريطُ الأجزاء، وتحته سجلُّ التسميع يوماً بيوم، ثم الاختبارات.
///
/// كان تحت الشريط نسبةٌ مئوية لكل جزء — تكرارٌ للشريط نفسِه بلونٍ آخر. والسجلُّ يقول ما
/// لا يقوله الشريط: ماذا سمّعتُ، ومتى، وبأيّ تقدير.
class ProgressScreen extends StatelessWidget {
  const ProgressScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final repository = AppScope.of(context).repository;

    return Scaffold(
      appBar: AppBar(
        title: const Text('حفظي'),
        actions: const [AnnouncementsAction()],
      ),
      body: SnapshotView<(CurriculumProgressReport, List<RecitationLogEntry>, List<JuzExamEntry>)>(
        load: () async {
          final (progress, recitations, exams) =
              await (repository.progress(), _recitations(repository), _exams(repository)).wait;

          return (
            value: (progress.value, recitations.value, exams.value),
            fetchedAt: progress.fetchedAt,
            isStale: progress.isStale || recitations.isStale || exams.isStale,
          );
        },
        errorMessageBuilder: messageFor,
        builder: (context, data) {
          final (report, recitations, exams) = data;
          final juz = JuzSummary.fromEntries(report.byCurriculum.values.expand((rows) => rows));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              JuzProgressCard(
                memorized: juz.memorized,
                current: juz.current,
                title: 'أجزائي',
                margin: const EdgeInsets.fromLTRB(16, 16, 16, 0),
              ),
              RecitationLog(entries: recitations),
              ExamLog(entries: exams),
            ],
          );
        },
      ),
    );
  }

  /// السجلُّ تكملةٌ للشريط لا شرطٌ له: خادمٌ أقدمُ بلا نقطته يعرض الشريطَ وحده.
  static Future<Snapshot<List<RecitationLogEntry>>> _recitations(StudentSelfRepository repository) async {
    try {
      return await repository.recitations();
    } on Object {
      return const Snapshot(<RecitationLogEntry>[]);
    }
  }

  /// والاختباراتُ مثلُه: خادمٌ أقدمُ بلا نقطتها يعرض الشريطَ والتسميعَ وحدهما.
  static Future<Snapshot<List<JuzExamEntry>>> _exams(StudentSelfRepository repository) async {
    try {
      return await repository.exams();
    } on Object {
      return const Snapshot(<JuzExamEntry>[]);
    }
  }
}
