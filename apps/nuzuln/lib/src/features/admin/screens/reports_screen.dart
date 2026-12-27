import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../reports/report_documents.dart';
import '../reports/report_fonts.dart';
import '../reports/report_logo.dart';
import '../reports/report_preview.dart';
import '../widgets/sync_bar.dart';

/// التقاريرُ والطباعة — ✅ م.6.6، **من الجهاز لا من الخادم**؛ و🔄 1.1.0 التقريرُ المخصّص وحده من الخادم.
///
/// تقريران هما ما تطبعه اللوحةُ اليوم: **تفقّدُ يومٍ لحلقة**، و**نقاطُ حلقةٍ في
/// مدى تواريخ**. وكلاهما يُبنى من [StatsRepository] — أي من drift — فيخرج
/// والشبكةُ مقطوعة.
///
/// **والمعاينةُ هي المستندُ نفسُه لا صورةٌ عنه:** `PdfPreview` يعرض البايتاتِ
/// التي ستُطبع، فلا يقع فرقٌ بين ما رآه المشرفُ وما خرج من الطابعة. وهو ما
/// جعلته اللوحةُ صفحةَ HTML ثانيةً غير التقرير، فاختلف المعروضُ من المطبوع
/// مرّاتٍ في م.4.7.
class ReportsScreen extends StatefulWidget {
  const ReportsScreen({super.key});

  @override
  State<ReportsScreen> createState() => _ReportsScreenState();
}

class _ReportsScreenState extends State<ReportsScreen> {
  /// `daily` أو `points` — والافتراضيُّ اليومي: هو ما يُطلب آخرَ كل حصّة.
  String _kind = 'daily';

  int? _courseCircleId;
  DateTime _date = DateTime.now();
  DateTimeRange? _range;

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('التقارير والطباعة'),
        actions: const [PhoneSyncAction()],
      ),
      // 🔄 1.1.0 — التقريرُ المخصّص من الخادم بمعاييره، لا من حلقةٍ واحدة في الجهاز.
      body: _kind == 'custom'
          ? _CustomReportView(onKind: (value) => setState(() => _kind = value))
          : FutureBuilder<List<CircleStanding>>(
              future: deps.stats.loadReportableCircles(),
              builder: (context, snapshot) {
                if (!snapshot.hasData) {
                  return const Center(child: CircularProgressIndicator());
                }

                final circles = snapshot.data!;

                if (circles.isEmpty) {
                  return EmptyState(
                    message:
                        'لا حلقةَ مفعّلةٌ في الدورة الجارية، فلا تقريرَ يُبنى. '
                        'تُفعَّل الحلقاتُ من باب «الدورات وأوقات الدوام».',
                    icon: NzIcons.printer,
                    onRetry: deps.sync.syncNow,
                  );
                }

                final selected =
                    _courseCircleId ?? circles.first.courseCircleId;

                final circle = circles
                    .where((circle) => circle.courseCircleId == selected)
                    .firstOrNull;
                final range = _range ?? _defaultRange();
                final period = _kind == 'daily'
                    ? _Toolbar._date(_date)
                    : '${_Toolbar._date(range.start)} ← ${_Toolbar._date(range.end)}';

                return CollapsingHeader(
                  collapsed: (context, expand) => _SummaryStrip(
                    text: [
                      _KindSwitch.labels[_kind]!,
                      ?circle?.circleName,
                      period,
                    ].join(' · '),
                    onTap: expand,
                  ),
                  header: _Toolbar(
                    circles: circles,
                    kind: _kind,
                    courseCircleId: selected,
                    date: _date,
                    range: _range ?? _defaultRange(),
                    onKind: (value) => setState(() => _kind = value),
                    onCircle: (value) =>
                        setState(() => _courseCircleId = value),
                    onDate: (value) => setState(() => _date = value),
                    onRange: (value) => setState(() => _range = value),
                  ),
                  child: _Preview(
                    key: ValueKey(
                      '$_kind-$selected-$_date-${_range ?? _defaultRange()}',
                    ),
                    kind: _kind,
                    courseCircleId: selected,
                    date: _date,
                    range: range,
                    fileName: [
                      'تقرير',
                      _KindSwitch.labels[_kind]!,
                      ?circle?.circleName,
                      period,
                    ].join(' '),
                  ),
                );
              },
            ),
    );
  }

  /// آخرُ ثلاثين يوماً — مدّةُ تقرير النقاط المعتادة، وتُغيَّر بضغطة.
  DateTimeRange _defaultRange() => DateTimeRange(
    start: DateTime.now().subtract(const Duration(days: 29)),
    end: DateTime.now(),
  );
}

