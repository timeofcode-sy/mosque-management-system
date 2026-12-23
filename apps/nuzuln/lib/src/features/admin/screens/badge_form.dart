import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import 'library/library_common.dart';

/// استمارةُ الوسام: يعيد الوسامَ المحفوظ، أو `null` إن أُلغيت أو حُذف ([onDeleted]).
Future<BadgeInfo?> showBadgeForm(
  BuildContext context, {
  BadgeInfo? badge,
  VoidCallback? onDeleted,
}) {
  final library = AppScope.of(context).library;

  return showLibraryForm<BadgeInfo>(
    context,
    (_) => BadgeForm(library: library, badge: badge, onDeleted: onDeleted),
  );
}

/// إضافةُ وسامٍ ليس في التطبيق أو تعديلُ وسام — حقولُ `BadgeForm` في الخادم وقواعدُه نفسُها: ما يُطلب يتبع كيف يُنال.
class BadgeForm extends StatefulWidget {
  const BadgeForm({
    super.key,
    required this.library,
    this.badge,
    this.onDeleted,
  });

  final LibraryRepository library;
  final BadgeInfo? badge;
  final VoidCallback? onDeleted;

  /// أيقوناتُ `Badge::ICONS` في الخادم بأسمائها العربية.
  static const icons = {
    'medal': 'وسام',
    'trophy': 'كأس',
    'star': 'نجمة',
    'crown': 'تاج',
    'mushaf': 'مصحف',
    'book': 'كتاب',
    'bookshelf': 'رفّ كتب',
    'heart': 'قلب',
    'hand': 'يد',
    'calendar': 'تقويم',
    'clock': 'ساعة',
    'certificate': 'شهادة',
    'flame': 'شعلة',
    'voice': 'صوت',
    'lightbulb': 'مصباح',
  };

  static const tiers = {'bronze': 'برونزي', 'silver': 'فضّي', 'gold': 'ذهبي'};

  static const categories = {
    'quran': 'القرآن',
    'hadith': 'الحديث',
    'mutun': 'المتون',
    'attendance': 'الحضور',
    'behavior': 'الأدب',
    'exams': 'الاختبارات',
    'library': 'المكتبة',
    'service': 'التطوّع والخدمة',
    'general': 'عامّة',
  };

  static const kinds = {
    'manual': ('يدوي', 'يمنحه الأستاذ أو المشرف بيده.'),
    'milestone': (
      'عتبة إنجاز',
      'يُمنح وحده مرّةً واحدة حين يبلغ الطالبُ الحدّ.',
    ),
    'period_leader': ('أوائل الفترة', 'يُمنح وحده للأعلى في نهاية كلّ فترة.'),
    'streak': ('انتظام', 'يُمنح وحده لكلّ من بلغ الحدَّ طوال الفترة.'),
  };

  static const metrics = {
    'hifz_lines': 'أسطر الحفظ الجديد',
    'tilawah_lines': 'أسطر التلاوة',
    'recitations': 'عدد التسميعات',
    'juz_memorized': 'الأجزاء المحفوظة',
    'juz_exams': 'اختبارات الأجزاء',
    'hadith_memorized': 'الأحاديث المحفوظة',
    'mutun_memorized': 'بنود المتون المحفوظة',
    'adab': 'الأدب (الثناء − التنبيه)',
    'total_points': 'مجموع النقاط',
    'attendance_rate': 'نسبة الحضور %',
    'punctuality': 'نسبة الحضور في الوقت %',
    'attendance_streak': 'أطول حضور متتالٍ',
    'library_books': 'الكتب المقروءة',
    'library_pages': 'الصفحات المقروءة',
    'library_summaries': 'التلخيصات',
    'library_activities': 'المسرحيات والأنشطة',
    'library_shelves': 'تصنيفات الكتب المقروءة',
    'library_points': 'نقاط المكتبة',
    'challenges_completed': 'تحدّيات القراءة',
  };

  static const periods = {
    'week': 'الأسبوع',
    'month': 'الشهر',
    'course': 'الدورة',
  };

  static const scopes = {
    'circle': 'الحلقة',
    'level': 'مستوى الحلقات',
    'institute': 'المعهد',
  };

  @override
  State<BadgeForm> createState() => _BadgeFormState();
}

class _BadgeFormState extends State<BadgeForm> {
  late final _name = TextEditingController(text: widget.badge?.name);
  late final _description = TextEditingController(
    text: widget.badge?.description,
  );
  late final _threshold = TextEditingController(
    text: _number(widget.badge?.threshold),
  );
  late final _topN = TextEditingController(text: '${widget.badge?.topN ?? 1}');
  late final _minValue = TextEditingController(
    text: _number(widget.badge?.minValue),
  );
  late final _minSessions = TextEditingController(
    text: '${widget.badge?.minSessions ?? 4}',
  );

