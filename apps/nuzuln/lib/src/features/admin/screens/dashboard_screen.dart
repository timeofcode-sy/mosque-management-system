import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../config.dart';
import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../shell/destinations.dart';
import '../shell/shell_controller.dart';
import '../widgets/sync_bar.dart';
import 'catalog_screen.dart';
import 'students_screen.dart';

/// داشبورد المعهد — ✅ م.6.6، **محسوبٌ على الجهاز** من الصفوف المتزامنة.
///
/// وهو أوّلُ ما يفتحه المشرفُ كلَّ صباح، فقُدِّم على الأبواب كلِّها في القائمة.
/// وسؤالُه واحد: **«أين وصل اليومُ في المعهد؟»** — وهو نظيرُ `attendance_hub`
/// في م.6.4 مرفوعاً من الحلقة إلى المعهد كلِّه.
///
/// **ولا طلبَ شبكةٍ واحد فيه:** `circle_daily_stats` جدولٌ خادميٌّ لا يُزامَن،
/// وأرقامُه تُحسب هنا من `attendances` عبر [StatsRepository]. فيُفتح والشبكةُ
/// مقطوعة كما تُفتح شاشةُ التفقّد.
class DashboardScreen extends StatelessWidget {
  const DashboardScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('الصفحة الرئيسية'),
        actions: [
          const PhoneSyncAction(),
          // على الهاتف «زامن الآن» في ورقة زرّ المزامنة، فلا يتكرّر الفعلُ أيقونتين متجاورتين.
          if (!AdminConfig.isPhone)
            AdaptiveAction(
              icon: NzIcons.review,
              label: 'مزامنة الآن',
              onPressed: deps.sync.syncNow,
            ),
        ],
      ),
      body: StreamBuilder<InstituteOverview>(
        stream: deps.stats.watchOverview(),
        builder: (context, snapshot) {
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }

          final overview = snapshot.data!;
          final compact = context.isCompact;

          return ListView(
            padding: const EdgeInsets.all(16),
            children: [
              // الحديثُ الذي سُمّي منه النظامُ في رأس الرئيسيّة، بعرض الصفحة كبقيّة بطاقاتها.
              const HomeHadith(padding: EdgeInsets.zero),
              const SizedBox(height: 16),
              // ✅ م.11.8a — «ابدأ هنا» للمدير حتى يكتمل معهدُه الجديد.
              if (deps.session.can('settings.manage'))
                OnboardingCard(
                  // ما سُجّل بعد فتح الرئيسية (دورةٌ فُعّلت، طالبٌ أُضيف) يعيد قراءةَ الخطوات.
                  revision:
                      '${overview.counters.students}|${overview.counters.circles}|${overview.counters.teachers}'
                      '|${overview.hasCurrentCourse}|${overview.todayRate == null}',
                ),
              _Counters(overview: overview),
              const SizedBox(height: 16),
              if (!overview.hasCurrentCourse)
                // معهدٌ بلا دورةٍ جارية لا كشفَ له — ولا معنى لرسم صفرٍ عنه.
                const EmptyState(
                  message:
                      'لا دورةَ جاريةٌ في هذا المعهد بعد. تُهيَّأ الدورةُ وأوقاتُ دوامها '
                      'وحلقاتُها من باب «الدورات وأوقات الدوام»، ثم تظهر أرقامُها هنا.',
                  icon: NzIcons.calendar,
                )
              else ...[
                // على الهاتف بطاقةٌ تحت بطاقة: عمودا المنحنى والتوزيع لا يسعهما 360px.
                if (compact) ...[
                  _TrendCard(
                    trend: overview.trend,
                    todayRate: overview.todayRate,
                  ),
                  const SizedBox(height: 16),
                  _BreakdownCard(breakdown: overview.breakdown),
                ] else
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: 16,
                    children: [
                      Expanded(
                        flex: 3,
                        child: _TrendCard(
                          trend: overview.trend,
                          todayRate: overview.todayRate,
                        ),
                      ),
                      Expanded(
                        flex: 2,
                        child: _BreakdownCard(breakdown: overview.breakdown),
                      ),
                    ],
                  ),
                const SizedBox(height: 16),
                _StandingsCard(standings: overview.standings),
              ],
              if (deps.session.can('badges.award') ||
                  deps.session.can('badges.manage'))
                const _HonourWallCard(),
            ],
          );
        },
      ),
    );
  }
}