class _Toolbar extends StatelessWidget {
  const _Toolbar({
    required this.circles,
    required this.kind,
    required this.courseCircleId,
    required this.date,
    required this.range,
    required this.onKind,
    required this.onCircle,
    required this.onDate,
    required this.onRange,
  });

  final List<CircleStanding> circles;
  final String kind;
  final int courseCircleId;
  final DateTime date;
  final DateTimeRange range;
  final ValueChanged<String> onKind;
  final ValueChanged<int> onCircle;
  final ValueChanged<DateTime> onDate;
  final ValueChanged<DateTimeRange> onRange;

  @override
  Widget build(BuildContext context) {
    if (context.isCompact) {
      // الهاتف: النوعُ في سطر، والحلقةُ وتاريخُها في سطرٍ واحد تحته — لا ثلاثةُ أسطرٍ تأكل ثلثَ الشاشة.
      return Padding(
        padding: const EdgeInsets.fromLTRB(12, 8, 12, 10),
        child: Column(
          spacing: 8,
          children: [
            _KindSwitch(kind: kind, onKind: onKind),
            Row(
              spacing: 8,
              children: [
                Expanded(flex: 5, child: _circlePicker()),
                Expanded(flex: 4, child: _datePicker(context, short: true)),
              ],
            ),
          ],
        ),
      );
    }

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
      child: Wrap(
        spacing: 16,
        runSpacing: 12,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [
          _KindSwitch(kind: kind, onKind: onKind),
          SizedBox(width: 280, child: _circlePicker()),
          _datePicker(context),
        ],
      ),
    );
  }

  Widget _circlePicker() => DropdownButtonFormField<int>(
    initialValue: courseCircleId,
    isExpanded: true,
    decoration: const InputDecoration(
      labelText: 'الحلقة',
      border: OutlineInputBorder(),
      isDense: true,
    ),
    items: [
      for (final circle in circles)
        DropdownMenuItem(
          value: circle.courseCircleId,
          child: Text(
            '${circle.circleName} · ${circle.shiftName}',
            overflow: TextOverflow.ellipsis,
          ),
        ),
    ],
    onChanged: (value) => value == null ? null : onCircle(value),
  );

  /// يومٌ للتفقّد ومدّةٌ للنقاط. و[short] يُسقط السنةَ من المدّة فيسعها نصفُ عرض الهاتف.
  Widget _datePicker(BuildContext context, {bool short = false}) {
    String day(DateTime value) =>
        short ? '${value.day}/${value.month}' : _date(value);
    final first = DateTime(2024);
    final last = DateTime.now().add(const Duration(days: 1));

    return OutlinedButton.icon(
      onPressed: () async {
        if (kind == 'daily') {
          final picked = await showDatePicker(
            context: context,
            initialDate: date,
            firstDate: first,
            lastDate: last,
          );

          if (picked != null) {
            onDate(picked);
          }
        } else {
          final picked = await showDateRangePicker(
            context: context,
            initialDateRange: range,
            firstDate: first,
            lastDate: last,
          );

          if (picked != null) {
            onRange(picked);
          }
        }
      },
      icon: const NzIcon(NzIcons.calendar, size: 18),
      label: FittedBox(
        child: Text(
          kind == 'daily'
              ? _date(date)
              : '${day(range.start)} ← ${day(range.end)}',
        ),
      ),
    );
  }

  static String _date(DateTime value) =>
      '${value.year}/${value.month.toString().padLeft(2, '0')}/'
      '${value.day.toString().padLeft(2, '0')}';
}