  late String _icon = widget.badge?.icon ?? 'medal';
  late String _tier = widget.badge?.tier ?? 'bronze';
  late String _category = widget.badge?.category ?? 'service';
  late String _kind = widget.badge?.kind ?? 'manual';
  late String? _metric = widget.badge?.metric;
  late String _period = widget.badge?.period ?? 'week';
  late String _scope = widget.badge?.scope ?? 'circle';
  late bool _teacherCanAward = widget.badge?.teacherCanAward ?? true;
  late bool _isActive = widget.badge?.isActive ?? true;

  bool _busy = false;
  String? _error;

  static String _number(num? value) => value == null
      ? ''
      : (value == value.roundToDouble() ? '${value.round()}' : '$value');

  @override
  void dispose() {
    for (final controller in [
      _name,
      _description,
      _threshold,
      _topN,
      _minValue,
      _minSessions,
    ]) {
      controller.dispose();
    }
    super.dispose();
  }

  bool get _needsThreshold => _kind == 'milestone' || _kind == 'streak';

  bool get _isPeriodic => _kind == 'period_leader' || _kind == 'streak';

  /// ما ينقص قبل الإرسال — والخادمُ يتحقّق بعده.
  String? get _missing {
    if (_name.text.trim().isEmpty) {
      return 'اكتب اسمَ الوسام.';
    }

    if (_kind != 'manual' && _metric == null) {
      return 'اختر ما يقيسه الوسام.';
    }

    if (_needsThreshold && (num.tryParse(_threshold.text.trim()) ?? 0) <= 0) {
      return 'اكتب الحدَّ الذي يُنال عنده الوسام.';
    }

    return null;
  }

  Future<void> _save() async {
    if (_missing case final String missing) {
      setState(() => _error = missing);

      return;
    }

    setState(() {
      _busy = true;
      _error = null;
    });

    final navigator = Navigator.of(context);

    try {
      final saved = await widget.library.saveBadge({
        'name': _name.text.trim(),
        'description': _description.text.trim().isEmpty
            ? null
            : _description.text.trim(),
        'icon': _icon,
        'tier': _tier,
        'category': _category,
        'kind': _kind,
        'metric': _kind == 'manual' ? null : _metric,
        'threshold': _needsThreshold
            ? num.tryParse(_threshold.text.trim())
            : null,
        'period': _isPeriodic ? _period : null,
        'scope': _kind == 'period_leader' ? _scope : null,
        'top_n': _kind == 'period_leader'
            ? int.tryParse(_topN.text.trim()) ?? 1
            : null,
        'min_value': _kind == 'period_leader'
            ? num.tryParse(_minValue.text.trim())
            : null,
        'min_sessions': _kind == 'streak'
            ? int.tryParse(_minSessions.text.trim())
            : null,
        'teacher_can_award': _kind == 'manual' && _teacherCanAward,
        'is_active': _isActive,
        if (widget.badge != null) 'sort_order': widget.badge!.sortOrder,
      }, uuid: widget.badge?.uuid);

      navigator.pop(saved);
    } on Object catch (error) {
      _fail(error);
    }
  }

  Future<void> _delete() async {
    final confirmed = await confirmAction(
      context,
      title: 'حذف الوسام',
      message:
          'يُحذف «${widget.badge!.name}» من أوسمة المعهد، ويبقى لمن ناله. لإخفائه مؤقّتاً أوقفه بدل الحذف.',
      confirmLabel: 'حذف',
      destructive: true,
    );

    if (!confirmed || !mounted) {
      return;
    }

    setState(() => _busy = true);
    final navigator = Navigator.of(context);

    try {
      await widget.library.deleteBadge(widget.badge!.uuid);
      widget.onDeleted?.call();
      navigator.pop();
    } on Object catch (error) {
      _fail(error);
    }
  }

