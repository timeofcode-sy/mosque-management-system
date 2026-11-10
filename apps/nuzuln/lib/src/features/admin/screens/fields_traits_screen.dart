import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/connected_action.dart';
import '../widgets/sync_bar.dart';

/// الواصفاتُ الإضافية والصفاتُ الشخصية — كانتا في لوحة الويب وحدها، خلف `settings.manage`.
///
/// الجدولان يُزامَنان، فالقراءةُ من drift والكتابةُ REST يعود أثرُها في السحب.
class FieldsTraitsScreen extends StatelessWidget {
  const FieldsTraitsScreen({super.key});

  static const entities = {'student': 'الطالب', 'teacher': 'الأستاذ', 'circle': 'الحلقة'};

  static const types = {
    'text': 'نص قصير',
    'textarea': 'نص طويل',
    'number': 'رقم',
    'date': 'تاريخ',
    'select': 'قائمة',
    'multi_select': 'قائمة متعدّدة',
    'bool': 'نعم أو لا',
  };

  static const polarities = {
    'positive': 'صفة إيجابية',
    'neutral': 'صفة محايدة',
    'negative': 'صفة تحتاج متابعة',
  };

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('الواصفات والصفات'),
          actions: const [PhoneSyncAction()],
          bottom: const TabBar(
            tabs: [Tab(text: 'الواصفات الإضافية'), Tab(text: 'الصفات الشخصية')],
          ),
        ),
        body: const TabBarView(children: [_FieldsTab(), _TraitsTab()]),
      ),
    );
  }
}

// ------------------------------------------------------------------ الواصفات