/// ما اختير في سطرٍ نحيل حين تنطوي الأدواتُ عند التمرير — ولمستُه تعيدها.
class _SummaryStrip extends StatelessWidget {
  const _SummaryStrip({required this.text, required this.onTap});

  final String text;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Material(
      color: c.surfaceRaised,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
          child: Row(
            spacing: 8,
            children: [
              NzIcon(NzIcons.funnel, size: 16, color: c.bronzeInk),
              Expanded(
                child: Text(
                  text,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: NzType.label.copyWith(color: c.ink),
                ),
              ),
              NzIcon(NzIcons.chevronDown, size: 16, color: c.inkMuted),
            ],
          ),
        ),
      ),
    );
  }
}

/// المعاينةُ والطباعةُ والتصديرُ في مكوّنٍ واحد — [ReportPreview].
class _Preview extends StatelessWidget {
  const _Preview({
    super.key,
    required this.kind,
    required this.courseCircleId,
    required this.date,
    required this.range,
    required this.fileName,
  });

  final String kind;
  final int courseCircleId;
  final DateTime date;
  final DateTimeRange range;
  final String fileName;

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);

    return ReportPreview(
      fileName: fileName,
      build: () async {
        final fonts = await ReportFonts.load();
        final snapshot = deps.session.snapshot;
        final institute = snapshot?.institute.name ?? 'المعهد';

        if (kind == 'daily') {
          final report = await deps.stats.loadDailyReport(
            courseCircleId: courseCircleId,
            date: date,
          );

          final document = await ReportDocuments.daily(
            report: report!,
            fonts: fonts,
            instituteName: institute,
            institutePhone: snapshot?.institute.phone,
            // الشعارُ من مخزن الصور ولا يُنتظر بلا نهاية: يغيب فيظهر الاسمُ نصّاً والطباعةُ تمضي.
            instituteLogo: await ReportLogo.of(deps.media, snapshot?.institute),
            rows: report.exists ? await _sheetRows(deps) : const [],
            shiftTime: (await deps.circles.loadCircles())
                .where((circle) => circle.id == courseCircleId)
                .firstOrNull
                ?.shiftTimesOn(date),
          );

          return document.save();
        }

        final report = await deps.stats.loadPointsReport(
          courseCircleId: courseCircleId,
          from: range.start,
          to: range.end,
          // 🔑 قيمُ المعهد من اللقطة لا افتراضياتُ الحزمة — `institutes.settings`
          // جدولٌ لا يُزامَن، فلولا حملُها في `/bootstrap` لَخالف الرقمُ المطبوع
          // رقمَ اللوحة بلا أن يشكوَ أحد.
          points:
              deps.session.snapshot?.institute.points ?? const PointsSettings(),
          countLibrary: deps.session.snapshot?.libraryCountsInTotal ?? true,
          lessonPoints:
              deps.session.snapshot?.lessonPoints ??
              const {
                'present': 2.0,
                'late': 1.0,
                'excused': 0.0,
                'absent': 0.0,
              },
        );

        final document = await ReportDocuments.points(
          report: report!,
          fonts: fonts,
          instituteName: institute,
          institutePhone: snapshot?.institute.phone,
          instituteLogo: await ReportLogo.of(deps.media, snapshot?.institute),
        );

        return document.save();
      },
    );
  }

  /// صفوفُ كشف الحضور بما تعرضه اللوحةُ: الحالةُ والتسميعاتُ ونقاطُ اليوم والملاحظة (ودقائقُ التأخّر فيها).
  ///
  /// الكشفُ من [CircleRepository.loadSession] نفسِه الذي تتفقّد به الشاشةُ — فيحمل ما سُجّل على هذا الجهاز ولم
  /// يصل الخادمَ بعد — والنقاطُ من تقرير النقاط ليوم واحد، فيطابق مجموعُ الطالب ما تحسبه اللوحة (حضورٌ وتسميعٌ ويدوية).
  Future<List<DailySheetRow>> _sheetRows(AppDependencies deps) async {
    final circle = (await deps.circles.loadCircles())
        .where((row) => row.id == courseCircleId)
        .firstOrNull;

    if (circle == null) {
      return const [];
    }

    final session = await deps.circles.loadSession(
      circle: circle,
      date: date,
      graceMinutes: deps.session.graceMinutes,
    );

    final points = await deps.stats.loadPointsReport(
      courseCircleId: courseCircleId,
      from: date,
      to: date,
      points: deps.session.snapshot?.institute.points ?? const PointsSettings(),
      countLibrary: deps.session.snapshot?.libraryCountsInTotal ?? true,
      lessonPoints:
          deps.session.snapshot?.lessonPoints ??
          const {'present': 2.0, 'late': 1.0, 'excused': 0.0, 'absent': 0.0},
    );

    final totals = {
      for (final row in points?.rows ?? const <PointsReportRow>[])
        row.studentId: row.total,
    };

    return [
      for (final entry in session.roster)
        DailySheetRow(
          name: entry.fullName,
          status: entry.status,
          recitations: [
            for (final recitation in entry.recitations)
              '${_recitationLabel[recitation.type]}: ${recitation.rangeLabel}',
          ],
          points: totals[entry.studentId] ?? 0,
          note: [
            // فراغان قبل الرقم: `pdf` يُسقط الفراغَ الواحد بين الكلمة العربية والرقم اللاتيني فيلتصقان.
            if (entry.status == AttendanceStatus.late &&
                (entry.lateMinutes ?? 0) > 0)
              'تأخّر  ${entry.lateMinutes} دقيقة',
            if (entry.note != null && entry.note!.isNotEmpty) entry.note!,
          ].join(' · '),
        ),
    ];
  }

  static const Map<RecitationType, String> _recitationLabel = {
    RecitationType.hifz: 'حفظ',
    RecitationType.tilawah: 'تلاوة',
  };
}

