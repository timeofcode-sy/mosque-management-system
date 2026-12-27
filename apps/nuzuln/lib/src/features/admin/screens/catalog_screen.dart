import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/connected_action.dart';
import '../widgets/sync_bar.dart';

/// بنيةُ الدورة: الدوراتُ والدوامات — ✅ م.6.5. (🔄 1.1.0: والحلقاتُ انتقلت إلى بابها «الحلقات» بنموذجٍ واحد.)
///
/// **الشاشةُ الوحيدة في التطبيق التي تكتب متّصلةً** ([API.md §3.10.1]):
/// هي بنيةٌ يُبنى عليها لا حدثٌ يُسجَّل — الجلسةُ والتسجيلُ والتفقّد تُعلَّق كلُّها
/// على `course_circles`، ولو صُفَّت أوف-لاين لَصفَّ الجهازُ فوقها عشراتِ العمليات
/// ثم رُفض أصلُها فسقط ما فوقه. وتُهيَّأ مرّةً في الفصل من مكتب.
///
/// **والقراءةُ من drift** رغم ذلك: الجداولُ الثلاثة تُزامَن، فما يُكتب هنا يعود
/// في `sync/pull` — ولذلك لا `GET` في `CatalogController` أصلاً. وثمنُه أن
/// الأثرَ لا يظهر فوراً، فكلُّ كتابةٍ تُتبَع بمزامنةٍ فورية.
class CatalogScreen extends StatelessWidget {
  const CatalogScreen({super.key, this.showShifts = false});

  /// يُفتح على «أوقات الدوام» — خطوةُ «أضف دواماً» في «ابدأ هنا».
  final bool showShifts;

  @override
  Widget build(BuildContext context) {
    final session = AppScope.of(context).session;

    // الألسنةُ تُرشَّح بالصلاحيات كما تُرشَّح الأبواب: من يملك `shifts.manage`
    // ولا يملك `courses.manage` يرى الدوامات وحدها.
    final tabs = <(String, Widget)>[
      if (session.can('courses.manage')) ('الدورات', const _CoursesTab()),
      if (session.can('shifts.manage')) ('أوقات الدوام', const _ShiftsTab()),
    ];

    if (tabs.isEmpty) {
      return const Scaffold(
        body: EmptyState(
          message: 'لا تملك صلاحيةَ تهيئةِ بنية الدورة.',
          icon: NzIcons.lockClosed,
        ),
      );
    }

    return DefaultTabController(
      length: tabs.length,
      initialIndex: showShifts ? tabs.length - 1 : 0,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('الدورات وأوقات الدوام والحلقات'),
          actions: const [PhoneSyncAction()],
          bottom: TabBar(tabs: [for (final tab in tabs) Tab(text: tab.$1)]),
        ),
        body: TabBarView(children: [for (final tab in tabs) tab.$2]),
      ),
    );
  }
}

// ------------------------------------------------------------------ الدورات

