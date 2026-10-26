import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

/// سجلُّ السبر تحت سجلّ التسميع — في «حفظي» للطالب ولسانِ «الحفظ» لوليّ الأمر.
///
/// يكتبه الأستاذُ من تبويب «الاختبارات»: كلُّ جزءٍ اختُبر فيه الطالبُ بعلامته من مئة،
/// وحكمِه بعلامة نجاح المعهد، وما كتبه الأستاذُ معه.
class ExamLog extends StatelessWidget {
  const ExamLog({super.key, required this.entries});

  final List<JuzExamEntry> entries;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(NzSpace.s4, NzSpace.s5, NzSpace.s4, NzSpace.s2),
          child: Row(
            children: [
              Expanded(
                child: Text('الاختبارات', style: Theme.of(context).textTheme.titleMedium),
              ),
              if (entries.isNotEmpty)
                Text(
                  '${entries.length} اختباراً',
                  style: NzType.caption.copyWith(color: c.inkMuted),
                ),
            ],
          ),
        ),
        if (entries.isEmpty)
          Padding(
            padding: const EdgeInsets.all(NzSpace.s5),
            child: Text(
              'لم يُسبر جزءٌ بعد.',
              textAlign: TextAlign.center,
              style: NzType.body.copyWith(color: c.inkMuted),
            ),
          )
        else
          for (final entry in entries) _ExamCard(entry: entry),
      ],
    );
  }
}

class _ExamCard extends StatelessWidget {
  const _ExamCard({required this.entry});

  final JuzExamEntry entry;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final date = DateTime.tryParse(entry.examinedOn);

    return Card(
      margin: const EdgeInsets.fromLTRB(NzSpace.s4, NzSpace.s1, NzSpace.s4, NzSpace.s1),
      child: Padding(
        padding: const EdgeInsets.all(NzSpace.s3),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: NzSpace.s2,
          children: [
            Row(
              spacing: NzSpace.s2,
              children: [
                NzIcon(NzIcons.certificate, size: 18, color: c.bronzeInk),
                Expanded(
                  child: Text(
                    'الجزء ${entry.juz} · ${entry.score} من 100',
                    style: NzType.label.copyWith(color: c.ink),
                  ),
                ),
                if (entry.passed case final passed?)
                  StatusBadge(
                    passed ? 'ناجح' : 'لم ينجح',
                    tone: passed ? StatusTone.success : StatusTone.danger,
                  ),
              ],
            ),
            Text(
              [
                if (date != null) formatLongDate(date, withYear: false) else entry.examinedOn,
                if (entry.teacherName?.trim().isNotEmpty == true) entry.teacherName!.trim(),
              ].join(' · '),
              style: NzType.caption.copyWith(color: c.inkMuted),
            ),
            if (entry.notes?.trim().isNotEmpty == true)
              Text(entry.notes!.trim(), style: NzType.body.copyWith(color: c.ink)),
          ],
        ),
      ),
    );
  }
}
