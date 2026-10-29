import 'dart:async';

import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../media/image_picking.dart';
import '../widgets/adaptive.dart';
import '../widgets/form_section.dart';
import '../widgets/photo_field.dart';

/// استمارةُ الأستاذ (1.1.0) — كما في اللوحة: الصورةُ داخلها، والحقولُ كلّها (`SaveTeacher::rules`)، والصلاحيات،
/// وواصفاتُ الأستاذ المخصّصة.
///
/// كانت نافذةً بالاسم والهاتف والحالة وحدها، والصورةُ زرّاً منفصلاً، و«إنشاءُ حساب دخول» زرّاً ثالثاً. والحسابُ
/// يُنشأ مع الأستاذ على الخادم وتديره «بيانات الدخول»، فلا زرَّ له.
///
/// الحفظُ متّصل (REST) كما كان، فيُقرأ الأستاذُ من الخادم بحقوله كلّها قبل التعديل: جدولُ الجهاز يحمل أعمدةَ
/// القائمة وحدها. والصورةُ وحدها تمرّ بالطابور بعد الحفظ، فتُرفع ولو انقطعت الشبكةُ بعده.
class TeacherFormScreen extends StatefulWidget {
  const TeacherFormScreen({super.key, this.uuid});

  /// `null` لأستاذٍ جديد.
  final String? uuid;

  static const statuses = {'active': 'مستمر', 'left': 'أستاذ سابق'};

  @override
  State<TeacherFormScreen> createState() => _TeacherFormScreenState();
}

class _TeacherFormScreenState extends State<TeacherFormScreen> {
  final _formKey = GlobalKey<FormState>();
  final _controllers = <String, TextEditingController>{};

  var _form = const TeacherForm();
  var _fields = const <CustomFieldView>[];
  final _cleared = <String>{};

  PreparedImage? _photo;
  bool _photoRemoved = false;
  bool _pickingPhoto = false;
  String? _currentPhoto;

  bool _loading = true;
  bool _saving = false;
  String? _error;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();

