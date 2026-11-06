import 'package:flutter/material.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

/// طالبٌ يُختار — بيانٌ مجرّد: هذه الحزمةُ لا تعرف نماذجَ `mousqe_core`.
class StudentChoice {
  const StudentChoice({required this.id, required this.name, this.group});

  final String id;
  final String name;

  /// حلقتُه — عنوانُ قسمٍ في القائمة لا ذيلٌ على كل اسم.
  final String? group;
}

/// حقلُ اختيار طالب، تفتح نقرتُه ورقةً سفلية فيها البحثُ والأسماء.
///
/// بدلَ `DropdownMenu`: قائمتُه تُفصَّل على عرض الحقل فتتكسّر الأسماءُ الطويلة حين يكبر خطُّ الجهاز،
/// ولا سبيلَ فيها إلى إلغاء الاختيار. وهنا لكلّ اسمٍ سطرُه، والحلقةُ عنوانٌ فوق طلابها.
///
/// [allLabel] يجعله مرشّحاً يُلغى: يظهر النصُّ ما دام لا طالبَ مختار، وبجانب الطالب المختار زرٌّ يعيد
/// إلى الكل. و[normalize] طيُّ الحروف للبحث، يمرّره التطبيق من `ArabicSearch`.
class StudentPickerField extends StatelessWidget {
  const StudentPickerField({
    super.key,
    required this.students,
    required this.selectedId,
    required this.onChanged,
    this.label = 'الطالب',
    this.placeholder = 'اختر الطالب',
    this.allLabel,
    this.normalize,
  });

  final List<StudentChoice> students;
  final String? selectedId;
  final ValueChanged<String?> onChanged;
  final String label;
  final String placeholder;
  final String? allLabel;
  final String Function(String text)? normalize;

  Future<void> _open(BuildContext context) async {
    final picked = await showModalBottomSheet<(String?,)>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      // فوق الشريط السفلي وفوق الحوار الذي فُتح منه الحقل.
      useRootNavigator: true,
      showDragHandle: true,
      constraints: const BoxConstraints(maxWidth: 560),
      builder: (_) => _StudentSheet(
        students: students,
        selectedId: selectedId,
        allLabel: allLabel,
        normalize: normalize ?? (text) => text,
      ),
    );

    if (picked != null) {
      onChanged(picked.$1);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final selected = students.where((s) => s.id == selectedId).firstOrNull;
    final shown = selected?.name ?? allLabel ?? placeholder;

    return Semantics(
      button: true,
      label: '$label: $shown',
      child: InkWell(
        onTap: () => _open(context),
        borderRadius: BorderRadius.circular(NzRadius.sm),
        child: InputDecorator(
          decoration: InputDecoration(
            labelText: label,
            border: const OutlineInputBorder(),
            prefixIcon: Padding(
              padding: const EdgeInsets.all(NzSpace.s3),
              child: NzIcon(NzIcons.user, size: 20, color: c.inkMuted),
            ),
            suffixIcon: selected != null && allLabel != null
                ? IconButton(
                    tooltip: allLabel,
                    icon: NzIcon(NzIcons.close, size: 18, color: c.inkMuted),
                    onPressed: () => onChanged(null),
                  )
                : Padding(
                    padding: const EdgeInsets.all(NzSpace.s3),
                    child: NzIcon(NzIcons.chevronDown, size: 18, color: c.inkMuted),
                  ),
          ),
          child: Text(
            shown,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: NzType.body.copyWith(
              color: selected == null && allLabel == null ? c.inkMuted : c.ink,
            ),
          ),
        ),
      ),
    );
  }
}

class _StudentSheet extends StatefulWidget {
  const _StudentSheet({
    required this.students,
    required this.selectedId,
    required this.allLabel,
    required this.normalize,
  });

  final List<StudentChoice> students;
  final String? selectedId;
  final String? allLabel;
  final String Function(String text) normalize;

  @override
  State<_StudentSheet> createState() => _StudentSheetState();
}

class _StudentSheetState extends State<_StudentSheet> {
  String _query = '';

  /// الأسماءُ تحت عناوين حلقاتها؛ وأستاذُ الحلقة الواحدة لا يرى عنواناً يكرّر ما يعرفه.
  List<Object> get _rows {
    final query = widget.normalize(_query.trim());
    final groups = <String, List<StudentChoice>>{};

    for (final student in widget.students) {
      if (query.isEmpty || widget.normalize(student.name).contains(query)) {
        groups.putIfAbsent(student.group ?? '', () => []).add(student);
      }
    }

    final titled = widget.students.map((s) => s.group ?? '').toSet().length > 1;
    final names = groups.keys.toList()..sort();

    return [
      for (final name in names) ...[
        if (titled && name.isNotEmpty) name,
        ...groups[name]!,
      ],
    ];
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final rows = _rows;
    final allLabel = widget.allLabel;

    return FractionallySizedBox(
      heightFactor: 0.85,
      child: Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(NzSpace.s4, 0, NzSpace.s4, NzSpace.s2),
              child: TextField(
                onChanged: (value) => setState(() => _query = value),
                decoration: InputDecoration(
                  hintText: 'ابحث باسم الطالب',
                  border: const OutlineInputBorder(),
                  prefixIcon: Padding(
                    padding: const EdgeInsets.all(NzSpace.s3),
                    child: NzIcon(NzIcons.search, size: 20, color: c.inkMuted),
                  ),
                ),
              ),
            ),
            Expanded(
              child: ListView(
                children: [
                  if (allLabel != null && _query.trim().isEmpty)
                    _StudentRow(
                      name: allLabel,
                      selected: widget.selectedId == null,
                      onTap: () => Navigator.of(context).pop((null,)),
                    ),
                  for (final row in rows)
                    if (row is StudentChoice)
                      _StudentRow(
                        name: row.name,
                        selected: row.id == widget.selectedId,
                        onTap: () => Navigator.of(context).pop((row.id,)),
                      )
                    else
                      Padding(
                        padding: const EdgeInsets.fromLTRB(
                          NzSpace.s4,
                          NzSpace.s4,
                          NzSpace.s4,
                          NzSpace.s1,
                        ),
                        child: Text(
                          row as String,
                          style: NzType.caption.copyWith(
                            color: c.bronzeInk,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                  if (rows.isEmpty)
                    Padding(
                      padding: const EdgeInsets.all(NzSpace.s5),
                      child: Text(
                        'لا طالبَ بهذا الاسم.',
                        textAlign: TextAlign.center,
                        style: NzType.body.copyWith(color: c.inkMuted),
                      ),
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _StudentRow extends StatelessWidget {
  const _StudentRow({required this.name, required this.selected, required this.onTap});

  final String name;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return ListTile(
      title: Text(
        name,
        style: NzType.body.copyWith(
          color: selected ? c.bronzeInk : c.ink,
          fontWeight: selected ? FontWeight.w600 : null,
        ),
      ),
      trailing: selected ? NzIcon(NzIcons.check, size: 18, color: c.bronzeInk) : null,
      onTap: onTap,
    );
  }
}