  void _fail(Object error) {
    if (mounted) {
      setState(() {
        _busy = false;
        _error = isOffline(error)
            ? 'حفظُ الأوسمة يحتاج اتصالاً.'
            : messageFor(error);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    Widget select(
      String label,
      String? value,
      Map<String, String> options,
      ValueChanged<String> onChanged,
    ) => DropdownButtonFormField<String>(
      key: ValueKey('badge-$label'),
      initialValue: value,
      isExpanded: true,
      decoration: InputDecoration(labelText: label),
      items: [
        for (final entry in options.entries)
          DropdownMenuItem(value: entry.key, child: Text(entry.value)),
      ],
      onChanged: (next) =>
          next == null ? null : setState(() => onChanged(next)),
    );

    Widget number(
      TextEditingController controller,
      String label, {
      String? helper,
    }) => TextField(
      key: ValueKey('badge-$label'),
      controller: controller,
      keyboardType: const TextInputType.numberWithOptions(decimal: true),
      decoration: InputDecoration(labelText: label, helperText: helper),
    );

    return LibraryFormScaffold(
      title: widget.badge == null ? 'وسام جديد' : 'تعديل الوسام',
      error: _error,
      danger: widget.badge == null
          ? null
          : TextButton.icon(
              onPressed: _busy ? null : _delete,
              icon: NzIcon(NzIcons.trash, size: 18, color: c.danger),
              label: Text('حذف', style: TextStyle(color: c.danger)),
            ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: const Text('إلغاء'),
        ),
        FilledButton(
          key: const ValueKey('save-badge'),
          onPressed: _busy ? null : _save,
          child: const Text('حفظ'),
        ),
      ],
      children: [
        Center(
          child: BadgeMedal(
            icon: _icon,
            tier: _tier,
            size: 88,
            locked: !_isActive,
          ),
        ),
        TextField(
          key: const ValueKey('badge-name'),
          controller: _name,
          maxLength: 80,
          decoration: const InputDecoration(
            labelText: 'اسم الوسام',
            hintText: 'نجم الحلقة',
            counterText: '',
          ),
        ),
        TextField(
          controller: _description,
          minLines: 2,
          maxLines: 3,
          maxLength: 500,
          decoration: const InputDecoration(
            labelText: 'الوصف (اختياري)',
            counterText: '',
          ),
        ),
        Text('الأيقونة', style: NzType.label.copyWith(color: c.inkMuted)),
        Wrap(
          spacing: NzSpace.s1,
          runSpacing: NzSpace.s1,
          children: [
            for (final MapEntry(key: value, value: label)
                in BadgeForm.icons.entries)
              IconButton.outlined(
                key: ValueKey('badge-icon-$value'),
                tooltip: label,
                isSelected: _icon == value,
                style: _icon == value
                    ? IconButton.styleFrom(backgroundColor: c.primary)
                    : null,
                onPressed: () => setState(() => _icon = value),
                icon: NzIcon(
                  value,
                  size: 22,
                  color: _icon == value ? c.onPrimary : c.ink,
                  semanticLabel: label,
                ),
              ),
          ],
        ),
        SegmentedButton<String>(
          expandedInsets: EdgeInsets.zero,
          showSelectedIcon: false,
          segments: [
            for (final entry in BadgeForm.tiers.entries)
              ButtonSegment(value: entry.key, label: Text(entry.value)),
          ],
          selected: {_tier},
          onSelectionChanged: (value) => setState(() => _tier = value.first),
        ),
        select(
          'المجال',
          _category,
          BadgeForm.categories,
          (value) => _category = value,
        ),
        select('كيف يُنال', _kind, {
          for (final entry in BadgeForm.kinds.entries)
            entry.key: entry.value.$1,
        }, (value) => _kind = value),
        Text(
          BadgeForm.kinds[_kind]?.$2 ?? '',
          style: NzType.caption.copyWith(color: c.inkMuted),
        ),
        if (_kind != 'manual')
          select(
            'المقياس',
            _metric,
            BadgeForm.metrics,
            (value) => _metric = value,
          ),
        if (_needsThreshold)
          number(_threshold, 'الحدّ', helper: 'يُنال الوسام عند بلوغه'),
        if (_isPeriodic)
          select(
            'الفترة',
            _period,
            BadgeForm.periods,
            (value) => _period = value,
          ),
        if (_kind == 'period_leader') ...[
          select(
            'يتنافس طلاب',
            _scope,
            BadgeForm.scopes,
            (value) => _scope = value,
          ),
          Row(
            spacing: NzSpace.s3,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(child: number(_topN, 'عدد الأوائل')),
              Expanded(child: number(_minValue, 'أقلّ قيمة (اختياري)')),
            ],
          ),
        ],
        if (_kind == 'streak') number(_minSessions, 'أدنى عدد للجلسات'),
        if (_kind == 'manual')
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            value: _teacherCanAward,
            onChanged: (value) => setState(() => _teacherCanAward = value),
            title: const Text('يمنحه الأستاذ لطلاب حلقته'),
            subtitle: const Text('وإلا فالمشرفُ والمدير وحدهما.'),
          ),
        SwitchListTile(
          contentPadding: EdgeInsets.zero,
          value: _isActive,
          onChanged: (value) => setState(() => _isActive = value),
          title: const Text('فعّال'),
          subtitle: const Text('الموقوفُ لا يُمنح، ويبقى لمن ناله.'),
        ),
      ],
    );
  }
}
