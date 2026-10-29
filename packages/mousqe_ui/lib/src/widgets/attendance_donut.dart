import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

/// 🔄 1.1.0 — توزيعُ حالات التفقّد في حلقةٍ دائرية: الحاضرُ والمتأخّرُ والغائبُ بعذر والغائب بألوان حالاتها
/// ([NzAttendance.colors])، والمجموعُ في وسطها، ومفتاحُ الألوان بجانبها بالكلمة والعدد والنسبة — فلا يحمل اللونُ
/// المعنى وحده.
///
/// بلا مكتبة مخطّطات: `CustomPainter` خالص كمنحنى الحضور ([AttendanceTrendChart]).
class AttendanceDonut extends StatelessWidget {
  const AttendanceDonut({
    super.key,
    required this.counts,
    this.size = 140,
    this.centerLabel = 'سجل',
  });

  /// أعدادُ كل حالة — وما غاب منها صفر.
  final Map<NzAttendance, int> counts;
  final double size;

  /// ما يُكتب تحت المجموع في الوسط.
  final String centerLabel;

  int get total => counts.values.fold(0, (sum, value) => sum + value);

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final total = this.total;

    final ring = SizedBox.square(
      dimension: size,
      child: CustomPaint(
        painter: _DonutPainter(
          segments: [
            for (final status in NzAttendance.values)
              (value: counts[status] ?? 0, color: status.colors(c).$1),
          ],
          track: c.line,
        ),
        child: Center(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(
                '$total',
                style: NzType.title.copyWith(color: c.ink, fontWeight: FontWeight.w700),
              ),
              Text(centerLabel, style: NzType.caption.copyWith(color: c.inkMuted)),
            ],
          ),
        ),
      ),
    );

    final legend = Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 8,
      children: [
        for (final status in NzAttendance.values)
          Row(
            mainAxisSize: MainAxisSize.min,
            spacing: 8,
            children: [
              Container(
                width: 10,
                height: 10,
                decoration: BoxDecoration(
                  color: status.colors(c).$1,
                  borderRadius: BorderRadius.circular(2),
                ),
              ),
              Text(status.label, style: NzType.label.copyWith(color: c.ink)),
              Text(
                '${counts[status] ?? 0}',
                style: NzType.label.copyWith(color: c.ink, fontWeight: FontWeight.w700),
              ),
              if (total > 0)
                Text(
                  '${((counts[status] ?? 0) * 100 / total).round()}%',
                  style: NzType.caption.copyWith(color: c.inkMuted),
                ),
            ],
          ),
      ],
    );

    return Semantics(
      label: [
        for (final status in NzAttendance.values) '${status.label} ${counts[status] ?? 0}',
      ].join('، '),
      child: Wrap(
        spacing: 24,
        runSpacing: 16,
        alignment: WrapAlignment.center,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [ring, legend],
      ),
    );
  }
}

class _DonutPainter extends CustomPainter {
  _DonutPainter({required this.segments, required this.track});

  final List<({int value, Color color})> segments;
  final Color track;

  @override
  void paint(Canvas canvas, Size size) {
    final stroke = size.shortestSide * 0.14;
    final rect = Rect.fromCircle(
      center: size.center(Offset.zero),
      radius: (size.shortestSide - stroke) / 2,
    );
    final total = segments.fold<int>(0, (sum, segment) => sum + segment.value);

    canvas.drawArc(
      rect,
      0,
      math.pi * 2,
      false,
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = stroke
        ..color = track,
    );

    if (total == 0) {
      return;
    }

    // يبدأ من أعلى الدائرة ويدور مع عقارب الساعة، وبين القطع فرجةٌ صغيرة تفصلها.
    final gap = segments.where((segment) => segment.value > 0).length > 1 ? 0.03 : 0.0;
    var start = -math.pi / 2;

    for (final segment in segments) {
      if (segment.value == 0) {
        continue;
      }

      final sweep = math.pi * 2 * segment.value / total;

      canvas.drawArc(
        rect,
        start + gap / 2,
        math.max(0, sweep - gap),
        false,
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = stroke
          ..strokeCap = StrokeCap.butt
          ..color = segment.color,
      );

      start += sweep;
    }
  }

  @override
  bool shouldRepaint(_DonutPainter old) => old.segments != segments || old.track != track;
}