/// ✅ م.11.8a — «ابدأ هنا»: خطواتُ المعهد الجديد حتى أوّل تفقّد، من الخادم (`/admin/institute/onboarding`).
///
/// تُقرأ مرّةً عند فتح الرئيسيّة؛ وبلا شبكةٍ أو بعد اكتمال الخطوات لا تُرسم شيئاً — الرئيسيّةُ تُفتح بلا شبكة كما كانت.
class OnboardingCard extends StatefulWidget {
  const OnboardingCard({super.key, this.revision});

  /// تتغيّر فتُقرأ الخطواتُ من جديد.
  final Object? revision;

  /// بابُ كلِّ خطوة في القائمة — وخطوةٌ لا يعرفها هذا الإصدار تُعرض بلا ضغط.
  static const Map<String, String> doors = {
    'course': 'catalog',
    'shifts': 'catalog',
    'circles': 'circles',
    'teachers': 'teachers',
    'students': 'students',
    'attendance': 'attendance',
  };

  @override
  State<OnboardingCard> createState() => _OnboardingCardState();
}

class _OnboardingCardState extends State<OnboardingCard> {
  List<OnboardingStep> _steps = const [];
  bool _asked = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();

    if (!_asked) {
      _asked = true;
      _load();
    }
  }

  @override
  void didUpdateWidget(OnboardingCard old) {
    super.didUpdateWidget(old);

    if (old.revision != widget.revision) {
      _load();
    }
  }

  Future<void> _load() async {
    try {
      final steps = await AppScope.of(context).admin.loadOnboarding();

      if (mounted) {
        setState(() => _steps = steps);
      }
    } on Object {
      // بلا شبكةٍ يبقى ما قُرئ آخرَ مرّة، ولا شيءَ إن لم يُقرأ بعد.
    }
  }

  /// يفتح شاشةَ الخطوة فوق الرئيسية: الرجوعُ منها يعيد المديرَ إلى قائمته وقد عُلّم ما أنجزه.
  Future<void> _open(OnboardingStep step, DesktopSection section) async {
    await Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: step.key == 'shifts'
            ? (_) => const CatalogScreen(showShifts: true)
            : section.builder,
      ),
    );

    if (mounted) {
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final steps = _steps;

    if (steps.isEmpty) {
      return const SizedBox.shrink();
    }

    final done = steps.where((step) => step.done).length;
    final doors = {
      for (final section in visibleSections(
        AppScope.of(context).session.snapshot,
      ))
        section.id: section,
    };

    return Padding(
      padding: const EdgeInsets.only(bottom: 16),
      child: Card(
        key: const ValueKey('onboarding'),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      'ابدأ هنا',
                      style: Theme.of(context).textTheme.titleMedium,
                    ),
                  ),
                  Text(
                    '$done من ${steps.length}',
                    style: NzType.caption.copyWith(color: context.nz.inkMuted),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              for (final (index, step) in steps.indexed)
                ListTile(
                  key: ValueKey('onboarding-${step.key}'),
                  contentPadding: const EdgeInsets.symmetric(horizontal: 4),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(NzRadius.sm),
                  ),
                  onTap: switch (doors[OnboardingCard.doors[step.key]]) {
                    final section? => () => _open(step, section),
                    null => null,
                  },
                  trailing: doors.containsKey(OnboardingCard.doors[step.key])
                      ? NzIcon(
                          NzIcons.chevronLeft,
                          size: 18,
                          color: context.nz.inkMuted,
                        )
                      : null,
                  // رقمُ الخطوة قبل إنجازها: علامةُ صحٍّ باهتة كانت تُقرأ «تمّت».
                  leading: SizedBox.square(
                    dimension: 24,
                    child: Center(
                      child: step.done
                          ? NzIcon(
                              NzIcons.checkCircle,
                              size: 20,
                              color: context.nz.success,
                            )
                          : Text(
                              '${index + 1}',
                              style: NzType.title.copyWith(
                                color: context.nz.bronzeInk,
                              ),
                            ),
                    ),
                  ),
                  title: Text(
                    step.title,
                    style: step.done
                        ? const TextStyle(
                            decoration: TextDecoration.lineThrough,
                          )
                        : null,
                  ),
                  subtitle: step.done ? null : Text(step.hint),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Counters extends StatelessWidget {
  const _Counters({required this.overview});

  final InstituteOverview overview;

  @override
  Widget build(BuildContext context) {
    final shell = ShellController.maybeOf(context);
    final deps = AppScope.of(context);
    final counters = overview.counters;
    final today = overview.todayRate;
    final last = overview.trend.where((point) => point.rate != null).lastOrNull;

    /// 🔄 1.1.0 — البطاقةُ تفتح بابَها إن كان صاحبُ الحساب يراه، وإلا بقيت رقماً.
    VoidCallback? door(String id) {
      final visible = desktopSections.any(
        (section) =>
            section.id == id && section.isVisibleTo(deps.session.snapshot),
      );

      return shell == null || !visible ? null : () => shell.open(id);
    }

    // أربعٌ في صفٍّ على الشاشة العريضة، واثنتان في صفٍّ على الهاتف.
    return StatGrid(
      // حضورُ اليوم أهمُّ أرقام الإدارة تربوياً: به يُعرف أن الطلاب في حلقاتهم، وما عداه أعدادٌ لا تتبدّل كلَّ يوم.
      featured: overview.hasCurrentCourse
          ? StatCard(
              key: const ValueKey('featured-attendance'),
              featured: true,
              value: today == null ? '—' : _percent(today),
              label: 'نسبة حضور اليوم',
              icon: NzIcons.attendance,
              hint: today != null
                  ? null
                  : last == null
                  ? 'لم يُسجَّل تفقّدٌ بعد'
                  : 'لم يُسجَّل تفقّدُ اليوم بعد · آخرُ يوم ${last.date.day}/${last.date.month}: ${_percent(last.rate)}',
              onTap: door('attendance'),
            )
          : null,
      children: [
        StatCard(
          value: '${counters.students}',
          label: 'طالبٌ في المعهد',
          icon: NzIcons.certificate,
          onTap: door('students'),
        ),
        StatCard(
          value: '${counters.enrolled}',
          label: 'مسجَّلٌ في الدورة الجارية',
          icon: NzIcons.attendance,
          // يفتح الطلابَ الذين لم يُسجَّلوا في حلقةٍ بعد: هم ما ينتظر المشرفَ من هذا الرقم.
          onTap: door('students') != null
              ? () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => const StudentsScreen(
                      initialFilters: StudentFilters(
                        circle: StudentFilters.noCircle,
                      ),
                    ),
                  ),
                )
              : null,
        ),
        StatCard(
          value: '${counters.circles}',
          label: 'حلقةٌ مفعّلة',
          icon: NzIcons.halaqa,
          onTap: door('circles'),
        ),
        StatCard(
          value: '${counters.teachers}',
          label: 'أستاذاً',
          icon: NzIcons.user,
          onTap: door('teachers'),
        ),
      ],
    );
  }
}

