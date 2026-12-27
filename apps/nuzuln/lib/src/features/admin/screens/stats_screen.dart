import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/sync_bar.dart';

/// الإحصائيات (1.1.0) — بابٌ جديد نظيرُ `pages::stats.index` في اللوحة، ومن محرّكها على الخادم
/// (`GET /admin/stats`): الكيانُ (الحلقات · الطلاب) × المقياسُ (الحضور · التسميع · النقاط · الأدب) × المدى ×
/// الترتيب، ثم الترتيبُ كاملاً بأشرطته، وتوزيعُ حالات التفقّد في حلقةٍ دائرية، ومنحنى الحضور في المدى.
///
/// متّصلٌ كالتقرير المخصّص: الرقمُ رقمُ اللوحة لا حسابُ الجهاز، وبلا شبكةٍ يقول ذلك ويعيد المحاولة.
class StatsScreen extends StatefulWidget {
  const StatsScreen({super.key});

  static const entities = {'circles': 'الحلقات', 'students': 'الطلاب'};

  static const metrics = {
    'attendance': 'الحضور',
    'recitation': 'التسميع',
    'points': 'النقاط',
    'manners': 'الأدب',
  };

  static const ranges = {
    'week': 'الأسبوع',
    'month': 'الشهر',
    'course': 'الدورة كاملة',
  };

  static const sorts = {'desc': 'الأعلى أولاً', 'asc': 'الأدنى أولاً'};

  @override
  State<StatsScreen> createState() => _StatsScreenState();
}

class _StatsScreenState extends State<StatsScreen> {
  String _entity = 'circles';
  String _metric = 'attendance';
  String _range = 'week';
  String _sort = 'desc';
  Future<StatsBoard>? _board;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _board ??= _load();
  }

  Future<StatsBoard> _load() => AppScope.of(context).reports
      .loadStats(entity: _entity, metric: _metric, range: _range, sort: _sort)..ignore();

  void _set(void Function() change) {
    setState(() {
      change();
      _board = _load();
    });
  }

  @override
  Widget build(BuildContext context) {
    final compact = context.isCompact;

    Widget select(
      String label,
      String value,
      Map<String, String> options,
      ValueChanged<String> onChanged,
    ) {
      return SizedBox(
        // الهاتف: اثنان في السطر — أربعةُ معايير بعرض الشاشة كانت تأخذ نصفَها.
        width: compact ? (MediaQuery.sizeOf(context).width - 44) / 2 : 170,
        child: DropdownButtonFormField<String>(
          initialValue: value,
          isExpanded: true,
          decoration: InputDecoration(
            labelText: label,
            border: const OutlineInputBorder(),
            isDense: true,
          ),
          items: [
            for (final entry in options.entries)
              DropdownMenuItem(value: entry.key, child: Text(entry.value)),
          ],
          onChanged: (next) => next == null ? null : onChanged(next),
        ),
      );
    }

    return Scaffold(
      appBar: AppBar(
        title: const Text('الإحصائيات'),
        actions: const [PhoneSyncAction()],
      ),
      body: CollapsingHeader(
        header: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
          child: Wrap(
            spacing: 12,
            runSpacing: 12,
            children: [
              select(
                'الكيان',
                _entity,
                StatsScreen.entities,
                (v) => _set(() => _entity = v),
              ),
              select(
                'المقياس',
                _metric,
                StatsScreen.metrics,
                (v) => _set(() => _metric = v),
              ),
              select(
                'المدى',
                _range,
                StatsScreen.ranges,
                (v) => _set(() => _range = v),
              ),
              select(
                'الترتيب',
                _sort,
                StatsScreen.sorts,
                (v) => _set(() => _sort = v),
              ),
            ],
          ),
        ),
        child: FutureBuilder<StatsBoard>(
          future: _board,
          builder: (context, snapshot) {
            if (snapshot.hasError) {
              return EmptyState(
                message:
                    '${messageFor(snapshot.error!)}\nالإحصائياتُ تُحسب على الخادم، فتحتاج اتصالاً.',
                icon: NzIcons.offline,
                onRetry: () => _set(() {}),
              );
            }

            if (snapshot.connectionState != ConnectionState.done) {
              return const Center(child: CircularProgressIndicator());
            }

            return _Board(
              board: snapshot.data!,
              heading:
                  '${StatsScreen.entities[_entity]} · ${StatsScreen.metrics[_metric]} · ${StatsScreen.sorts[_sort]}',
            );
          },
        ),
      ),
    );
  }
}