/// نوعُ التقرير: كشفُ اليوم ونقاطُ الحلقة من الجهاز، والمخصّصُ من الخادم.
class _KindSwitch extends StatelessWidget {
  const _KindSwitch({required this.kind, required this.onKind});

  final String kind;
  final ValueChanged<String> onKind;

  static const labels = {
    'daily': 'تفقّدُ يوم',
    'points': 'النقاط',
    'custom': 'تقرير مخصّص',
  };

  @override
  Widget build(BuildContext context) {
    return SegmentedButton<String>(
      expandedInsets: context.isCompact ? EdgeInsets.zero : null,
      showSelectedIcon: false,
      segments: [
        for (final MapEntry(key: value, value: label) in labels.entries)
          ButtonSegment(value: value, label: Text(label)),
      ],
      selected: {kind},
      onSelectionChanged: (value) => onKind(value.first),
    );
  }
}

/// 🔄 1.1.0 — التقريرُ المخصّص: الكيان والنوع والمدّة والترتيب والتجميع، ثم معاينةُ المستند نفسِه الذي يُطبع.
///
/// من محرّك اللوحة على الخادم (`GET /admin/reports`)، فرقمُه رقمُها؛ ويحتاج اتصالاً ويقول ذلك إن انقطع.
class _CustomReportView extends StatefulWidget {
  const _CustomReportView({required this.onKind});

  final ValueChanged<String> onKind;

  @override
  State<_CustomReportView> createState() => _CustomReportViewState();
}