class _CoursesTab extends StatelessWidget {
  const _CoursesTab();

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);

    return _TabBody<CourseView>(
      stream: deps.catalog.watchCourses(),
      emptyMessage:
          'لا دورات في هذا المعهد بعد.\nأنشئ الدورة الأولى لتبدأ الحلقات.',
      emptyIcon: NzIcons.calendar,
      onCreate: () => _edit(context),
      createLabel: 'دورة جديدة',
      itemBuilder: (context, course) => ListTile(
        title: Row(
          spacing: 8,
          children: [
            Flexible(child: Text(course.name)),
            if (course.isCurrent)
              const Chip(
                label: Text('الجارية', style: TextStyle(fontSize: 12)),
                padding: EdgeInsets.zero,
                visualDensity: VisualDensity.compact,
              ),
          ],
        ),
        subtitle: Text(
          '${_date(course.startsOn)}'
          '${course.endsOn == null ? '' : ' ← ${_date(course.endsOn!)}'}'
          ' · ${course.statusLabel}'
          ' · ${course.shiftsCount} دوام · ${course.circlesCount} حلقة',
        ),
        // الهاتف: الفعلان في قائمة — زرٌّ نصّيٌّ طويلٌ بجانب الاسم لا يسعه 360px.
        trailing: context.isCompact
            ? RowActionsMenu(
                actions: [
                  if (!course.isCurrent)
                    RowAction(
                      icon: NzIcons.checkCircle,
                      label: 'اجعلها الجارية',
                      onPressed: () => _activate(context, course),
                    ),
                  RowAction(
                    icon: NzIcons.edit,
                    label: 'تحرير الدورة',
                    onPressed: () => _edit(context, course),
                  ),
                  RowAction(
                    icon: NzIcons.copy,
                    label: 'نسخ من دورة أخرى',
                    onPressed: () => _clone(context, course),
                  ),
                ],
              )
            : Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  // «اجعلها الجارية» فعلٌ مستقلّ لأنه يُنزل الجاريةَ السابقة ويمسّ كلَّ
                  // شاشةٍ تشغيلية — فلا يُدسّ داخل زرِّ الحفظ.
                  if (!course.isCurrent)
                    TextButton(
                      onPressed: () => _activate(context, course),
                      child: const Text('اجعلها الجارية'),
                    ),
                  IconButton(
                    tooltip: 'نسخ من دورة أخرى',
                    icon: const NzIcon(NzIcons.copy, size: 18),
                    onPressed: () => _clone(context, course),
                  ),
                  IconButton(
                    tooltip: 'تحرير الدورة',
                    icon: const NzIcon(NzIcons.edit, size: 18),
                    onPressed: () => _edit(context, course),
                  ),
                ],
              ),
      ),
    );
  }

  /// بنيةُ دورةٍ سابقة إلى هذه: الدواماتُ والحلقاتُ وأساتذتُها، بلا طلابٍ ولا تفقّد.
  Future<void> _clone(BuildContext context, CourseView course) async {
    final catalog = AppScope.of(context).catalog;
    final others = [
      for (final other in await catalog.loadCourses())
        if (other.uuid != course.uuid) other,
    ];

    if (!context.mounted) {
      return;
    }

    final source = await showDialog<CourseView>(
      context: context,
      builder: (dialogContext) => SimpleDialog(
        title: Text('نسخ إلى «${course.name}»'),
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(24, 0, 24, 8),
            child: Text(
              others.isEmpty
                  ? 'لا دورةَ أخرى تُنسخ منها.'
                  : 'اختر الدورة التي تُنسخ منها الدواماتُ والحلقاتُ وأساتذتُها. ولا يُنسخ الطلابُ ولا التفقّد.',
            ),
          ),
          for (final other in others)
            SimpleDialogOption(
              onPressed: () => Navigator.of(dialogContext).pop(other),
              child: Text(other.name),
            ),
        ],
      ),
    );

    if (source == null || !context.mounted) {
      return;
    }

    await runConnected(
      context,
      () => catalog.cloneCourse(sourceUuid: source.uuid, targetUuid: course.uuid),
      success: 'نُسخت بنيةُ «${source.name}» إلى «${course.name}».',
    );
  }

  Future<void> _activate(BuildContext context, CourseView course) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('تغيير الدورة الجارية'),
        content: Text(
          'ستصير «${course.name}» الدورةَ الجارية، وتنزل الحاليةُ عن موضعها.\n'
          'وهذا يغيّر ما تعرضه شاشاتُ التفقّد والتسجيل في المعهد كلِّه.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('إلغاء'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('تأكيد'),
          ),
        ],
      ),
    );

    if (confirmed != true || !context.mounted) {
      return;
    }

    await runConnected(
      context,
      () => AppScope.of(context).catalog.activateCourse(course.uuid),
      success: 'صارت «${course.name}» الدورةَ الجارية.',
    );
  }

  Future<void> _edit(BuildContext context, [CourseView? course]) async {
    final name = TextEditingController(text: course?.name ?? '');
    var startsOn = course?.startsOn ?? DateTime.now();
    var endsOn = course?.endsOn;
    var status = course?.status ?? 'draft';

    final saved = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (dialogContext, setDialogState) => AlertDialog(
          title: Text(course == null ? 'دورة جديدة' : 'تحرير الدورة'),
          content: SizedBox(
            width: 460,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              spacing: 16,
              children: [
                TextField(
                  controller: name,
                  autofocus: true,
                  decoration: const InputDecoration(
                    labelText: 'اسم الدورة',
                    border: OutlineInputBorder(),
                  ),
                ),
                _DateField(
                  label: 'تبدأ في',
                  value: startsOn,
                  onChanged: (value) =>
                      setDialogState(() => startsOn = value ?? startsOn),
                ),
                _DateField(
                  label: 'تنتهي في (اختياري)',
                  value: endsOn,
                  clearable: true,
                  onChanged: (value) => setDialogState(() => endsOn = value),
                ),
                DropdownButtonFormField<String>(
                  initialValue: status,
                  decoration: const InputDecoration(
                    labelText: 'الحالة',
                    border: OutlineInputBorder(),
                  ),
                  items: const [
                    DropdownMenuItem(value: 'draft', child: Text('مسوّدة')),
                    DropdownMenuItem(value: 'active', child: Text('جارية')),
                    DropdownMenuItem(value: 'finished', child: Text('منتهية')),
                    DropdownMenuItem(value: 'archived', child: Text('مؤرشفة')),
                  ],
                  onChanged: (value) =>
                      setDialogState(() => status = value ?? status),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(dialogContext).pop(false),
              child: const Text('إلغاء'),
            ),
            FilledButton(
              onPressed: () => Navigator.of(dialogContext).pop(true),
              child: const Text('حفظ'),
            ),
          ],
        ),
      ),
    );

    if (saved != true || !context.mounted) {
      return;
    }

    await runConnected(
      context,
      () => AppScope.of(context).catalog.saveCourse(
        uuid: course?.uuid,
        name: name.text.trim(),
        startsOn: startsOn,
        endsOn: endsOn,
        status: status,
      ),
      success: 'حُفظت الدورة.',
    );
  }
}

