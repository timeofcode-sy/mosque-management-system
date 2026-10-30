import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/connected_action.dart';
import '../widgets/custom_field_input.dart';

/// نموذجُ الحلقة في قسمٍ واحد (1.1.0) — الاسمُ والمستوى (قائمةٌ منسدلة كما في اللوحة)، ثم الدوامُ والقاعةُ والطاقة
/// في الدورة الجارية، ثم التفعيل. كانت نافذتين في باب «الدورات»: الهويّةُ في واحدة والتشغيلُ في أخرى.
///
/// يُحفظ بطلبٍ واحد (`PUT /admin/circles/{uuid}` بحقول التشغيل) فلا يُحفظ الاسمُ ويسقط الدوام. والطاقةُ تنبيهٌ لا
/// قيد: إن تجاوزها المسجَّلون قيل ذلك بعد الحفظ.
///
/// [circle] للتعديل، و`null` لحلقةٍ جديدة. ويعود `true` إن حُفظ.
Future<bool> showCircleForm(
  BuildContext context, {
  CircleDefinitionView? circle,
}) async {
  final deps = AppScope.of(context);
  final shifts = await deps.catalog.loadShifts();
  // 🔄 1.1.0 — واصفاتُ الحلقة المخصّصة وقيمُها المحفوظة (من مخزن الجهاز؛ والحفظُ متّصل).
  final fields = await deps.content.loadEntityCustomFields('circle');
  final values = circle == null
      ? const <String, String>{}
      : await deps.content.loadOwnerCustomFieldValues(entity: 'circle', ownerUuid: circle.uuid);

  if (!context.mounted) {
    return false;
  }

  final levels = [
    ...deps.session.snapshot?.institute.circleLevels ?? defaultCircleLevels,
    // مستوىً قديم كُتب نصّاً قبل أن تصير قائمة يبقى ظاهراً، فلا يضيع بحفظٍ لم يمسّه.
    if (circle?.level != null &&
        !(deps.session.snapshot?.institute.circleLevels ?? defaultCircleLevels)
            .contains(circle!.level))
      circle.level!,
  ];

  final result = await showDialog<_CircleForm>(
    context: context,
    builder: (_) => _CircleFormDialog(
      circle: circle,
      levels: levels,
      shifts: shifts,
      fields: fields,
      values: values,
    ),
  );

  if (result == null || !context.mounted) {
    return false;
  }

  String? notice;

  final ok = await runConnected(context, () async {
    notice = await deps.catalog.saveCircle(
      uuid: circle?.uuid,
      name: result.name,
      level: result.level,
      isActive: result.isActive,
      shiftUuid: result.shiftUuid,
      room: result.room,
      capacity: result.capacity,
      customFields: fields.isEmpty ? null : result.customFields,
    );
  }, success: 'حُفظت الحلقة.');

  if (ok && notice != null && context.mounted) {
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(notice!)));
  }

  return ok;
}

class _CircleForm {
  const _CircleForm({
    required this.name,
    required this.level,
    required this.isActive,
    required this.shiftUuid,
    required this.room,
    required this.capacity,
    this.customFields = const {},
  });

  final String name;
  final String? level;
  final bool isActive;
  final String? shiftUuid;
  final String? room;
  final int? capacity;

  /// الواصفاتُ كلّها (مفتاحُها uuid)، والمُفرَغةُ نصٌّ فارغ فتُمحى على الخادم.
  final Map<String, String> customFields;
}

class _CircleFormDialog extends StatefulWidget {
  const _CircleFormDialog({
    required this.circle,
    required this.levels,
    required this.shifts,
    this.fields = const [],
    this.values = const {},
  });

  final CircleDefinitionView? circle;
  final List<String> levels;
  final List<ShiftView> shifts;
  final List<CustomFieldView> fields;
  final Map<String, String> values;

  @override
  State<_CircleFormDialog> createState() => _CircleFormDialogState();
}

class _CircleFormDialogState extends State<_CircleFormDialog> {
  late final _name = TextEditingController(text: widget.circle?.name ?? '');
  late final _room = TextEditingController(text: widget.circle?.runRoom ?? '');
  late final _capacity = TextEditingController(
    text: widget.circle?.runCapacity?.toString() ?? '',
  );
  late String? _level = widget.circle?.level;
  late bool _isActive = widget.circle?.isActive ?? true;
  late final Map<String, String> _custom = {...widget.values};

  /// لا يُختار دوامٌ نيابةً عن المشرف: بلا دوامٍ تُحفظ الحلقةُ دون أن تعمل في الدورة الجارية.
  late String? _shift =
      widget.shifts.any((shift) => shift.uuid == widget.circle?.runShiftUuid)
      ? widget.circle?.runShiftUuid
      : null;