/// منحنى أسبوعين — أعمدةٌ لا خطّ، لأن الأيام منفصلةٌ لا متّصلة.
///
/// **واليومُ بلا جلسةٍ فراغٌ لا عمودٌ بطول صفر**: العطلةُ ليست يومَ حضورٍ سيّئاً،
/// ولو رُسمت صفراً لَقرأ المشرفُ منحنىً يهبط كلَّ جمعة.
class _TrendCard extends StatelessWidget {
  const _TrendCard({required this.trend, required this.todayRate});

  final List<TrendPoint> trend;
  final double? todayRate;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final measured = trend.where((point) => point.rate != null);

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 12,
          children: [
            Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 12,
              runSpacing: 4,
              children: [
                Text('حضورُ آخر أسبوعين', style: theme.textTheme.titleMedium),
                Text(
                  todayRate == null
                      // «لم تُقَس» خبرٌ غيرُ «قِيست فكانت صفراً» — والفرقُ بينهما
                      // هو الفرقُ بين يومٍ لم يبدأ ويومٍ غاب فيه الجميع.
                      ? 'اليوم: لم يُسجَّل تفقّدٌ بعد'
                      : 'اليوم: ${_percent(todayRate)}',
                  style: theme.textTheme.labelLarge,
                ),
              ],
            ),
            if (measured.isEmpty)
              Text(
                'لا صفَّ حضورٍ في هذه المدّة بعد.',
                style: theme.textTheme.bodySmall,
              )
            else
              SizedBox(
                height: 140,
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    for (final point in trend)
                      Expanded(child: _TrendBar(point: point)),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _TrendBar extends StatelessWidget {
  const _TrendBar({required this.point});

  final TrendPoint point;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final rate = point.rate;

    return Tooltip(
      message: rate == null
          ? '${point.date.day}/${point.date.month} — لا جلسة'
          : '${point.date.day}/${point.date.month} — ${_percent(rate)}'
                ' في ${point.sessions} جلسة',
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 2),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.end,
          children: [
            if (rate != null)
              Container(
                height: 8 + rate / 100 * 100,
                decoration: BoxDecoration(
                  color: scheme.primary,
                  borderRadius: const BorderRadius.vertical(
                    top: Radius.circular(4),
                  ),
                ),
              )
            else
              // فراغٌ موسوم: خطٌّ رفيعٌ يقول «هنا يومٌ لم يُقَس» بدل عمودٍ يكذب.
              Container(height: 2, color: scheme.outlineVariant),
            const SizedBox(height: 4),
            // سطرٌ واحد ولو ضاق العمود (14 عموداً في 300px على الهاتف): «10» لا تنكسر رقمين.
            Text(
              '${point.date.day}',
              maxLines: 1,
              softWrap: false,
              overflow: TextOverflow.visible,
              style: const TextStyle(fontSize: 12),
            ),
          ],
        ),
      ),
    );
  }
}

