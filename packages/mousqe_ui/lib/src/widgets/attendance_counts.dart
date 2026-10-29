import 'package:flutter/material.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

/// أعدادُ حالات التفقّد في سطرٍ واحد: لكل حالةٍ أيقونتُها ورقمُها بلونها، ثم المجموع —
/// فوق كشف الحلقة في التفقّد وعلى كل جلسةٍ في «سجل الجلسات».
///
/// الكلمةُ لا تُكتب في السطر بل في التلميح وفي ما يقرؤه قارئُ الشاشة («حاضر 16»): الأيقونةُ
/// تحمل المعنى مع اللون، فلا يكفي اللونُ وحده (قاعدة الهوية). والسطرُ لا يلتفّ مهما كبر خطُّ
/// الجهاز: يُصغَّر ليتّسع.
class AttendanceCounts extends StatelessWidget {
  const AttendanceCounts({
    super.key,
    required this.present,
    required this.absent,
    required this.late,
    required this.excused,
    this.total,
    this.hideEmpty = false,
    this.dense = false,
  });

  final int present;
  final int absent;
  final int late;
  final int excused;

  /// المجموعُ بعد الحالات بأيقونة الطلاب؛ `null` يُخفيه.
  final int? total;

  /// لا تُعرض الحالةُ التي عددُها صفر — في السجل حيث تتكرّر الجلسات.
  final bool hideEmpty;

  /// أصغرُ قليلاً، لبطاقات السجل.
  final bool dense;

  @override
  Widget build(BuildContext context) {
    final counts = [
      (NzAttendance.present, present),
      (NzAttendance.absent, absent),
      (NzAttendance.late, late),
      (NzAttendance.excused, excused),
    ];

    return FittedBox(
      fit: BoxFit.scaleDown,
      alignment: AlignmentDirectional.centerStart,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        spacing: dense ? 6 : 8,
        children: [
          for (final (status, count) in counts)
            if (!hideEmpty || count > 0) _StatusCount(status: status, count: count, dense: dense),
          if (total != null) _TotalCount(total: total!, dense: dense),
        ],
      ),
    );
  }
}

class _StatusCount extends StatelessWidget {
  const _StatusCount({required this.status, required this.count, required this.dense});

  final NzAttendance status;
  final int count;
  final bool dense;

  @override
  Widget build(BuildContext context) {
    final (fg, bg) = status.colors(context.nz);

    return Tooltip(
      message: status.label,
      child: Semantics(
        label: '${status.label} $count',
        excludeSemantics: true,
        child: _Pill(
          background: bg,
          foreground: fg,
          icon: status.icon,
          value: count,
          dense: dense,
        ),
      ),
    );
  }
}

class _TotalCount extends StatelessWidget {
  const _TotalCount({required this.total, required this.dense});

  final int total;
  final bool dense;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Tooltip(
      message: 'المجموع',
      child: Semantics(
        label: 'المجموع $total',
        excludeSemantics: true,
        child: _Pill(
          background: c.surfaceSunken,
          foreground: c.ink,
          icon: NzIcons.students,
          value: total,
          dense: dense,
        ),
      ),
    );
  }
}

class _Pill extends StatelessWidget {
  const _Pill({
    required this.background,
    required this.foreground,
    required this.icon,
    required this.value,
    required this.dense,
  });

  final Color background;
  final Color foreground;
  final String icon;
  final int value;
  final bool dense;

  @override
  Widget build(BuildContext context) {
    final style = (dense ? NzType.label : NzType.body).copyWith(
      color: foreground,
      fontWeight: FontWeight.w700,
      fontFeatures: const [FontFeature.tabularFigures()],
    );

    return Container(
      padding: EdgeInsetsDirectional.fromSTEB(dense ? 8 : 10, dense ? 3 : 5, dense ? 10 : 12, dense ? 3 : 5),
      decoration: BoxDecoration(color: background, borderRadius: BorderRadius.circular(NzRadius.sm)),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        spacing: dense ? 4 : 6,
        children: [
          NzIcon(icon, size: dense ? 15 : 18, color: foreground),
          Text('$value', style: style),
        ],
      ),
    );
  }
}