  @override
  void dispose() {
    _name.dispose();
    _room.dispose();
    _capacity.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final capacity = int.tryParse(_capacity.text.trim());
    final capacityValid =
        _capacity.text.trim().isEmpty ||
        (capacity != null && capacity >= 1 && capacity <= 500);
    final canSave = _name.text.trim().isNotEmpty && capacityValid;

    return AlertDialog(
      title: Text(
        widget.circle == null ? 'حلقة جديدة' : 'تعديل «${widget.circle!.name}»',
      ),
      content: SizedBox(
        width: 480,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 16,
            children: [
              TextField(
                controller: _name,
                autofocus: widget.circle == null,
                onChanged: (_) => setState(() {}),
                decoration: const InputDecoration(
                  labelText: 'اسم الحلقة',
                  border: OutlineInputBorder(),
                ),
              ),
              DropdownButtonFormField<String?>(
                initialValue: _level,
                isExpanded: true,
                decoration: const InputDecoration(
                  labelText: 'المستوى',
                  border: OutlineInputBorder(),
                ),
                items: [
                  const DropdownMenuItem(value: null, child: Text('بلا مستوى')),
                  for (final level in widget.levels)
                    DropdownMenuItem(value: level, child: Text(level)),
                ],
                onChanged: (value) => setState(() => _level = value),
              ),
              DropdownButtonFormField<String?>(
                initialValue: _shift,
                isExpanded: true,
                decoration: InputDecoration(
                  labelText: 'الدوام في الدورة الجارية',
                  border: const OutlineInputBorder(),
                  helperText: widget.shifts.isEmpty
                      ? 'لا دوامَ في الدورة الجارية — أنشئه من باب «الدورات وأوقات الدوام».'
                      : null,
                ),
                items: [
                  const DropdownMenuItem(
                    value: null,
                    child: Text('لا تعمل في الدورة الجارية'),
                  ),
                  for (final shift in widget.shifts)
                    DropdownMenuItem(
                      value: shift.uuid,
                      child: Text('${shift.name} — ${shift.timeLabel}'),
                    ),
                ],
                onChanged: (value) => setState(() => _shift = value),
              ),
              if (_shift != null) ...[
                TextField(
                  controller: _room,
                  decoration: const InputDecoration(
                    labelText: 'القاعة (اختياري)',
                    border: OutlineInputBorder(),
                  ),
                ),
                TextField(
                  controller: _capacity,
                  keyboardType: TextInputType.number,
                  textDirection: TextDirection.ltr,
                  onChanged: (_) => setState(() {}),
                  decoration: InputDecoration(
                    labelText: 'الطاقة الاستيعابية (اختياري)',
                    border: const OutlineInputBorder(),
                    // الطاقةُ تنبيهٌ لا قيد (1.1.0) — فيُقال لا يُترك للحدس.
                    helperText: 'تنبيهٌ لا قيد: يُسجَّل من تجاوزها ويُقال لك.',
                    errorText: capacityValid
                        ? null
                        : 'رقمٌ من 1 إلى 500، أو اتركه فارغاً.',
                  ),
                ),
              ],
              if (widget.fields.isNotEmpty) ...[
                Text('الواصفات المخصّصة', style: Theme.of(context).textTheme.titleSmall),
                for (final field in widget.fields)
                  CustomFieldInput(
                    key: ValueKey('circle_field_${field.uuid}'),
                    field: field,
                    value: _custom[field.uuid],
                    width: 440,
                    onChanged: (value) => setState(() => _custom[field.uuid] = value ?? ''),
                  ),
              ],
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                title: const Text('حلقة فعّالة'),
                value: _isActive,
                onChanged: (value) => setState(() => _isActive = value),
              ),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('إلغاء'),
        ),
        FilledButton(
          onPressed: !canSave
              ? null
              : () => Navigator.of(context).pop(
                  _CircleForm(
                    name: _name.text.trim(),
                    level: _level,
                    isActive: _isActive,
                    shiftUuid: _shift,
                    room: _room.text.trim(),
                    capacity: capacity,
                    customFields: {for (final field in widget.fields) field.uuid: _custom[field.uuid] ?? ''},
                  ),
                ),
          child: const Text('حفظ'),
        ),
      ],
    );
  }
}

/// «تعمل في الدوام … · القاعة … · n من الطاقة» — سطرُ الحلقة في الإدارة، والطاقةُ المتجاوَزة بلونها.
class CapacityLabel extends StatelessWidget {
  const CapacityLabel({super.key, required this.count, required this.capacity});

  final int count;
  final int? capacity;

  @override
  Widget build(BuildContext context) {
    final over = capacity != null && count > capacity!;

    return Text(
      capacity == null ? '$count طالباً' : '$count من $capacity',
      style: NzType.label.copyWith(
        color: over ? context.nz.warning : context.nz.inkMuted,
        fontWeight: over ? FontWeight.w700 : FontWeight.w500,
      ),
    );
  }
}
