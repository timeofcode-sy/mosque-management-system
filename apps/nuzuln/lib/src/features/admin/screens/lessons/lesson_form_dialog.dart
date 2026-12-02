import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../di/app_scope.dart';

/// ✅ م.12.4 — استمارةُ الدرس الجماعي: العنوانُ والتصنيف والمُلقي والمكان، والجمهورُ (كل المعهد أو حلقات)، والموعدُ
/// (لمرة واحدة أو أسبوعي بأيامه)، والوقت، ونقاطٌ خاصة اختيارية. تُحفظ عبر REST (`/admin/lessons`) ثم يُزامَن الجهاز.
///
/// يعيد `true` إن حُفظ الدرسُ أو حُذف.
Future<bool> showLessonForm(BuildContext context, {LessonView? lesson}) async {
  final saved = await showDialog<bool>(
    context: context,
    builder: (_) => _LessonFormDialog(lesson: lesson),
  );

  return saved ?? false;
}

class _LessonFormDialog extends StatefulWidget {
  const _LessonFormDialog({this.lesson});

  final LessonView? lesson;

  @override
  State<_LessonFormDialog> createState() => _LessonFormDialogState();
}

class _LessonFormDialogState extends State<_LessonFormDialog> {
  late final _title = TextEditingController(text: widget.lesson?.title);
  late final _presenter = TextEditingController(text: widget.lesson?.presenterName);
  late final _location = TextEditingController(text: widget.lesson?.location);
  late final Map<String, TextEditingController> _points = {
    for (final status in const ['present', 'late', 'excused', 'absent'])
      status: TextEditingController(text: _pointText(widget.lesson?.points?[status])),
  };

  late String? _categoryUuid = widget.lesson?.categoryUuid;
  late bool _wholeInstitute = widget.lesson?.forWholeInstitute ?? true;
  late bool _includeUnassigned = widget.lesson?.includeUnassigned ?? true;
  late final Set<String> _circles = {...?widget.lesson?.circleUuids};
  late bool _weekly = widget.lesson?.weekly ?? false;
  late final Set<int> _weekdays = {...?widget.lesson?.weekdays};
  late DateTime _startsOn = widget.lesson?.startsOn ?? DateTime.now();
  late DateTime? _endsOn = widget.lesson?.endsOn;
  late String? _startTime = widget.lesson?.startTime;
  late String? _endTime = widget.lesson?.endTime;
  late bool _active = widget.lesson?.isActive ?? true;

  List<CircleRow> _allCircles = const [];
  bool _saving = false;
  String? _error;

  static const _weekdayNames = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();