/// 🔄 1.1.0 — توزيعُ الحالات حلقةً دائرية ([AttendanceDonut]) بألوان الحالات ومفتاحها، لا قائمةَ أرقام.
class _BreakdownCard extends StatelessWidget {
  const _BreakdownCard({required this.breakdown});

  final StatusBreakdown breakdown;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 16,
          children: [
            Text('توزيعُ الحالات', style: theme.textTheme.titleMedium),
            AttendanceDonut(
              counts: {
                NzAttendance.present: breakdown.countOf(
                  AttendanceStatus.present,
                ),
                NzAttendance.late: breakdown.countOf(AttendanceStatus.late),
                NzAttendance.excused: breakdown.countOf(
                  AttendanceStatus.excused,
                ),
                NzAttendance.absent: breakdown.countOf(AttendanceStatus.absent),
              },
            ),
          ],
        ),
      ),
    );
  }
}

class _StandingsCard extends StatelessWidget {
  const _StandingsCard({required this.standings});

  final List<CircleStanding> standings;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    if (standings.isEmpty) {
      return const EmptyState(
        message: 'لا حلقةَ مفعّلةٌ في الدورة الجارية بعد.',
        icon: NzIcons.halaqa,
      );
    }

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 8,
          children: [
            Text(
              'ترتيبُ الحلقات في دوامها',
              style: theme.textTheme.titleMedium,
            ),
            Text(
              'الترتيبُ داخلَ كل دوامٍ على حدة — حلقةُ الفجر لا تُقاس بحلقة العصر.',
              style: theme.textTheme.bodySmall,
            ),
            // 🔄 1.1.0 — كلُّ دوامٍ بعنوانه وجدولِه، لا جدولٌ واحد تختلط فيه رتبُ الدوامات.
            for (final entry in _byShift().entries) ...[
              const SizedBox(height: 8),
              Row(
                spacing: 8,
                children: [
                  NzTag(entry.key, bronze: true),
                  Text(
                    '${entry.value.length} حلقة',
                    style: theme.textTheme.bodySmall?.copyWith(
                      color: context.nz.inkMuted,
                    ),
                  ),
                ],
              ),
              _shiftTable(context, entry.value),
            ],
          ],
        ),
      ),
    );
  }

  /// بترتيب الاستعلام (الدوامُ ثم الرتبة)، فيبقى ترتيبُ الدوامات كما في القائمة.
  Map<String, List<CircleStanding>> _byShift() {
    final shifts = <String, List<CircleStanding>>{};

    for (final row in standings) {
      shifts.putIfAbsent(row.shiftName, () => []).add(row);
    }

    return shifts;
  }

  Widget _shiftTable(BuildContext context, List<CircleStanding> rows) {
    if (context.isCompact) {
      // سبعةُ أعمدةٍ لا يسعها الهاتف: صفٌّ لكل حلقة، رتبتُها ونسبتُها على طرفيه.
      return Column(
        children: [for (final row in rows) _StandingTile(row: row)],
      );
    }

    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: DataTable(
        columnSpacing: 28,
        columns: const [
          DataColumn(label: Text('#')),
          DataColumn(label: Text('الحلقة')),
          DataColumn(label: Text('الأساتذة')),
          DataColumn(label: Text('الطلاب')),
          DataColumn(label: Text('الجلسات')),
          DataColumn(label: Text('النسبة')),
        ],
        rows: [
          for (final row in rows)
            DataRow(
              cells: [
                DataCell(Text(row.rank?.toString() ?? '—')),
                DataCell(Text(row.circleName)),
                DataCell(Text(row.teachersLabel)),
                DataCell(Text('${row.studentsCount}')),
                DataCell(Text('${row.sessionsCount}')),
                DataCell(
                  Text(
                    // حلقةٌ بلا صفِّ حضورٍ واحد لا تُرسم صفراً: لم تُقَس
                    // بعد، وهي ليست أسوأَ من حلقةٍ غاب طلابُها.
                    row.rate == null ? 'لم تُقَس' : _percent(row.rate),
                  ),
                ),
              ],
            ),
        ],
      ),
    );
  }
}