// ----------------------------------------------------------------- الدوامات

class _ShiftsTab extends StatelessWidget {
  const _ShiftsTab();

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);

    return _TabBody<ShiftView>(
      stream: deps.catalog.watchShifts(),
      emptyMessage:
          'لا أوقات دوام في الدورة الجارية.\n'
          'الدوامُ هو ما يحدّد أيامَ الحلقة وساعتَها، ولا جلسةَ بلا دوام.',
      emptyIcon: NzIcons.clock,
      onCreate: () => _edit(context),
      createLabel: 'دوام جديد',
      itemBuilder: (context, shift) => ListTile(
        title: Text(shift.name),
        subtitle: Text(
          '${shift.timeLabel} · ${shift.weekdaysLabel}'
          ' · ${shift.circlesCount} حلقة',
        ),
        trailing: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            IconButton(
              tooltip: 'تحرير الدوام',
              icon: const NzIcon(NzIcons.edit, size: 18),
              onPressed: () => _edit(context, shift),
            ),
            IconButton(
              tooltip: 'حذف الدوام',
              icon: const NzIcon(NzIcons.trash, size: 18),
              onPressed: () => _delete(context, shift),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _delete(BuildContext context, ShiftView shift) async {
    final confirmed = await confirmAction(
      context,
      title: 'حذف الدوام',
      message: 'يُحذف دوام «${shift.name}». ولا يُحذف دوامٌ تعمل فيه حلقات.',
      confirmLabel: 'حذف',
      destructive: true,
    );

    if (!confirmed || !context.mounted) {
      return;
    }

    await runConnected(
      context,
      () => AppScope.of(context).catalog.deleteShift(shift.uuid),
      success: 'حُذف الدوام.',
    );
  }

  Future<void> _edit(BuildContext context, [ShiftView? shift]) async {
    final name = TextEditingController(text: shift?.name ?? '');
    var startsAt = shift?.startsAt ?? '08:00';
    var endsAt = shift?.endsAt ?? '10:00';
    // طرفا الدوام: ساعةٌ ثابتة (`null`) أو صلاةٌ بإزاحة — والنهايةُ قد تكون مدّةً بعد البداية.
    var startsAnchor = shift?.startsAnchor;
    var endsAnchor = shift?.endsAnchor;
    final startsOffset = TextEditingController(
      text: '${shift?.startsOffset ?? 0}',
    );
    final endsOffset = TextEditingController(text: '${shift?.endsOffset ?? 0}');
    final weekdays = {...?shift?.weekdays};

    final saved = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (dialogContext, setDialogState) => AlertDialog(
          title: Text(shift == null ? 'دوام جديد' : 'تحرير الدوام'),
          content: SizedBox(
            width: 460,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 16,
              children: [
                TextField(
                  controller: name,
                  autofocus: true,
                  decoration: const InputDecoration(
                    labelText: 'اسم الدوام',
                    border: OutlineInputBorder(),
                  ),
                ),
                Row(
                  spacing: 12,
                  children: [
                    Expanded(
                      child: _AnchorField(
                        label: 'يبدأ',
                        value: startsAnchor,
                        onChanged: (value) =>
                            setDialogState(() => startsAnchor = value),
                      ),
                    ),
                    Expanded(
                      child: startsAnchor == null
                          ? _TimeField(
                              label: 'الساعة',
                              value: startsAt,
                              onChanged: (value) =>
                                  setDialogState(() => startsAt = value),
                            )
                          : _MinutesField(
                              controller: startsOffset,
                              label: 'بعد الأذان بـ (دقيقة)',
                            ),
                    ),
                  ],
                ),
                Row(
                  spacing: 12,
                  children: [
                    Expanded(
                      child: _AnchorField(
                        label: 'ينتهي',
                        value: endsAnchor,
                        withDuration: true,
                        onChanged: (value) =>
                            setDialogState(() => endsAnchor = value),
                      ),
                    ),
                    Expanded(
                      child: switch (endsAnchor) {
                        null => _TimeField(
                          label: 'الساعة',
                          value: endsAt,
                          onChanged: (value) =>
                              setDialogState(() => endsAt = value),
                        ),
                        ShiftRule.duration => _MinutesField(
                          controller: endsOffset,
                          label: 'المدة (دقيقة)',
                        ),
                        _ => _MinutesField(
                          controller: endsOffset,
                          label: 'بعد الأذان بـ (دقيقة)',
                        ),
                      },
                    ),
                  ],
                ),
                Text(
                  'المواقيت محسوبةٌ على مواقيت وزارة الأوقاف، فيتبدّل الدوامُ المربوط بالصلاة كلَّ يوم. '
                  'وبعد الإقامة: أضف مدّتها إلى الإزاحة.',
                  style: Theme.of(dialogContext).textTheme.bodySmall,
                ),
                const Text('أيام الدوام'),
                Wrap(
                  spacing: 8,
                  children: [
                    for (var day = 0; day < 7; day++)
                      FilterChip(
                        label: Text(ShiftView.weekdayName(day)),
                        selected: weekdays.contains(day),
                        onSelected: (value) => setDialogState(
                          () =>
                              value ? weekdays.add(day) : weekdays.remove(day),
                        ),
                      ),
                  ],
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(dialogContext).pop(false),
              child: const Text('إلغاء'),
            ),
            FilledButton(
              // يومٌ واحدٌ على الأقل — الخادم يشترطه (`weekdays.min:1`)، وقولُه
              // هنا أرخص من رحلةٍ تعود بـ422.
              onPressed: weekdays.isEmpty
                  ? null
                  : () => Navigator.of(dialogContext).pop(true),
              child: const Text('حفظ'),
            ),
          ],
        ),
      ),
    );

    if (saved != true || !context.mounted) {
      return;
    }

    await runConnected(
      context,
      () => AppScope.of(context).catalog.saveShift(
        uuid: shift?.uuid,
        courseUuid: shift?.courseUuid,
        name: name.text.trim(),
        startsAt: startsAt,
        endsAt: endsAt,
        startsAnchor: startsAnchor,
        startsOffset: int.tryParse(startsOffset.text.trim()) ?? 0,
        endsAnchor: endsAnchor,
        endsOffset: int.tryParse(endsOffset.text.trim()) ?? 0,
        weekdays: weekdays.toList()..sort(),
      ),
      success: 'حُفظ الدوام.',
    );
  }
}

// ------------------------------------------------------------- بناءٌ مشترك

class _TabBody<T> extends StatelessWidget {
  const _TabBody({
    required this.stream,
    required this.emptyMessage,
    required this.emptyIcon,
    required this.onCreate,
    required this.createLabel,
    required this.itemBuilder,
  });

  final Stream<List<T>> stream;
  final String emptyMessage;
  final String emptyIcon;
  final VoidCallback onCreate;
  final String createLabel;
  final Widget Function(BuildContext, T) itemBuilder;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      floatingActionButton: FloatingActionButton.extended(
        onPressed: onCreate,
        icon: const NzIcon(NzIcons.plus),
        label: Text(createLabel),
      ),
      body: StreamBuilder<List<T>>(
        stream: stream,
        builder: (context, snapshot) {
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }

          final rows = snapshot.data!;

          if (rows.isEmpty) {
            return EmptyState(message: emptyMessage, icon: emptyIcon);
          }

          return ListView.separated(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
            itemCount: rows.length,
            separatorBuilder: (_, _) => const Divider(height: 1),
            itemBuilder: (context, index) => itemBuilder(context, rows[index]),
          );
        },
      ),
    );
  }
}

