import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../di/app_scope.dart';
import '../../widgets/adaptive.dart';
import 'library_common.dart';

/// أيامُ الأسبوع بترقيم الخادم (0 = الأحد).
const _weekdays = {0: 'الأحد', 1: 'الاثنين', 2: 'الثلاثاء', 3: 'الأربعاء', 4: 'الخميس', 5: 'الجمعة', 6: 'السبت'};

/// إعداداتُ المكتبة والشارات — كما في اللوحة، لمن يملك إعدادات المعهد (مديره).
class LibrarySettingsBody extends StatelessWidget {
  const LibrarySettingsBody({super.key});

  @override
  Widget build(BuildContext context) {
    return LibraryOnline<LibraryOverview>(
      load: AppScope.of(context).library.overview,
      builder: (context, overview, reload) => _SettingsForm(overview: overview),
    );
  }
}

class _SettingsForm extends StatefulWidget {
  const _SettingsForm({required this.overview});

  final LibraryOverview overview;

  @override
  State<_SettingsForm> createState() => _SettingsFormState();
}

class _SettingsFormState extends State<_SettingsForm> {
  static Map<String, dynamic> _map(Object? value) => value is Map ? value.cast<String, dynamic>() : const {};

  late final Map<String, dynamic> _settings = widget.overview.settings;
  late final Map<String, dynamic> _points = _map(_settings['points']);
  late final Map<String, dynamic> _multipliers = _map(_points['level_multiplier']);
  late final Map<String, dynamic> _board = _map(_settings['leaderboard']);
  late final Map<String, dynamic> _perLevel = _map(_board['top_per_level']);
  late final List<dynamic> _thresholds = _settings['reader_levels'] as List<dynamic>? ?? const [20, 50, 100];

  late bool _enabled = _settings['enabled'] as bool? ?? false;
  late bool _countInTotal = _settings['count_in_total'] as bool? ?? true;
  late bool _names = _board['names'] as bool? ?? true;
  late bool _notify = widget.overview.badges['notify'] as bool? ?? true;
  late int _weekEnd = (widget.overview.badges['week_ends_on'] as num?)?.toInt() ?? 4;

  TextEditingController _field(Object? value) => TextEditingController(text: value is num ? libraryNumber(value) : '');

