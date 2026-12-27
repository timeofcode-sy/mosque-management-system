import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

/// 🔄 1.1.0 — حقلُ واصفةٍ عرّفها المشرف، بنوعها كما في اللوحة (`x-custom-field-input`): قائمةٌ منسدلة، وخياراتٌ
/// متعدّدة رقائقَ، و«نعم أو لا» مفتاحاً، والتاريخُ بمنتقيه، والرقمُ بلوحة الأرقام، والنصُّ الطويل أسطراً.
///
/// مشتركٌ بين استمارات الطالب والأستاذ والحلقة. والقيمةُ نصٌّ أبداً: المتعدّدةُ مفصولةٌ بـ«، » والمنطقيّةُ
/// `true`/`false`، والخادمُ يردّها إلى نوعها (`SyncCustomFieldValues::normalize`). و`null` تُفرغ الحقل.
class CustomFieldInput extends StatefulWidget {
  const CustomFieldInput({
    super.key,
    required this.field,
    required this.value,
    required this.onChanged,
    this.width = 300,
  });

  final CustomFieldView field;
  final String? value;
  final ValueChanged<String?> onChanged;
  final double width;

  @override
  State<CustomFieldInput> createState() => _CustomFieldInputState();
}

class _CustomFieldInputState extends State<CustomFieldInput> {
  late final _text = TextEditingController(text: widget.value ?? '');

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  CustomFieldView get field => widget.field;

  String get _label => field.isRequired ? '${field.label} *' : field.label;

  @override
  Widget build(BuildContext context) {
    final value = widget.value;

    if (field.isBoolean) {
      return SizedBox(
        width: widget.width,
        child: SwitchListTile(
          contentPadding: EdgeInsets.zero,
          title: Text(field.label),
          value: value == 'true' || value == '1',
          onChanged: (next) => setState(() => widget.onChanged(next.toString())),
        ),
      );
    }

    if (field.type == 'select' && field.options.isNotEmpty) {
      return SizedBox(
        width: widget.width,
        child: DropdownButtonFormField<String?>(
          initialValue: field.options.contains(value) ? value : null,
          isExpanded: true,
          decoration: InputDecoration(labelText: _label, isDense: true, border: const OutlineInputBorder()),
          items: [
            const DropdownMenuItem<String?>(value: null, child: Text('—')),
            for (final option in field.options) DropdownMenuItem<String?>(value: option, child: Text(option)),
          ],
          onChanged: widget.onChanged,
        ),
      );
    }

    if (field.isMultiSelect && field.options.isNotEmpty) {
      final chosen = {
        for (final item in (value ?? '').split(RegExp(r'[،,\n]+'))) if (item.trim().isNotEmpty) item.trim(),
      };

      return SizedBox(
        width: widget.width * 2,
        child: InputDecorator(
          decoration: InputDecoration(labelText: _label, isDense: true, border: const OutlineInputBorder()),
          child: Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final option in field.options)
                FilterChip(
                  label: Text(option),
                  selected: chosen.contains(option),
                  onSelected: (selected) {
                    final next = [
                      for (final item in field.options)
                        if (item == option ? selected : chosen.contains(item)) item,
                    ];

                    setState(() => widget.onChanged(next.isEmpty ? null : next.join(CustomFieldView.multiSeparator)));
                  },
                ),
            ],
          ),
        ),
      );
    }

    if (field.type == 'date') {
      final date = DateTime.tryParse(value ?? '');

      return SizedBox(
        width: widget.width,
        child: InkWell(
          onTap: () async {
            final picked = await showDatePicker(
              context: context,
              initialDate: date ?? DateTime.now(),
              firstDate: DateTime(1940),
              lastDate: DateTime.now().add(const Duration(days: 3650)),
            );

            if (picked != null) {
              setState(() => widget.onChanged(TeacherForm.isoDate(picked)));
            }
          },
          child: InputDecorator(
            decoration: InputDecoration(
              labelText: _label,
              isDense: true,
              border: const OutlineInputBorder(),
              suffixIcon: date == null
                  ? const NzIcon(NzIcons.calendar, size: 18)
                  : IconButton(
                      tooltip: 'مسح',
                      icon: const NzIcon(NzIcons.close, size: 18),
                      onPressed: () => setState(() => widget.onChanged(null)),
                    ),
            ),
            child: Text(date == null ? '—' : TeacherForm.isoDate(date), textDirection: TextDirection.ltr),
          ),
        ),
      );
    }

    final lines = field.type == 'textarea' ? 3 : 1;

    return SizedBox(
      width: lines > 1 ? widget.width * 2 : widget.width,
      child: TextFormField(
        controller: _text,
        maxLines: lines,
        keyboardType: field.type == 'number' ? const TextInputType.numberWithOptions(decimal: true) : TextInputType.text,
        decoration: InputDecoration(labelText: _label, isDense: true, border: const OutlineInputBorder()),
        validator: field.isRequired ? (text) => (text ?? '').trim().isEmpty ? 'حقلٌ مطلوب' : null : null,
        onChanged: (text) => widget.onChanged(text.trim().isEmpty ? null : text.trim()),
      ),
    );
  }
}

/// 🔄 1.1.0 — قيمُ الواصفات المخصّصة لصاحبها (طالبٌ أو حلقة) تسميةً وقيمة — كما في صفحتيهما في اللوحة. ولا شيء
/// يُرسم إن لم تكن له قيمة، والمسافةُ تحتها ([bottom]) معها.
class CustomFieldEntriesCard extends StatefulWidget {
  const CustomFieldEntriesCard({
    super.key,
    required this.entity,
    required this.ownerUuid,
    required this.load,
    this.bottom = 16,
  });

  /// `student` · `teacher` · `circle`.
  final String entity;
  final String ownerUuid;
  final Future<List<({String label, String value})>> Function({required String entity, required String ownerUuid}) load;
  final double bottom;

  @override
  State<CustomFieldEntriesCard> createState() => _CustomFieldEntriesCardState();
}

class _CustomFieldEntriesCardState extends State<CustomFieldEntriesCard> {
  late Future<List<({String label, String value})>> _entries = _fetch();

  Future<List<({String label, String value})>> _fetch() =>
      widget.load(entity: widget.entity, ownerUuid: widget.ownerUuid)..ignore();

  @override
  void didUpdateWidget(CustomFieldEntriesCard old) {
    super.didUpdateWidget(old);

    if (old.ownerUuid != widget.ownerUuid || old.entity != widget.entity) {
      _entries = _fetch();
    }
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<List<({String label, String value})>>(
      future: _entries,
      builder: (context, snapshot) {
        final entries = snapshot.data ?? const [];

        if (entries.isEmpty) {
          return const SizedBox.shrink();
        }

        return Padding(
          padding: EdgeInsets.only(bottom: widget.bottom),
          child: Card(
            key: const ValueKey('custom-field-entries'),
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 10,
                children: [
                  Text('الواصفات المخصّصة', style: Theme.of(context).textTheme.titleSmall),
                  for (final entry in entries)
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      spacing: 12,
                      children: [
                        Expanded(
                          child: Text(entry.label, style: NzType.label.copyWith(color: context.nz.inkMuted)),
                        ),
                        Flexible(child: Text(entry.value, textAlign: TextAlign.end)),
                      ],
                    ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}