class _StandingTile extends StatelessWidget {
  const _StandingTile({required this.row});

  final CircleStanding row;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: NzSpace.s2),
      child: Row(
        spacing: NzSpace.s3,
        children: [
          Container(
            width: 32,
            height: 32,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: c.bronzeSoft,
              borderRadius: BorderRadius.circular(NzRadius.sm),
            ),
            child: Text(
              row.rank?.toString() ?? '—',
              style: NzType.label.copyWith(
                color: c.bronzeInk,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  row.circleName,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: NzType.body.copyWith(
                    color: c.ink,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                Text(
                  [
                    '${row.studentsCount} طالباً',
                    '${row.sessionsCount} جلسة',
                  ].join(' · '),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: NzType.caption.copyWith(color: c.inkMuted),
                ),
              ],
            ),
          ),
          Text(
            row.rate == null ? 'لم تُقَس' : _percent(row.rate),
            style: NzType.label.copyWith(
              fontSize: 14,
              color: c.ink,
              fontWeight: FontWeight.w700,
            ),
          ),
        ],
      ),
    );
  }
}

String _percent(double? value) =>
    value == null ? '—' : '${value.toStringAsFixed(1)}%';

/// جدارُ شرف المعهد لآخر أسبوعٍ أُغلق — م.10.4. هو وحده في الرئيسية من الشبكة لا من المخزن
/// (الأوسمةُ تُحسب في الخادم)، فإن تعذّر أو كان الجدارُ فارغاً غاب ولم يشغل الرئيسيةَ بخطأ.
class _HonourWallCard extends StatefulWidget {
  const _HonourWallCard();

  @override
  State<_HonourWallCard> createState() => _HonourWallCardState();
}

class _HonourWallCardState extends State<_HonourWallCard> {
  late final Future<HonourWall?> _wall = AppScope.of(context).library
      .honourWall()
      .then<HonourWall?>((wall) => wall, onError: (_) => null);

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<HonourWall?>(
      future: _wall,
      builder: (context, snapshot) {
        final wall = snapshot.data;

        if (wall == null || wall.entries.isEmpty) {
          return const SizedBox.shrink();
        }

        return Padding(
          padding: const EdgeInsets.only(top: 16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 8,
            children: [
              Text(
                'جدارُ الشرف',
                style: Theme.of(context).textTheme.titleMedium,
              ),
              HonourWallPanel(
                from: DateTime.tryParse(wall.from ?? ''),
                to: DateTime.tryParse(wall.to ?? ''),
                lines: [
                  for (final entry in wall.entries)
                    (
                      student: entry.student ?? '—',
                      badge: entry.badge,
                      icon: entry.icon,
                      tier: entry.tier,
                      scope: entry.scope,
                    ),
                ],
              ),
            ],
          ),
        );
      },
    );
  }
}