    if (_loading && _error == null && _controllers.isEmpty) {
      unawaited(_load());
    }
  }

  @override
  void dispose() {
    for (final controller in _controllers.values) {
      controller.dispose();
    }

    super.dispose();
  }

  Future<void> _load() async {
    final deps = AppScope.of(context);

    try {
      final fields = await deps.content.loadTeacherCustomFields();
      final form = widget.uuid == null
          ? const TeacherForm()
          : await deps.content.loadTeacherForm(widget.uuid!);
      final photo = widget.uuid == null
          ? null
          : await deps.media.currentImage(MediaTarget.teacher, widget.uuid!);

      if (!mounted) {
        return;
      }

      setState(() {
        _fields = fields;
        _form = form;
        _currentPhoto = photo;
        _loading = false;
        _error = null;
      });
    } on Object catch (error) {
      if (mounted) {
        setState(() => _error = messageFor(error));
      }
    }
  }

  TextEditingController _controller(String key, String? initial) {
    return _controllers.putIfAbsent(
      key,
      () => TextEditingController(text: initial ?? ''),
    );
  }

  @override
  Widget build(BuildContext context) {
    final title = widget.uuid == null ? 'أستاذ جديد' : 'تعديل بيانات الأستاذ';

    if (_loading) {
      return Scaffold(
        appBar: AppBar(title: Text(title)),
        body: _error == null
            ? const Center(child: CircularProgressIndicator())
            // بياناتُ الأستاذ الكاملة على الخادم وحده، فالتعديلُ يحتاج اتصالاً.
            : EmptyState(
                message: '$_error\nتعديلُ الأستاذ يحتاج اتصالاً بالخادم.',
                icon: NzIcons.offline,
                onRetry: () {
                  setState(() => _error = null);
                  unawaited(_load());
                },
              ),
      );
    }

    return Scaffold(
      appBar: AppBar(
        title: Text(title),
        actions: [
          Padding(
            padding: const EdgeInsetsDirectional.only(end: 12),
            child: FilledButton.icon(
              onPressed: _saving ? null : _save,
              icon: _saving
                  ? const SizedBox(
                      width: 16,
                      height: 16,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : const NzIcon(NzIcons.save, size: 18),
              label: const Text('حفظ'),
            ),
          ),
        ],
      ),
      body: Form(
        key: _formKey,
        child: ListView(
          padding: EdgeInsets.all(context.gutter(24)),
          children: [
            if (_error != null)
              Padding(
                padding: const EdgeInsets.only(bottom: 16),
                child: Text(
                  _error!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              ),
            FormSection(
              title: 'الصورة الشخصية',
              child: PhotoField(
                target: MediaTarget.teacher,
                image: _photo != null
                    ? MemoryImage(_photo!.bytes)
                    : _photoRemoved
                    ? null
                    : MediaScope.imageOf(context, _currentPhoto),
                busy: _pickingPhoto,
                onPick: _pickPhoto,
                onRemove: () => setState(() {
                  _photo = null;
                  _photoRemoved = _currentPhoto != null;
                }),
              ),
            ),
            FormSection(
              title: 'البيانات',
              children: [
                _text(
                  'display_name',
                  'اسم الأستاذ',
                  _form.displayName,
                  required: true,
                  onChanged: (value) => _form = _copy(displayName: value ?? ''),
                ),
                _text(
                  'phone',
                  'الجوال',
                  _form.phone,
                  keyboardType: TextInputType.phone,
                  onChanged: (value) => _form = _copy(phone: () => value),
                ),
                _text(
                  'national_id',
                  'الرقم الوطني',
                  _form.nationalId,
                  keyboardType: TextInputType.number,
                  onChanged: (value) => _form = _copy(nationalId: () => value),
                ),
                _date(
                  label: 'تاريخ الولادة',
                  value: _form.birthDate,
                  onChanged: (value) =>
                      setState(() => _form = _copy(birthDate: () => value)),
                ),
                _text(
                  'specialization',
                  'التخصّص',
                  _form.specialization,
                  onChanged: (value) =>
                      _form = _copy(specialization: () => value),
                ),
                _text(
                  'qualification',
                  'المؤهّل العلمي',
                  _form.qualification,
                  onChanged: (value) =>
                      _form = _copy(qualification: () => value),
                ),
                _text(
                  'address',
                  'العنوان',
                  _form.address,
                  onChanged: (value) => _form = _copy(address: () => value),
                ),
                _date(
                  label: 'تاريخ بدء العمل',
                  value: _form.hiredOn,
                  onChanged: (value) =>
                      setState(() => _form = _copy(hiredOn: () => value)),
                ),
                SizedBox(
                  width: 300,
                  child: DropdownButtonFormField<String>(
                    initialValue:
                        TeacherFormScreen.statuses.containsKey(_form.status)
                        ? _form.status
                        : 'active',
                    isExpanded: true,
                    decoration: const InputDecoration(
                      labelText: 'الحالة',
                      isDense: true,
                      border: OutlineInputBorder(),
                    ),
                    items: [
                      for (final entry in TeacherFormScreen.statuses.entries)
                        DropdownMenuItem(
                          value: entry.key,
                          child: Text(entry.value),
                        ),
                    ],
                    onChanged: (value) => setState(
                      () => _form = _copy(status: value ?? _form.status),
                    ),
                  ),
                ),
                _text(
                  'notes',
                  'ملاحظات',
                  _form.notes,
                  lines: 3,
                  onChanged: (value) => _form = _copy(notes: () => value),
                ),
              ],
            ),
            // إذنُ المعهد لهذا الأستاذ وحده، والمشرفُ فما فوق يملكها بدوره.
            FormSection(
              title: 'الصلاحيات',
              child: Column(
                children: [
                  _permission(
                    'إجراء الاختبارات',
                    _form.canConductExams,
                    (value) => _copy(canConductExams: value),
                  ),
                  _permission(
                    'إضافة وتعديل تسميع الحديث',
                    _form.canReciteHadith,
                    (value) => _copy(canReciteHadith: value),
                  ),
                  _permission(
                    'إضافة وتعديل تسميع المتون',
                    _form.canReciteMutun,
                    (value) => _copy(canReciteMutun: value),
                  ),
                ],
              ),
            ),
            if (_fields.isNotEmpty)
              FormSection(
                title: 'الواصفات المخصّصة',
                children: [for (final field in _fields) _customField(field)],
              ),
          ],
        ),
      ),
    );
  }

  // ------------------------------------------------------------- الحقول

  /// نسخةٌ من الاستمارة بحقلٍ متغيّر — والدوالُّ للحقول التي تقبل `null` فيُفرَّق المحوُ عن الإبقاء.
  TeacherForm _copy({
    String? displayName,
    String? Function()? phone,
    String? Function()? nationalId,
    DateTime? Function()? birthDate,
    String? Function()? specialization,
    String? Function()? qualification,
    String? Function()? address,
    DateTime? Function()? hiredOn,
    String? status,
    String? Function()? notes,
    bool? canConductExams,
    bool? canReciteHadith,
    bool? canReciteMutun,
    Map<String, String>? customFields,
  }) {
    final f = _form;

    return TeacherForm(
      displayName: displayName ?? f.displayName,
      phone: phone != null ? phone() : f.phone,
      nationalId: nationalId != null ? nationalId() : f.nationalId,
      birthDate: birthDate != null ? birthDate() : f.birthDate,
      specialization: specialization != null
          ? specialization()
          : f.specialization,
      qualification: qualification != null ? qualification() : f.qualification,
      address: address != null ? address() : f.address,
      hiredOn: hiredOn != null ? hiredOn() : f.hiredOn,
      status: status ?? f.status,
      notes: notes != null ? notes() : f.notes,
      canConductExams: canConductExams ?? f.canConductExams,
      canReciteHadith: canReciteHadith ?? f.canReciteHadith,
      canReciteMutun: canReciteMutun ?? f.canReciteMutun,
      customFields: customFields ?? f.customFields,
    );
  }

  Widget _permission(
    String label,
    bool value,
    TeacherForm Function(bool value) apply,
  ) {
    return SwitchListTile(
      contentPadding: EdgeInsets.zero,
      title: Text(label),
      value: value,
      onChanged: (next) => setState(() => _form = apply(next)),
    );
  }

  Widget _text(
    String key,
    String label,
    String? initial, {
    bool required = false,
    int lines = 1,
    TextInputType? keyboardType,
    required ValueChanged<String?> onChanged,
  }) {
    return SizedBox(
      width: lines > 1 ? 640 : 300,
      child: TextFormField(
        controller: _controller(key, initial),
        maxLines: lines,
        keyboardType: keyboardType,
        decoration: InputDecoration(
          labelText: required ? '$label *' : label,
          isDense: true,
          border: const OutlineInputBorder(),
        ),
        validator: required
            ? (value) => (value ?? '').trim().isEmpty ? 'حقلٌ مطلوب' : null
            : null,
        // الفارغُ `null` فيُمحى على الخادم، لا يُترك على ما كان.
        onChanged: (value) =>
            onChanged(value.trim().isEmpty ? null : value.trim()),
      ),
    );
  }

  Widget _date({
    required String label,
    required DateTime? value,
    required ValueChanged<DateTime?> onChanged,
  }) {
    return SizedBox(
      width: 300,
      child: InkWell(
        onTap: () async {
          final picked = await showDatePicker(
            context: context,
            initialDate: value ?? DateTime.now(),
            firstDate: DateTime(1940),
            lastDate: DateTime.now().add(const Duration(days: 365)),
          );

          if (picked != null) {
            onChanged(picked);
          }
        },
        child: InputDecorator(
          decoration: InputDecoration(
            labelText: label,
            isDense: true,
            border: const OutlineInputBorder(),
            suffixIcon: value == null
                ? const NzIcon(NzIcons.calendar, size: 18)
                : IconButton(
                    tooltip: 'مسح',
                    icon: const NzIcon(NzIcons.close, size: 18),
                    onPressed: () => onChanged(null),
                  ),
          ),
          child: Text(
            value == null ? '—' : TeacherForm.isoDate(value),
            textDirection: TextDirection.ltr,
            textAlign: TextAlign.start,
          ),
        ),
      ),
    );
  }

  /// حقلٌ لواصفةٍ عرّفها المشرف — نوعُه من الصفّ لا من الشيفرة، كما في استمارة الطالب.
  Widget _customField(CustomFieldView field) {
    final label = field.isRequired ? '${field.label} *' : field.label;
    final value = _form.customFields[field.uuid];

    if (field.type == 'select' && field.options.isNotEmpty) {
      return SizedBox(
        width: 300,
        child: DropdownButtonFormField<String?>(
          initialValue: field.options.contains(value) ? value : null,
          isExpanded: true,
          decoration: InputDecoration(
            labelText: label,
            isDense: true,
            border: const OutlineInputBorder(),
          ),
          items: [
            const DropdownMenuItem<String?>(value: null, child: Text('—')),
            for (final option in field.options)
              DropdownMenuItem<String?>(value: option, child: Text(option)),
          ],
          onChanged: (next) => setState(() => _setCustomField(field.uuid, next)),
        ),
      );
    }

    if (field.type == 'boolean') {
      return SizedBox(
        width: 300,
        child: SwitchListTile(
          contentPadding: EdgeInsets.zero,
          title: Text(field.label),
          value: value == 'true' || value == '1',
          onChanged: (next) =>
              setState(() => _setCustomField(field.uuid, next.toString())),
        ),
      );
    }

    return _text(
      'custom_${field.uuid}',
      field.label,
      value,
      required: field.isRequired,
      lines: field.type == 'textarea' ? 3 : 1,
      keyboardType: field.type == 'number'
          ? TextInputType.number
          : TextInputType.text,
      onChanged: (next) => _setCustomField(field.uuid, next),
    );
  }

  void _setCustomField(String uuid, String? value) {
    final next = Map<String, String>.from(_form.customFields);

    if (value == null || value.isEmpty) {
      next.remove(uuid);
      _cleared.add(uuid);
    } else {
      next[uuid] = value;
      _cleared.remove(uuid);
    }

    _form = _copy(customFields: next);
  }

  // ------------------------------------------------------------- الصورة

  Future<void> _pickPhoto() async {
    final messenger = ScaffoldMessenger.of(context);

    setState(() => _pickingPhoto = true);

    try {
      final image = await pickImage(context, MediaTarget.teacher);

      if (image != null && mounted) {
        setState(() {
          _photo = image;
          _photoRemoved = false;
        });
      }
    } on Object catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(imageErrorMessage(error))));
    } finally {
      if (mounted) {
        setState(() => _pickingPhoto = false);
      }
    }
  }

  // ------------------------------------------------------------- الحفظ

  Future<void> _save() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    final deps = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final navigator = Navigator.of(context);

    setState(() {
      _saving = true;
      _error = null;
    });

    try {
      final uuid = await deps.content.saveTeacher(
        _form,
        uuid: widget.uuid,
        clearedCustomFields: _cleared,
      );

      // بعد الحفظ لا قبله: صورةُ أستاذٍ جديد تحتاج معرّفَه من الخادم.
      if (_photo != null) {
        await deps.media.setImage(MediaTarget.teacher, uuid, _photo!);
      } else if (_photoRemoved) {
        await deps.media.removeImage(MediaTarget.teacher, uuid);
      }

      // دورٌ فوريّ: يعود الأستاذُ إلى القائمة، وتُرفع صورتُه إن كانت.
      unawaited(deps.sync.syncNow());
    } on Object catch (error) {
      if (mounted) {
        setState(() {
          _saving = false;
          _error = messageFor(error);
        });
      }

      return;
    }

    messenger.showSnackBar(
      SnackBar(
        content: Text(widget.uuid == null ? 'أُضيف الأستاذ.' : 'حُفظ الأستاذ.'),
      ),
    );
    navigator.pop(true);
  }
}