class _DateField extends StatelessWidget {
  const _DateField({
    required this.label,
    required this.value,
    required this.onChanged,
    this.clearable = false,
  });

  final String label;
  final DateTime? value;
  final ValueChanged<DateTime?> onChanged;
  final bool clearable;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: () async {
        final picked = await showDatePicker(
          context: context,
          initialDate: value ?? DateTime.now(),
          firstDate: DateTime(2020),
          lastDate: DateTime(2100),
        );

        if (picked != null) {
          onChanged(picked);
        }
      },
      child: InputDecorator(
        decoration: InputDecoration(
          labelText: label,
          border: const OutlineInputBorder(),
          suffixIcon: clearable && value != null
              ? IconButton(
                  icon: const NzIcon(NzIcons.close, size: 18),
                  onPressed: () => onChanged(null),
                )
              : const NzIcon(NzIcons.calendar, size: 18),
        ),
        child: Text(value == null ? '—' : _date(value!)),
      ),
    );
  }
}

/// طريقةُ طرف الدوام: ساعةٌ ثابتة، أو صلاة، أو (للنهاية) مدّةٌ بعد البداية.
class _AnchorField extends StatelessWidget {
  const _AnchorField({
    required this.label,
    required this.value,
    required this.onChanged,
    this.withDuration = false,
  });