class _FieldsTab extends StatelessWidget {
  const _FieldsTab();

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);

    return _ListBody<CustomFieldDefinition>(
      stream: deps.content.watchCustomFields(),
      keyOf: (field) => field.uuid,
      canDrag: (_) => true,
      onReorder: (fields, _) => runConnected(
        context,
        () => deps.content.reorderCustomFields([for (final field in fields) field.uuid]),
        success: 'حُفظ الترتيب.',
      ),
      emptyMessage: 'لا واصفات إضافية بعد.\nأضف حقلاً يظهر في استمارة الطالب أو الأستاذ أو الحلقة.',
      createLabel: 'واصفة جديدة',
      onCreate: () => _edit(context),
      itemBuilder: (context, field) => ListTile(
        title: Text(field.label),
        subtitle: Text(
          [
            FieldsTraitsScreen.entities[field.entity] ?? field.entity,
            FieldsTraitsScreen.types[field.type] ?? field.type,
            if (field.group != null) field.group!,
            if (field.isRequired) 'مطلوبة',
            if (!field.isActive) 'معطّلة',
          ].join(' · '),
        ),
        trailing: RowActionsMenu(
          actions: [
            RowAction(
              icon: NzIcons.edit,
              label: 'تحرير',
              onPressed: () => _edit(context, field),
            ),
            RowAction(
              icon: NzIcons.trash,
              label: 'حذف',
              destructive: true,
              onPressed: () => _delete(context, field),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _edit(BuildContext context, [CustomFieldDefinition? field]) async {
    final label = TextEditingController(text: field?.label ?? '');
    final options = TextEditingController(text: field?.options.join('\n') ?? '');
    final group = TextEditingController(text: field?.group ?? '');
    var entity = field?.entity ?? 'student';
    var type = field?.type ?? 'text';
    var isRequired = field?.isRequired ?? false;
    var isActive = field?.isActive ?? true;

    final saved = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (dialogContext, setDialogState) => AlertDialog(
          title: Text(field == null ? 'واصفة جديدة' : 'تحرير الواصفة'),
          scrollable: true,
          content: SizedBox(
            width: 440,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              spacing: 12,
              children: [
                TextField(
                  controller: label,
                  autofocus: field == null,
                  decoration: const InputDecoration(
                    labelText: 'العنوان',
                    border: OutlineInputBorder(),
                  ),
                ),
                DropdownButtonFormField<String>(
                  initialValue: entity,
                  decoration: const InputDecoration(
                    labelText: 'تخصّ',
                    border: OutlineInputBorder(),
                  ),
                  items: [
                    for (final entry in FieldsTraitsScreen.entities.entries)
                      DropdownMenuItem(value: entry.key, child: Text(entry.value)),
                  ],
                  onChanged: (value) => setDialogState(() => entity = value ?? entity),
                ),
                DropdownButtonFormField<String>(
                  initialValue: FieldsTraitsScreen.types.containsKey(type) ? type : 'text',
                  decoration: const InputDecoration(
                    labelText: 'النوع',
                    border: OutlineInputBorder(),
                  ),
                  items: [
                    for (final entry in FieldsTraitsScreen.types.entries)
                      DropdownMenuItem(value: entry.key, child: Text(entry.value)),
                  ],
                  onChanged: (value) => setDialogState(() => type = value ?? type),
                ),
                if (type == 'select' || type == 'multi_select')
                  TextField(
                    controller: options,
                    minLines: 3,
                    maxLines: 6,
                    decoration: const InputDecoration(
                      labelText: 'الخيارات — خيارٌ في كل سطر',
                      border: OutlineInputBorder(),
                      alignLabelWithHint: true,
                    ),
                  ),
                // الترتيبُ بالسحب في القائمة لا بحقلٍ رقمي.
                TextField(
                  controller: group,
                  decoration: const InputDecoration(
                    labelText: 'المجموعة (اختياري)',
                    border: OutlineInputBorder(),
                  ),
                ),
                SwitchListTile(
                  contentPadding: EdgeInsets.zero,
                  title: const Text('مطلوبة'),
                  value: isRequired,
                  onChanged: (value) => setDialogState(() => isRequired = value),
                ),
                SwitchListTile(
                  contentPadding: EdgeInsets.zero,
                  title: const Text('مفعّلة'),
                  value: isActive,
                  onChanged: (value) => setDialogState(() => isActive = value),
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

    final deps = AppScope.of(context);

    await runConnected(
      context,
      () => deps.content.saveCustomField(
        uuid: field?.uuid,
        fieldKey: field?.key,
        entity: entity,
        label: label.text.trim(),
        type: type,
        options: [
          if (type == 'select' || type == 'multi_select')
            for (final line in options.text.split('\n'))
              if (line.trim().isNotEmpty) line.trim(),
        ],
        group: group.text,
        isRequired: isRequired,
        isActive: isActive,
      ),
      success: field == null ? 'أُضيفت الواصفة.' : 'حُفظت الواصفة.',
    );
  }

  Future<void> _delete(BuildContext context, CustomFieldDefinition field) async {
    final confirmed = await confirmAction(
      context,
      title: 'حذف الواصفة',
      message: 'ستُحذف «${field.label}» من الاستمارات، وتختفي قيمُها المحفوظة من العرض.',
      confirmLabel: 'حذف',
      destructive: true,
    );

    if (!confirmed || !context.mounted) {
      return;
    }

    final deps = AppScope.of(context);

    await runConnected(
      context,
      () => deps.content.deleteCustomField(field.uuid),
      success: 'حُذفت الواصفة.',
    );
  }
}

// ------------------------------------------------------------------ الصفات

class _TraitsTab extends StatelessWidget {
  const _TraitsTab();

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);
    // العامّةُ مشتركةٌ بين المعاهد: يكتبها ويرتّبها المشرفُ الأعلى والمبرمجُ ومشرفُ المعاهد وحدهم.
    final managesGlobal = deps.session.snapshot?.managesGlobalTraits ?? false;
    bool writable(TraitView trait) => !trait.isGlobal || managesGlobal;

    return _ListBody<TraitView>(
      // العامّةُ أوّلاً ثم صفاتُ المعهد — والسحبُ داخل القسم الواحد.
      stream: deps.content.watchTraits().map(
            (traits) => [
              ...traits.where((trait) => trait.isGlobal),
              ...traits.where((trait) => !trait.isGlobal),
            ],
          ),
      keyOf: (trait) => trait.uuid,
      groupOf: (trait) => trait.isGlobal,
      canDrag: writable,
      onReorder: (traits, global) => runConnected(
        context,
        () => deps.content.reorderTraits(
          [for (final trait in traits) trait.uuid],
          global: global == true,
        ),
        success: 'حُفظ الترتيب.',
      ),
      emptyMessage: 'لا صفات بعد.',
      createLabel: 'صفة جديدة',
      onCreate: () => _edit(context, managesGlobal: managesGlobal),
      itemBuilder: (context, trait) => ListTile(
        title: Text(trait.name),
        subtitle: Text(
          [
            FieldsTraitsScreen.polarities[trait.polarity] ?? trait.polarity,
            trait.isGlobal ? 'عامّة لكل المعاهد' : 'خاصّة بالمعهد',
            if (!trait.isActive) 'معطّلة',
          ].join(' · '),
        ),
        trailing: !writable(trait)
            ? const NzIcon(NzIcons.lockClosed, size: 18)
            : RowActionsMenu(
                actions: [
                  RowAction(
                    icon: NzIcons.edit,
                    label: 'تحرير',
                    onPressed: () => _edit(context, trait: trait),
                  ),
                  RowAction(
                    icon: NzIcons.trash,
                    label: 'حذف',
                    destructive: true,
                    onPressed: () => _delete(context, trait),
                  ),
                ],
              ),
      ),
    );
  }

  Future<void> _edit(
    BuildContext context, {
    TraitView? trait,
    bool managesGlobal = false,
  }) async {
    final name = TextEditingController(text: trait?.name ?? '');
    var polarity = trait?.polarity ?? 'positive';
    var isActive = trait?.isActive ?? true;
    // النطاقُ يُختار عند الإنشاء وحده، ولمن يكتب العامّة؛ وغيرُه يضيف صفاتِ معهده.
    bool? global = managesGlobal ? null : false;

    final saved = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (dialogContext, setDialogState) => AlertDialog(
          title: Text(trait == null ? 'صفة جديدة' : 'تحرير الصفة'),
          scrollable: true,
          content: SizedBox(
            width: 420,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              spacing: 12,
              children: [
                TextField(
                  controller: name,
                  autofocus: trait == null,
                  decoration: const InputDecoration(
                    labelText: 'الصفة',
                    border: OutlineInputBorder(),
                  ),
                ),
                DropdownButtonFormField<String>(
                  initialValue: polarity,
                  decoration: const InputDecoration(
                    labelText: 'النوع',
                    border: OutlineInputBorder(),
                  ),
                  items: [
                    for (final entry in FieldsTraitsScreen.polarities.entries)
                      DropdownMenuItem(value: entry.key, child: Text(entry.value)),
                  ],
                  onChanged: (value) => setDialogState(() => polarity = value ?? polarity),
                ),
                if (trait == null && managesGlobal)
                  DropdownButtonFormField<bool>(
                    initialValue: global,
                    hint: const Text('اختر النطاق'),
                    decoration: const InputDecoration(
                      labelText: 'النطاق',
                      border: OutlineInputBorder(),
                    ),
                    items: const [
                      DropdownMenuItem(value: true, child: Text('عامّة لكل المعاهد')),
                      DropdownMenuItem(value: false, child: Text('خاصّة بهذا المعهد')),
                    ],
                    onChanged: (value) => setDialogState(() => global = value),
                  ),
                SwitchListTile(
                  contentPadding: EdgeInsets.zero,
                  title: const Text('مفعّلة'),
                  value: isActive,
                  onChanged: (value) => setDialogState(() => isActive = value),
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
              onPressed: trait == null && global == null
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

    final deps = AppScope.of(context);

    await runConnected(
      context,
      () => deps.content.saveTrait(
        uuid: trait?.uuid,
        name: name.text.trim(),
        polarity: polarity,
        isActive: isActive,
        global: global ?? false,
      ),
      success: trait == null ? 'أُضيفت الصفة.' : 'حُفظت الصفة.',
    );
  }

  Future<void> _delete(BuildContext context, TraitView trait) async {
    final confirmed = await confirmAction(
      context,
      title: 'حذف الصفة',
      message: 'ستُحذف «${trait.name}». والصفةُ المُسندةُ إلى طلابٍ لا تُحذف — عطّلها بدلاً من ذلك.',
      confirmLabel: 'حذف',
      destructive: true,
    );

    if (!confirmed || !context.mounted) {
      return;
    }

    final deps = AppScope.of(context);

    await runConnected(
      context,
      () => deps.content.deleteTrait(trait.uuid),
      success: 'حُذفت الصفة.',
    );
  }
}

/// قائمةٌ تُرتَّب بالسحب والإفلات (بدل حقل «الترتيب» الرقمي).
///
/// [groupOf] يقسمها أقساماً لا يُسحب عنصرٌ من أحدها إلى غيره (الصفاتُ العامّة وصفاتُ المعهد)،
/// و[canDrag] يُخفي المقبضَ عمّا لا يملك المستخدمُ ترتيبَه. والترتيبُ يُعرض فوراً ثم يُرسَل،
/// ويعود من الخادم في السحب التالي.
class _ListBody<T> extends StatefulWidget {
  const _ListBody({
    required this.stream,
    required this.keyOf,
    required this.emptyMessage,
    required this.createLabel,
    required this.onCreate,
    required this.itemBuilder,
    this.groupOf,
    this.canDrag,
    this.onReorder,
  });

  final Stream<List<T>> stream;
  final String Function(T) keyOf;
  final Object? Function(T)? groupOf;
  final bool Function(T)? canDrag;
  final Future<void> Function(List<T> group, Object? groupKey)? onReorder;
  final String emptyMessage;
  final String createLabel;
  final VoidCallback onCreate;
  final Widget Function(BuildContext, T) itemBuilder;

  @override
  State<_ListBody<T>> createState() => _ListBodyState<T>();
}

class _ListBodyState<T> extends State<_ListBody<T>> {
  late final Stream<List<T>> _stream = widget.stream;

  /// الترتيبُ المحلي بعد سحبٍ لم يرجع أثرُه من الخادم بعد.
  List<T>? _pending;

  Object? _group(T item) => widget.groupOf?.call(item);

  /// [newIndex] بعد إزالة العنصر من موضعه (onReorderItem).
  void _reorder(List<T> rows, int oldIndex, int newIndex) {
    final moved = rows[oldIndex];
    final target = rows[newIndex];

    // لا يعبر عنصرٌ إلى قسمٍ آخر.
    if (_group(moved) != _group(target) || oldIndex == newIndex) {
      return;
    }

    final next = [...rows]
      ..removeAt(oldIndex)
      ..insert(newIndex, moved);

    setState(() => _pending = next);

    final group = _group(moved);
    widget.onReorder?.call(
      [for (final item in next) if (_group(item) == group) item],
      group,
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      floatingActionButton: FloatingActionButton.extended(
        onPressed: widget.onCreate,
        icon: const NzIcon(NzIcons.plus),
        label: Text(widget.createLabel),
      ),
      body: StreamBuilder<List<T>>(
        stream: _stream,
        builder: (context, snapshot) {
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }

          final fresh = snapshot.data!;
          final pending = _pending;
          // ما دام الترتيبُ المحلي لم يرجع من الخادم يُعرض هو؛ فإذا طابقه المخزنُ زال.
          final rows = pending != null &&
                  pending.length == fresh.length &&
                  pending.map(widget.keyOf).toSet().containsAll(fresh.map(widget.keyOf))
              ? pending
              : fresh;

          if (rows.isEmpty) {
            return EmptyState(message: widget.emptyMessage, icon: NzIcons.list);
          }

          return ReorderableListView.builder(
            padding: EdgeInsets.fromLTRB(context.gutter(), 16, context.gutter(), 96),
            buildDefaultDragHandles: false,
            itemCount: rows.length,
            onReorderItem: (oldIndex, newIndex) => _reorder(rows, oldIndex, newIndex),
            itemBuilder: (context, index) {
              final item = rows[index];
              final draggable = widget.onReorder != null && (widget.canDrag?.call(item) ?? false);

              return Column(
                key: ValueKey(widget.keyOf(item)),
                mainAxisSize: MainAxisSize.min,
                children: [
                  Row(
                    children: [
                      if (draggable)
                        ReorderableDragStartListener(
                          index: index,
                          child: const Padding(
                            padding: EdgeInsetsDirectional.only(start: 4, end: 4),
                            child: MouseRegion(
                              cursor: SystemMouseCursors.grab,
                              child: NzIcon(NzIcons.menu, size: 18, semanticLabel: 'اسحب لتغيير الترتيب'),
                            ),
                          ),
                        )
                      else
                        const SizedBox(width: 26),
                      Expanded(child: widget.itemBuilder(context, item)),
                    ],
                  ),
                  if (index < rows.length - 1) const Divider(height: 1),
                ],
              );
            },
          );
        },
      ),
    );
  }
}