class _Board extends StatelessWidget {
  const _Board({required this.board, required this.heading});

  final StatsBoard board;
  final String heading;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final breakdown = {
      NzAttendance.present: board.breakdown['present'] ?? 0,
      NzAttendance.late: board.breakdown['late'] ?? 0,
      NzAttendance.excused: board.breakdown['excused'] ?? 0,
      NzAttendance.absent: board.breakdown['absent'] ?? 0,
    };

    final ranking = Card(
      margin: EdgeInsets.zero,
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 12,
          children: [
            Text(heading, style: NzType.title.copyWith(color: c.ink)),
            Text(
              '${_date(board.from)} ← ${_date(board.to)}',
              style: NzType.caption.copyWith(color: c.inkMuted),
              textDirection: TextDirection.ltr,
              textAlign: TextAlign.end,
            ),
            if (board.rows.isEmpty)
              const Padding(
                padding: EdgeInsets.symmetric(vertical: 24),
                child: EmptyState(
                  message: 'لا بياناتَ في هذا المدى.',
                  icon: NzIcons.trend,
                ),
              )
            else
              for (final (index, row) in board.rows.indexed)
                _Bar(rank: index + 1, row: row, unit: board.unit, max: _max),
          ],
        ),
      ),
    );

    final breakdownCard = Card(
      margin: EdgeInsets.zero,
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 16,
          children: [
            Text(
              'توزيع حالات التفقّد',
              style: NzType.title.copyWith(color: c.ink),
            ),
            AttendanceDonut(counts: breakdown),
          ],
        ),
      ),
    );

    return ListView(
      // بلا هامشٍ جانبي: منحنى الحضور يحمل هامشَه (16)، والبطاقتان فوقه بهامش الصفحة نفسِه.
      padding: const EdgeInsets.only(top: 16, bottom: 24),
      children: [
        Padding(
          padding: EdgeInsets.symmetric(horizontal: context.gutter()),
          child: LayoutBuilder(
            builder: (context, constraints) => constraints.maxWidth >= 900
                ? Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: 16,
                    children: [
                      Expanded(flex: 3, child: ranking),
                      Expanded(flex: 2, child: breakdownCard),
                    ],
                  )
                : Column(spacing: 16, children: [ranking, breakdownCard]),
          ),
        ),
        AttendanceTrendChart(
          days: board.trend,
          heading: 'منحنى الحضور في المدى',
        ),
      ],
    );
  }

  /// طولُ الشريط نسبةٌ إلى أكبر قيمةٍ مطلقة — فالأدبُ السالبُ يُرسم بطوله لا يُقصّ.
  double get _max => board.rows.fold<double>(
    0,
    (max, row) => row.value.abs() > max ? row.value.abs() : max,
  );

  static String _date(DateTime value) =>
      '${value.year}/${value.month.toString().padLeft(2, '0')}/${value.day.toString().padLeft(2, '0')}';
}

class _Bar extends StatelessWidget {
  const _Bar({
    required this.rank,
    required this.row,
    required this.unit,
    required this.max,
  });

  final int rank;
  final ({String name, double value}) row;
  final String unit;
  final double max;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final fraction = max == 0 ? 0.0 : (row.value.abs() / max).clamp(0.0, 1.0);
    final value = row.value == row.value.roundToDouble()
        ? '${row.value.round()}'
        : row.value.toStringAsFixed(1);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        Row(
          spacing: 8,
          children: [
            SizedBox(
              width: 24,
              child: Text(
                '$rank',
                style: NzType.caption.copyWith(color: c.inkMuted),
              ),
            ),
            Expanded(
              child: Text(
                row.name,
                style: NzType.label.copyWith(color: c.ink),
                overflow: TextOverflow.ellipsis,
              ),
            ),
            Text(
              unit == '%' ? '$value%' : (unit.isEmpty ? value : '$value $unit'),
              style: NzType.label.copyWith(
                color: c.ink,
                fontWeight: FontWeight.w700,
              ),
            ),
          ],
        ),
        Padding(
          padding: const EdgeInsetsDirectional.only(start: 32),
          child: ClipRRect(
            borderRadius: BorderRadius.circular(3),
            child: LinearProgressIndicator(
              value: fraction,
              minHeight: 6,
              backgroundColor: c.line,
              color: row.value < 0 ? c.danger : c.bronzeInk,
            ),
          ),
        ),
      ],
    );
  }
}
