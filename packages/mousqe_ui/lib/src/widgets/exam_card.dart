import 'package:flutter/material.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

import '../format/dates.dart';
import 'status_badge.dart';

/// بطاقةُ اختبارٍ واحد: العلامةُ في مربّعٍ بلون حكمها، ثم صاحبُها وما يعرّف بالاختبار.
class ExamCard extends StatelessWidget {
  const ExamCard({
    super.key,
    required this.score,
    required this.title,
    required this.date,
    this.details = const [],
    this.passed,
    this.notes,
  });

  final int score;

  /// اسمُ الطالب في السجلّ العام، و«الجزء 5» في سجلّ طالبٍ بعينه.
  final String title;

  /// `yyyy-MM-dd` كما يصل من الخادم.
  final String date;

  /// ما يُكتب مع التاريخ في سطره: الجزءُ والحلقةُ والأستاذ.
  final List<String> details;

  /// حكمُ علامة النجاح — `null` لمعهدٍ لم يحدّدها.
  final bool? passed;
  final String? notes;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final (background, foreground) = switch (passed) {
      true => (c.successSoft, c.success),
      false => (c.dangerSoft, c.danger),
      null => (c.surfaceSunken, c.inkMuted),
    };
    final parsed = DateTime.tryParse(date);
    final note = notes?.trim();

    return Container(
      margin: const EdgeInsets.only(bottom: NzSpace.s2),
      padding: const EdgeInsets.all(NzSpace.s3),
      decoration: BoxDecoration(
        color: c.surfaceRaised,
        border: Border.all(color: c.line),
        borderRadius: BorderRadius.circular(NzRadius.md),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: NzSpace.s3,
        children: [
          Container(
            constraints: const BoxConstraints(minWidth: 44, minHeight: 44),
            padding: const EdgeInsets.symmetric(horizontal: NzSpace.s1),
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: background,
              borderRadius: BorderRadius.circular(NzRadius.sm),
            ),
            child: Text(
              '$score',
              style: NzType.label.copyWith(
                color: foreground,
                fontSize: 16,
                fontWeight: FontWeight.w700,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            ),
          ),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 2,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: NzSpace.s2,
                  children: [
                    Expanded(
                      child: Text(
                        title,
                        style: NzType.label.copyWith(
                          color: c.ink,
                          fontSize: 15,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ),
                    if (passed case final passed?)
                      StatusBadge(
                        passed ? 'ناجح' : 'لم ينجح',
                        tone: passed ? StatusTone.success : StatusTone.danger,
                      ),
                  ],
                ),
                Text(
                  [
                    ...details,
                    if (parsed != null)
                      formatLongDate(parsed, withWeekday: false, withYear: false)
                    else if (date.isNotEmpty)
                      date,
                  ].join(' · '),
                  style: NzType.caption.copyWith(color: c.inkMuted),
                ),
                if (note != null && note.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: NzSpace.s1),
                    child: Text(note, style: NzType.body.copyWith(color: c.ink)),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