class _CustomReportViewState extends State<_CustomReportView> {
  var _criteria = const CustomReportCriteria();
  Future<CustomReport>? _report;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _report ??= _load();
  }

  Future<CustomReport> _load() =>
      AppScope.of(context).reports.loadCustomReport(_criteria)..ignore();

  void _update(CustomReportCriteria next) {
    setState(() {
      _criteria = next;
      _report = _load();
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
        width: compact ? (MediaQuery.sizeOf(context).width - 44) / 2 : 180,
        child: DropdownButtonFormField<String>(
          // المفتاحُ بالقيمة: منسدلٌ أُلغي اختيارُه يعود إلى ما كان.
          key: ValueKey('$label-$value'),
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

    return CollapsingHeader(
      collapsed: (context, expand) => _SummaryStrip(
        text: [
          CustomReportCriteria.types[_criteria.type],
          CustomReportCriteria.entities[_criteria.entity],
          _criteria.range == 'custom' && _criteria.from != null
              ? '${_Toolbar._date(_criteria.from!)} ← ${_Toolbar._date(_criteria.to!)}'
              : CustomReportCriteria.ranges[_criteria.range],
        ].nonNulls.join(' · '),
        onTap: expand,
      ),
      header: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
        child: Wrap(
          spacing: 12,
          runSpacing: 10,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            _KindSwitch(kind: 'custom', onKind: widget.onKind),
            select(
              'الكيان',
              _criteria.entity,
              CustomReportCriteria.entities,
              (value) => _update(_criteria.copyWith(entity: value)),
            ),
            select(
              'نوع التقرير',
              _criteria.type,
              CustomReportCriteria.types,
              (value) => _update(_criteria.copyWith(type: value)),
            ),
            select(
              'المدّة',
              _criteria.range,
              CustomReportCriteria.ranges,
              (value) => value == 'custom'
                  ? _pickRange()
                  : _update(_criteria.copyWith(range: value)),
            ),
            if (_criteria.range == 'custom' && _criteria.from != null)
              OutlinedButton.icon(
                onPressed: _pickRange,
                icon: const NzIcon(NzIcons.calendar, size: 18),
                label: Text(
                  '${_Toolbar._date(_criteria.from!)} ← ${_Toolbar._date(_criteria.to!)}',
                ),
              ),
            select(
              'الترتيب',
              _criteria.sort,
              CustomReportCriteria.sorts,
              (value) => _update(_criteria.copyWith(sort: value)),
            ),
            // الحلقاتُ صفوفُ التقرير نفسُها، فلا تُجمع بالحلقة.
            if (_criteria.entity == 'students')
              select(
                'التجميع',
                _criteria.group,
                CustomReportCriteria.groups,
                (value) => _update(_criteria.copyWith(group: value)),
              ),
          ],
        ),
      ),
      child: FutureBuilder<CustomReport>(
        future: _report,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            return EmptyState(
              message:
                  '${messageFor(snapshot.error!)}\nالتقريرُ المخصّص يُبنى على الخادم، فيحتاج اتصالاً.',
              icon: NzIcons.offline,
              onRetry: () => _update(_criteria),
            );
          }

          if (snapshot.connectionState != ConnectionState.done) {
            return const Center(child: CircularProgressIndicator());
          }

          return _CustomPreview(
            key: ValueKey(_criteria),
            report: snapshot.data!,
          );
        },
      ),
    );
  }

  Future<void> _pickRange() async {
    final now = DateTime.now();
    final picked = await showDateRangePicker(
      context: context,
      initialDateRange: _criteria.from == null
          ? DateTimeRange(
              start: now.subtract(const Duration(days: 6)),
              end: now,
            )
          : DateTimeRange(start: _criteria.from!, end: _criteria.to!),
      firstDate: DateTime(2024),
      lastDate: now.add(const Duration(days: 1)),
    );

    if (picked != null) {
      _update(
        _criteria.copyWith(range: 'custom', from: picked.start, to: picked.end),
      );
    } else if (mounted) {
      // أُلغي الاختيار: تبقى المدّةُ السابقة، ويعود المنسدلُ إليها.
      setState(() {});
    }
  }
}

class _CustomPreview extends StatelessWidget {
  const _CustomPreview({super.key, required this.report});

  final CustomReport report;

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);
    final name =
        'تقرير ${CustomReportCriteria.types[report.type] ?? report.type} ${CustomReportCriteria.entities[report.entity] ?? report.entity}';

    return ReportPreview(
      fileName: name,
      build: () async {
        final snapshot = deps.session.snapshot;
        final document = await ReportDocuments.custom(
          report: report,
          fonts: await ReportFonts.load(),
          instituteName: snapshot?.institute.name ?? 'المعهد',
          institutePhone: snapshot?.institute.phone,
          instituteLogo: await ReportLogo.of(deps.media, snapshot?.institute),
        );

        return document.save();
      },
    );
  }
}