  final String label;
  final String? value;
  final bool withDuration;
  final ValueChanged<String?> onChanged;

  @override
  Widget build(BuildContext context) {
    return DropdownButtonFormField<String?>(
      initialValue: value,
      isExpanded: true,
      decoration: InputDecoration(
        labelText: label,
        border: const OutlineInputBorder(),
      ),
      items: [
        const DropdownMenuItem(value: null, child: Text('ساعة ثابتة')),
        if (withDuration)
          const DropdownMenuItem(
            value: ShiftRule.duration,
            child: Text('بعد مدّةٍ من البداية'),
          ),
        for (final anchor in PrayerAnchor.values)
          DropdownMenuItem(value: anchor.name, child: Text(anchor.label)),
      ],
      onChanged: onChanged,
    );
  }
}

/// دقائقُ الإزاحة أو المدة — سالبةٌ قبل الأذان.
class _MinutesField extends StatelessWidget {
  const _MinutesField({required this.controller, required this.label});

  final TextEditingController controller;
  final String label;

  @override
  Widget build(BuildContext context) {
    return TextField(
      controller: controller,
      keyboardType: const TextInputType.numberWithOptions(signed: true),
      decoration: InputDecoration(
        labelText: label,
        border: const OutlineInputBorder(),
      ),
    );
  }
}

class _TimeField extends StatelessWidget {
  const _TimeField({
    required this.label,
    required this.value,
    required this.onChanged,
  });

  /// `HH:MM` أو `HH:MM:SS` — والمعروضُ والمرسَل `HH:MM`.
  final String value;
  final String label;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) {
    final parts = value.split(':');
    final time = TimeOfDay(
      hour: int.tryParse(parts.first) ?? 8,
      minute: parts.length > 1 ? (int.tryParse(parts[1]) ?? 0) : 0,
    );

    return InkWell(
      onTap: () async {
        final picked = await showTimePicker(
          context: context,
          initialTime: time,
        );

        if (picked != null) {
          onChanged(
            '${picked.hour.toString().padLeft(2, '0')}:'
            '${picked.minute.toString().padLeft(2, '0')}',
          );
        }
      },
      child: InputDecorator(
        decoration: InputDecoration(
          labelText: label,
          border: const OutlineInputBorder(),
          suffixIcon: const NzIcon(NzIcons.clock, size: 18),
        ),
        child: Text(
          '${time.hour.toString().padLeft(2, '0')}:'
          '${time.minute.toString().padLeft(2, '0')}',
        ),
      ),
    );
  }
}

String _date(DateTime value) =>
    '${value.year}/${value.month.toString().padLeft(2, '0')}/'
    '${value.day.toString().padLeft(2, '0')}';