    if (_allCircles.isEmpty) {
      AppScope.of(context).lessons.loadActiveCircles().then((circles) {
        if (mounted) setState(() => _allCircles = circles);
      });
    }
  }

  @override
  void dispose() {
    for (final controller in [_title, _presenter, _location, ..._points.values]) {
      controller.dispose();
    }
    super.dispose();
  }

  static String _pointText(double? value) => value == null ? '' : (value == value.roundToDouble() ? '${value.toInt()}' : '$value');

  static String _iso(DateTime value) =>
      '${value.year.toString().padLeft(4, '0')}-${value.month.toString().padLeft(2, '0')}-${value.day.toString().padLeft(2, '0')}';

  Future<void> _pickDate({required bool end}) async {
    final picked = await showDatePicker(
      context: context,
      initialDate: end ? (_endsOn ?? _startsOn) : _startsOn,
      firstDate: DateTime(2024),
      lastDate: DateTime.now().add(const Duration(days: 730)),
    );

    if (picked != null) {
      setState(() => end ? _endsOn = picked : _startsOn = picked);
    }
  }

  Future<void> _pickTime({required bool end}) async {
    final current = end ? _endTime : _startTime;
    final parts = (current ?? '17:00').split(':');
    final picked = await showTimePicker(
      context: context,
      initialTime: TimeOfDay(hour: int.tryParse(parts.first) ?? 17, minute: int.tryParse(parts.last) ?? 0),
    );

    if (picked != null) {
      final text = '${picked.hour.toString().padLeft(2, '0')}:${picked.minute.toString().padLeft(2, '0')}';
      setState(() => end ? _endTime = text : _startTime = text);
    }
  }

  Future<void> _save() async {
    final title = _title.text.trim();

    if (title.isEmpty) {
      setState(() => _error = 'اكتب عنوان الدرس.');
      return;
    }

    if (!_wholeInstitute && _circles.isEmpty) {
      setState(() => _error = 'اختر حلقةً واحدةً على الأقل، أو اجعل الدرسَ لكل المعهد.');
      return;
    }

    if (_weekly && _weekdays.isEmpty) {
      setState(() => _error = 'اختر أيامَ الدرس الأسبوعي.');
      return;
    }

    final deps = AppScope.of(context);
    setState(() {
      _saving = true;
      _error = null;
    });

    try {
      await deps.lessonsAdmin.saveLesson(uuid: widget.lesson?.uuid, form: {
        'title': title,
        'category_uuid': _categoryUuid,
        'presenter_name': _presenter.text.trim(),
        'location': _location.text.trim(),
        'audience': _wholeInstitute ? 'institute' : 'circles',
        'include_unassigned': _includeUnassigned,
        'circle_uuids': _wholeInstitute ? <String>[] : _circles.toList(),
        'schedule': _weekly ? 'weekly' : 'once',
        'starts_on': _iso(_startsOn),
        'ends_on': _weekly && _endsOn != null ? _iso(_endsOn!) : null,
        'weekdays': _weekly ? (_weekdays.toList()..sort()) : <int>[],
        'start_time': _startTime,
        'end_time': _endTime,
        'points': {
          for (final entry in _points.entries)
            if (double.tryParse(entry.value.text.trim()) != null) entry.key: double.parse(entry.value.text.trim()),
        },
        'is_active': _active,
      });

      await deps.sync.syncNow();

      if (mounted) Navigator.of(context).pop(true);
    } on Object catch (error) {
      setState(() => _error = messageFor(error));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _delete() async {
    final deps = AppScope.of(context);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('حذفُ الدرس؟'),
        content: const Text('يبقى حضورُ مواعيده في سجلّ الطلاب ونقاطهم.'),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('إلغاء')),
          FilledButton(onPressed: () => Navigator.of(context).pop(true), child: const Text('حذف')),
        ],
      ),
    );

    if (confirmed != true) {
      return;
    }

    try {
      await deps.lessonsAdmin.deleteLesson(widget.lesson!.uuid);
      await deps.sync.syncNow();

      if (mounted) Navigator.of(context).pop(true);
    } on Object catch (error) {
      setState(() => _error = messageFor(error));
    }
  }

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);

    return AlertDialog(
      title: Text(widget.lesson == null ? 'درس جديد' : 'تعديل درس'),
      content: SizedBox(
        width: 520,
        child: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                key: const ValueKey('lesson-title'),
                controller: _title,
                decoration: const InputDecoration(labelText: 'عنوان الدرس', hintText: 'مجلس التفسير', border: OutlineInputBorder()),
              ),
              const SizedBox(height: 12),
              StreamBuilder<List<LessonCategoryRow>>(
                stream: deps.lessons.watchCategories(),
                builder: (context, snapshot) => DropdownButtonFormField<String?>(
                  initialValue: _categoryUuid,
                  decoration: const InputDecoration(labelText: 'التصنيف', border: OutlineInputBorder()),
                  items: [
                    const DropdownMenuItem<String?>(value: null, child: Text('بلا تصنيف')),
                    for (final category in snapshot.data ?? const <LessonCategoryRow>[])
                      DropdownMenuItem<String?>(value: category.uuid, child: Text(category.name)),
                  ],
                  onChanged: (value) => setState(() => _categoryUuid = value),
                ),
              ),
              const SizedBox(height: 12),
              Row(
                children: [
                  Expanded(
                    child: TextField(
                      controller: _presenter,
                      decoration: const InputDecoration(labelText: 'المُلقي (اختياري)', border: OutlineInputBorder()),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: TextField(
                      controller: _location,
                      decoration: const InputDecoration(labelText: 'المكان (اختياري)', border: OutlineInputBorder()),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 16),
              const Text('الجمهور'),
              const SizedBox(height: 6),
              SegmentedButton<bool>(
                segments: const [
                  ButtonSegment(value: true, label: Text('كل المعهد')),
                  ButtonSegment(value: false, label: Text('حلقات محدّدة')),
                ],
                selected: {_wholeInstitute},
                onSelectionChanged: (value) => setState(() => _wholeInstitute = value.single),
              ),
              if (_wholeInstitute)
                CheckboxListTile(
                  contentPadding: EdgeInsets.zero,
                  controlAffinity: ListTileControlAffinity.leading,
                  value: _includeUnassigned,
                  onChanged: (on) => setState(() => _includeUnassigned = on ?? true),
                  title: const Text('تضمين الطلاب بلا حلقات'),
                  subtitle: const Text('يُعدّون في جمهور الدرس ويُكتبون غائبين عند «إنهاء الدرس» إن لم يحضروا.'),
                ),
              if (!_wholeInstitute) ...[
                const SizedBox(height: 8),
                Wrap(
                  spacing: 6,
                  runSpacing: 6,
                  children: [
                    for (final circle in _allCircles)
                      FilterChip(
                        label: Text(circle.name),
                        selected: _circles.contains(circle.uuid),
                        onSelected: (on) => setState(() => on ? _circles.add(circle.uuid) : _circles.remove(circle.uuid)),
                      ),
                  ],
                ),
              ],
              const SizedBox(height: 16),
              const Text('الموعد'),
              const SizedBox(height: 6),
              SegmentedButton<bool>(
                segments: const [
                  ButtonSegment(value: false, label: Text('لمرة واحدة')),
                  ButtonSegment(value: true, label: Text('أسبوعي')),
                ],
                selected: {_weekly},
                onSelectionChanged: (value) => setState(() => _weekly = value.single),
              ),
              if (_weekly) ...[
                const SizedBox(height: 8),
                Wrap(
                  spacing: 6,
                  runSpacing: 6,
                  children: [
                    for (var day = 0; day < 7; day++)
                      FilterChip(
                        label: Text(_weekdayNames[day]),
                        selected: _weekdays.contains(day),
                        onSelected: (on) => setState(() => on ? _weekdays.add(day) : _weekdays.remove(day)),
                      ),
                  ],
                ),
              ],
              const SizedBox(height: 8),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  OutlinedButton.icon(
                    onPressed: () => _pickDate(end: false),
                    icon: const NzIcon(NzIcons.calendar, size: 18),
                    label: Text('${_weekly ? 'من' : 'في'} ${formatLongDate(_startsOn, withWeekday: false)}'),
                  ),
                  if (_weekly)
                    OutlinedButton.icon(
                      onPressed: () => _pickDate(end: true),
                      icon: const NzIcon(NzIcons.calendar, size: 18),
                      label: Text(_endsOn == null ? 'بلا نهاية' : 'إلى ${formatLongDate(_endsOn!, withWeekday: false)}'),
                    ),
                  OutlinedButton.icon(
                    onPressed: () => _pickTime(end: false),
                    icon: const NzIcon(NzIcons.clock, size: 18),
                    label: Text(_startTime == null ? 'وقت البداية' : 'يبدأ $_startTime'),
                  ),
                  OutlinedButton.icon(
                    onPressed: () => _pickTime(end: true),
                    icon: const NzIcon(NzIcons.clock, size: 18),
                    label: Text(_endTime == null ? 'وقت النهاية' : 'ينتهي $_endTime'),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              ExpansionTile(
                tilePadding: EdgeInsets.zero,
                title: const Text('نقاطٌ خاصة بهذا الدرس (اختياري)'),
                subtitle: const Text('الفارغُ يأخذ نقاطَ المعهد'),
                children: [
                  Row(
                    children: [
                      for (final (status, label) in const [('present', 'حاضر'), ('late', 'متأخر'), ('excused', 'معذور'), ('absent', 'غائب')])
                        Expanded(
                          child: Padding(
                            padding: const EdgeInsets.symmetric(horizontal: 3),
                            child: TextField(
                              controller: _points[status],
                              keyboardType: const TextInputType.numberWithOptions(decimal: true, signed: true),
                              decoration: InputDecoration(labelText: label, border: const OutlineInputBorder()),
                            ),
                          ),
                        ),
                    ],
                  ),
                ],
              ),
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                title: const Text('الدرس فعّال'),
                value: _active,
                onChanged: (value) => setState(() => _active = value),
              ),
              if (_error != null) Text(_error!, style: TextStyle(color: context.nz.danger)),
            ],
          ),
        ),
      ),
      actions: [
        if (widget.lesson != null)
          TextButton(
            onPressed: _saving ? null : _delete,
            style: TextButton.styleFrom(foregroundColor: context.nz.danger),
            child: const Text('حذف'),
          ),
        TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('إلغاء')),
        FilledButton(
          key: const ValueKey('save-lesson'),
          onPressed: _saving ? null : _save,
          child: _saving ? const SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2)) : const Text('حفظ'),
        ),
      ],
    );
  }
}