  late final _days = _field(_settings['default_loan_days']);
  late final _maxLoans = _field(_settings['max_active_loans']);
  late final _levelFields = {for (final level in readingLevels.keys) level: _field(_multipliers[level])};
  late final _pagesPerPoint = _field(_points['pages_per_point']);
  late final _pagesCap = _field(_points['pages_cap']);
  late final _onTime = _field(_points['on_time']);
  late final _readerFields = [for (var index = 0; index < 3; index++) _field(index < _thresholds.length ? _thresholds[index] as num? : null)];
  late final _topDefault = _field(_board['top_default']);
  late final _topFields = {for (final level in widget.overview.levels) level: _field(_perLevel[level])};

  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    for (final controller in [
      _days,
      _maxLoans,
      ..._levelFields.values,
      _pagesPerPoint,
      _pagesCap,
      _onTime,
      ..._readerFields,
      _topDefault,
      ..._topFields.values,
    ]) {
      controller.dispose();
    }
    super.dispose();
  }

  num? _value(TextEditingController controller) => num.tryParse(controller.text.trim());

  Future<void> _save() async {
    setState(() {
      _busy = true;
      _error = null;
    });

    final messenger = ScaffoldMessenger.of(context);

    try {
      final saved = await AppScope.of(context).library.saveSettings(
        library: {
          'enabled': _enabled,
          'default_loan_days': _value(_days),
          'max_active_loans': _value(_maxLoans),
          'count_in_total': _countInTotal,
          'points': {
            'level_multiplier': {for (final MapEntry(:key, :value) in _levelFields.entries) key: _value(value)},
            'pages_per_point': _value(_pagesPerPoint),
            'pages_cap': _value(_pagesCap),
            'on_time': _value(_onTime),
          },
          'reader_levels': [for (final field in _readerFields) _value(field)],
          'leaderboard': {
            'names': _names,
            'top_default': _value(_topDefault),
            'top_per_level': {
              for (final MapEntry(:key, :value) in _topFields.entries)
                if (_value(value) != null) key: _value(value),
            },
          },
        },
        badges: {'week_ends_on': _weekEnd, 'notify': _notify},
      );

      messenger.showSnackBar(SnackBar(content: Text(saved.enabled ? 'حُفظت الإعدادات، والمكتبة مفعّلة.' : 'حُفظت الإعدادات.')));
    } on Object catch (error) {
      if (mounted) {
        setState(() => _error = messageFor(error));
      }
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    Widget number(TextEditingController controller, String label, {bool decimal = false}) => TextField(
          controller: controller,
          keyboardType: TextInputType.numberWithOptions(decimal: decimal),
          decoration: InputDecoration(labelText: label),
        );

    Widget section(String title, List<Widget> children) => Card(
          margin: const EdgeInsets.only(bottom: NzSpace.s3),
          child: Padding(
            padding: const EdgeInsets.all(NzSpace.s4),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: NzSpace.s3,
              children: [Text(title, style: NzType.title.copyWith(color: c.ink)), ...children],
            ),
          ),
        );

    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: EdgeInsets.fromLTRB(context.gutter(), NzSpace.s4, context.gutter(), 96),
      children: [
        section('المكتبة', [
          SwitchListTile(
            key: const ValueKey('library-enabled'),
            value: _enabled,
            onChanged: (value) => setState(() => _enabled = value),
            title: const Text('المكتبةُ مفعّلة'),
            subtitle: const Text('تظهر «مكتبتي» للطلاب وأولياء أمورهم، ويُفتح بابُها في برنامج الإدارة. وأوّلُ تفعيلٍ ينشئ التصنيفات الخمسة.'),
            contentPadding: EdgeInsets.zero,
          ),
          number(_days, 'مدة الإعارة الافتراضية (أيام)'),
          number(_maxLoans, 'أقصى كتبٍ مع الطالب معاً'),
          SwitchListTile(
            value: _countInTotal,
            onChanged: (value) => setState(() => _countInTotal = value),
            title: const Text('تدخل نقاطُ المكتبة مجموعَ الطالب'),
            contentPadding: EdgeInsets.zero,
          ),
        ]),
        section('نقاط الإرجاع', [
          Text(
            'أساسُ التصنيف × معاملُ المستوى + صفحاتٌ (نقطةٌ لكلّ N صفحة، بسقف) + الالتزامُ بالموعد. وأساسُ كلّ تصنيف يُضبط من الفهرس.',
            style: NzType.caption.copyWith(color: c.inkMuted),
          ),
          for (final MapEntry(:key, :value) in _levelFields.entries) number(value, 'معامل «${readingLevels[key]}»', decimal: true),
          number(_pagesPerPoint, 'صفحاتُ النقطة الواحدة'),
          number(_pagesCap, 'سقفُ نقاط الصفحات'),
          number(_onTime, 'نقاطُ الالتزام بالموعد', decimal: true),
        ]),
        section('المستوى القرائي ولوحة التميّز', [
          number(_readerFields[0], 'من «مبتدئ» إلى «مثابر» (نقطة)'),
          number(_readerFields[1], 'إلى «متميّز» (نقطة)'),
          number(_readerFields[2], 'إلى «متقن» (نقطة)'),
          SwitchListTile(
            value: _names,
            onChanged: (value) => setState(() => _names = value),
            title: const Text('تُظهر اللوحةُ أسماءَ الأوائل للطلاب'),
            subtitle: const Text('وإلا فالرتبُ والنقاط وحدها.'),
            contentPadding: EdgeInsets.zero,
          ),
          number(_topDefault, 'عددُ الأوائل الظاهرين في كلّ مستوى'),
          Text('ولكلّ مستوى عددُه إن شئت (فارغٌ = العددُ أعلاه):', style: NzType.caption.copyWith(color: c.inkMuted)),
          for (final MapEntry(:key, :value) in _topFields.entries) number(value, key),
        ]),
        section('الشارات', [
          DropdownButtonFormField<int>(
            initialValue: _weekEnd,
            isExpanded: true,
            decoration: const InputDecoration(labelText: 'آخرُ يومٍ في أسبوع الشارات', helperText: 'بعده تُمنح أوسمةُ أوائل الأسبوع ليلاً.'),
            items: [for (final MapEntry(:key, :value) in _weekdays.entries) DropdownMenuItem(value: key, child: Text(value))],
            onChanged: (value) => setState(() => _weekEnd = value ?? _weekEnd),
          ),
          SwitchListTile(
            value: _notify,
            onChanged: (value) => setState(() => _notify = value),
            title: const Text('إشعارُ الطالب ووليّ أمره بكلّ وسام'),
            contentPadding: EdgeInsets.zero,
          ),
        ]),
        if (_error != null)
          Padding(padding: const EdgeInsets.only(bottom: NzSpace.s2), child: Text(_error!, style: NzType.label.copyWith(color: c.danger))),
        FilledButton(key: const ValueKey('save-library-settings'), onPressed: _busy ? null : _save, child: const Text('حفظ الإعدادات')),
      ],
    );
  }
}
