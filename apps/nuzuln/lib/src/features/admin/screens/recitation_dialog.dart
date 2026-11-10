import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';

import '../di/app_scope.dart';

/// تسجيلُ التسميع وتصحيحُه — **حوارٌ لا شاشة**، قرآناً أو حديثاً أو متناً.
///
/// وهذا هو الفرقُ عن تطبيق الأستاذ: هناك شاشةٌ تُدفَع فوق المكدّس لأن الهاتف لا
/// يسع اثنتين، وهنا حوارٌ فوق الكشف فيبقى الطالبُ وصفُّه ظاهرين خلفه.
///
/// **وقواعدُ المدى ليست هنا:** الجزءُ يقيّد السورتين، و«إلى» لا تسبق «من»،
/// والآيةُ محدودةٌ بسورتها — كلُّه في [RecitationDraft] داخل `mousqe_core`، ونظيرُه
/// للحديث والمتون [CurriculumRecitationDraft]، تستدعيهما هذه الشاشةُ وشاشةُ الأستاذ
/// بحرفهما. وما هنا **رسمُ الحقول لا حكمُها**.
///
/// **والقسمُ أوّلُ ما في الحوار، والقرآن مختارٌ عند كل فتح.** والحديثُ والمتون
/// لمن يملك صلاحيتهما (`recitations.hadith` و`recitations.mutun`).
///
/// **ولا أسطرَ ولا نقاطَ تُحسب:** الخادم يحسبهما من المدى ويجمّدهما وقت التسجيل
/// ([API.md §6](../../../../../docs/API.md)).
Future<void> showRecitationDialog({
  required BuildContext context,
  required SessionView session,
  required RosterEntry entry,
  RecitationEntry? recitation,
  RecitationEntry? last,
}) {
  return showDialog<void>(
    context: context,
    builder: (_) => _RecitationDialog(
      session: session,
      entry: entry,
      recitation: recitation,
      last: last,
    ),
  );
}

class _RecitationDialog extends StatefulWidget {
  const _RecitationDialog({
    required this.session,
    required this.entry,
    this.recitation,
    this.last,
  });

  final SessionView session;
  final RosterEntry entry;
  final RecitationEntry? recitation;

  /// آخر تسميعٍ قرآنيٍّ للطالب — منه يُفتح التسميع الجديد حيث وقف.
  final RecitationEntry? last;

  @override
  State<_RecitationDialog> createState() => _RecitationDialogState();
}

class _RecitationDialogState extends State<_RecitationDialog> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _fromAyah;
  late final TextEditingController _toAyah;
  late final TextEditingController _notes;

  /// مسوّدةُ القرآن — وفيها ما يشترك فيه الأقسام: التقديرُ والمعرّف.
  late final RecitationDraft _draft;

  RecitationCategory _category = RecitationCategory.quran;

  /// مسوّدةُ الحديث أو المتن — تُبنى حين يُختار قسمُها، بعد قراءة بنوده وآخرِ ما سُمِّع منه.
  CurriculumRecitationDraft? _curriculum;

  bool _loading = false;
  bool _busy = false;

  @override
  void initState() {
    super.initState();

    final existing = widget.recitation;

    if (existing != null && existing.item != null) {
      _draft = RecitationDraft(
        uuid: existing.uuid,
        grade: existing.grade,
        notes: existing.notes,
      );
      _category = existing.category;
      WidgetsBinding.instance.addPostFrameCallback(
        (_) => _openCategory(existing.category, editing: existing),
      );
    } else {
      _draft = existing == null
          ? RecitationDraft.resuming(widget.last)
          : RecitationDraft.from(
              uuid: existing.uuid,
              type: existing.type,
              grade: existing.grade,
              fromSurah: existing.fromSurah!,
              fromAyah: existing.fromAyah,
              toSurah: existing.toSurah!,
              toAyah: existing.toAyah,
              juz: existing.juz,
              notes: existing.notes,
            );
    }

    _fromAyah = TextEditingController(text: '${_draft.fromAyah}');
    _toAyah = TextEditingController(text: '${_draft.toAyah}');
    _notes = TextEditingController(text: _draft.notes ?? '');
  }

  @override
  void dispose() {
    _fromAyah.dispose();
    _toAyah.dispose();
    _notes.dispose();
    super.dispose();
  }

  /// الحقلان النصّيان يتبعان المسوّدة: تغييرُ الجزء أو السورة أو البند يعيد ضبط المدى فيهما.
  void _sync(void Function() change) {
    setState(() {
      change();

      final curriculum = _curriculum;

      if (_category == RecitationCategory.quran || curriculum == null) {
        _fromAyah.text = '${_draft.fromAyah}';
        _toAyah.text = '${_draft.toAyah}';
      } else {
        _fromAyah.text = '${curriculum.from}';
        _toAyah.text = '${curriculum.to}';
      }
    });
  }

  /// يفتح القسمَ حيث وقف الطالب فيه — أو على التسميع المصحَّح نفسه.
  Future<void> _openCategory(
    RecitationCategory category, {
    RecitationEntry? editing,
  }) async {
    // ما كُتب في حقلَي القرآن يبقى في مسوّدته إن عاد إليه.
    if (_category == RecitationCategory.quran) {
      _draft.setFromAyah(int.tryParse(_fromAyah.text.trim()));
      _draft.setToAyah(int.tryParse(_toAyah.text.trim()));
    }

    if (category == RecitationCategory.quran) {
      _sync(() {
        _category = category;
        _curriculum = null;
      });

      return;
    }

    setState(() {
      _category = category;
      _loading = true;
    });

    final circles = AppScope.of(context).circles;
    final items = await circles.recitationItems(category);
    final last = editing == null
        ? await circles.lastRecitationOf(
            widget.entry.studentId,
            category: category,
          )
        : null;

    if (!mounted || _category != category) {
      return;
    }

    _sync(() {
      _curriculum = editing == null
          ? CurriculumRecitationDraft.resuming(category, items, last)
          : CurriculumRecitationDraft.from(category, items, editing);
      _loading = false;
    });
  }

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);
    final canRecord = widget.session.exists;
    final allowed = RecitationCategory.allowed(deps.session.can);
    final isQuran = _category == RecitationCategory.quran;
    final curriculum = _curriculum;

    return AlertDialog(
      title: Text(
        _draft.isEditing
            ? 'تعديل تسميع ${widget.entry.fullName}'
            : 'تسميع ${widget.entry.fullName}',
      ),
      content: SizedBox(
        width: 560,
        child: Form(
          key: _formKey,
          autovalidateMode: AutovalidateMode.onUserInteraction,
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (!canRecord)
                  const Padding(
                    padding: EdgeInsets.only(bottom: 12),
                    // التسميع يُعلَّق على جلسة، فلا بدّ من فتحها أولاً — والفتحُ
                    // يقع بحفظ التفقّد ولو بلا شبكة.
                    child: Text('افتح جلسة اليوم بحفظ التفقّد أولاً.'),
                  ),
                // القسمُ أوّلاً — والقسمُ الذي لم يُؤذن به يظهر معطَّلاً، وتصحيحُ
                // تسميعٍ قائم لا ينقله من قسمه.
                SegmentedButton<RecitationCategory>(
                  showSelectedIcon: false,
                  segments: [
                    for (final category in RecitationCategory.values)
                      ButtonSegment(
                        value: category,
                        label: Text(category.label),
                        enabled:
                            allowed.contains(category) && !_draft.isEditing,
                      ),
                  ],
                  selected: {_category},
                  onSelectionChanged: (values) => _openCategory(values.first),
                ),
                const SizedBox(height: 16),
                if (isQuran)
                  ..._quranFields()
                else if (_loading || curriculum == null)
                  const Padding(
                    padding: EdgeInsets.symmetric(vertical: 24),
                    child: Center(child: CircularProgressIndicator()),
                  )
                else
                  ..._curriculumFields(curriculum),
                const SizedBox(height: 12),
                DropdownButtonFormField<RecitationGrade?>(
                  initialValue: _draft.grade,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'التقدير'),
                  items: [
                    for (final entry in recitationGradeLabels.entries)
                      DropdownMenuItem(
                        value: entry.key,
                        child: Text(entry.value),
                      ),
                    const DropdownMenuItem(
                      value: null,
                      child: Text('بلا تقدير'),
                    ),
                  ],
                  onChanged: (value) => setState(() => _draft.grade = value),
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _notes,
                  maxLines: 2,
                  decoration: const InputDecoration(labelText: 'ملاحظات'),
                ),
              ],
            ),
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('إلغاء'),
        ),
        FilledButton(
          onPressed:
              _busy ||
                  !canRecord ||
                  _loading ||
                  !allowed.contains(_category) ||
                  (!isQuran && curriculum?.item == null)
              ? null
              : _submit,
          child: Text(_draft.isEditing ? 'حفظ التعديل' : 'حفظ التسميع'),
        ),
      ],
    );
  }

  List<Widget> _quranFields() => [
    SegmentedButton<RecitationType>(
      showSelectedIcon: false,
      segments: const [
        ButtonSegment(value: RecitationType.hifz, label: Text('حفظ')),
        ButtonSegment(value: RecitationType.tilawah, label: Text('تلاوة')),
      ],
      selected: {_draft.type},
      onSelectionChanged: (values) =>
          setState(() => _draft.type = values.first),
    ),
    const SizedBox(height: 16),
    // الجزء أولاً: هو ما يقيّد القائمتين تحته.
    DropdownButtonFormField<int>(
      initialValue: _draft.juz,
      isExpanded: true,
      decoration: const InputDecoration(labelText: 'الجزء'),
      items: [
        for (var juz = 1; juz <= 30; juz++)
          DropdownMenuItem(value: juz, child: Text('الجزء $juz')),
      ],
      onChanged: (value) =>
          value == null ? null : _sync(() => _draft.pickJuz(value)),
    ),
    const SizedBox(height: 12),
    _RangeRow(
      label: 'من',
      surah: _draft.fromSurah,
      surahs: _draft.fromSurahOptions,
      ayahController: _fromAyah,
      onSurah: (surah) => _sync(() => _draft.pickFromSurah(surah)),
      validator: _draft.fromAyahError,
    ),
    const SizedBox(height: 12),
    _RangeRow(
      label: 'إلى',
      surah: _draft.toSurah,
      surahs: _draft.toSurahOptions,
      ayahController: _toAyah,
      onSurah: (surah) => _sync(() => _draft.pickToSurah(surah)),
      validator: (value) => _draft.toAyahError(value, _fromAyah.text),
    ),
  ];

  List<Widget> _curriculumFields(CurriculumRecitationDraft curriculum) {
    final unit = curriculum.category.unitLabel;

    if (curriculum.items.isEmpty) {
      return const [
        Padding(
          padding: EdgeInsets.symmetric(vertical: 12),
          child: Text('لا بنودَ فعّالة في هذا القسم — تُضاف من شاشة المناهج.'),
        ),
      ];
    }

    return [
      // البندُ يقيّد المدى: «من» و«إلى» رقما حديثٍ أو بيتٍ داخله.
      DropdownButtonFormField<RecitationItem>(
        key: ValueKey('item-${curriculum.category.name}'),
        initialValue: curriculum.item,
        isExpanded: true,
        decoration: const InputDecoration(labelText: 'البند'),
        items: [
          for (final item in curriculum.items)
            DropdownMenuItem(
              value: item,
              child: Text('${item.name} (${item.unitCount})'),
            ),
        ],
        onChanged: (item) =>
            item == null ? null : _sync(() => curriculum.pickItem(item)),
      ),
      const SizedBox(height: 12),
      Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 12,
        children: [
          Expanded(
            child: TextFormField(
              controller: _fromAyah,
              keyboardType: TextInputType.number,
              decoration: InputDecoration(labelText: 'من $unit'),
              validator: curriculum.fromError,
            ),
          ),
          Expanded(
            child: TextFormField(
              controller: _toAyah,
              keyboardType: TextInputType.number,
              decoration: InputDecoration(
                labelText: 'إلى $unit',
                helperText: 'من 1 إلى ${curriculum.item?.unitCount ?? 1}',
              ),
              validator: (value) => curriculum.toError(value, _fromAyah.text),
            ),
          ),
        ],
      ),
    ];
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate() || _busy) {
      return;
    }

    final curriculum = _curriculum;
    final isQuran = _category == RecitationCategory.quran;

    if (!isQuran && curriculum?.item == null) {
      return;
    }

    setState(() => _busy = true);
    final deps = AppScope.of(context);
    final navigator = Navigator.of(context);
    final messenger = ScaffoldMessenger.of(context);

    try {
      await deps.circles.saveRecitation(
        session: widget.session,
        studentId: widget.entry.studentId,
        studentUuid: widget.entry.studentUuid,
        type: isQuran ? _draft.type : RecitationType.hifz,
        fromSurah: isQuran ? _draft.fromSurah : null,
        fromAyah: int.parse(_fromAyah.text),
        toSurah: isQuran ? _draft.toSurah : null,
        toAyah: int.parse(_toAyah.text),
        grade: _draft.grade,
        juz: isQuran ? _draft.juz : null,
        item: isQuran ? null : curriculum!.item,
        notes: _notes.text.trim(),
        // المعرّف نفسه ⇒ الخادم يصحّح ولا يضيف ثانيةً (API.md §6).
        uuid: _draft.uuid,
      );

      deps.sync.syncNow();
      messenger.showSnackBar(
        SnackBar(
          content: Text(
            _draft.isEditing
                ? 'صُفَّ التصحيح للمزامنة — النقاط يعيد الخادم حسابها.'
                : 'صُفَّ التسميع للمزامنة — النقاط يحسبها الخادم.',
          ),
        ),
      );
      navigator.pop();
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }
}

/// طرفُ مدى: سورةٌ من قائمةٍ محصورة، وآيةٌ محدودةٌ بعدد آياتها.
class _RangeRow extends StatelessWidget {
  const _RangeRow({
    required this.label,
    required this.surah,
    required this.surahs,
    required this.ayahController,
    required this.onSurah,
    required this.validator,
  });

  final String label;
  final int surah;
  final List<int> surahs;
  final TextEditingController ayahController;
  final ValueChanged<int> onSurah;
  final FormFieldValidator<String> validator;

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 12,
      children: [
        Expanded(
          flex: 3,
          child: DropdownButtonFormField<int>(
            initialValue: surahs.contains(surah) ? surah : null,
            isExpanded: true,
            decoration: InputDecoration(labelText: '$label سورة'),
            items: [
              for (final number in surahs)
                DropdownMenuItem(
                  value: number,
                  child: Text('$number. ${Quran.name(number)}'),
                ),
            ],
            onChanged: (value) => value == null ? null : onSurah(value),
          ),
        ),
        Expanded(
          flex: 2,
          child: TextFormField(
            controller: ayahController,
            keyboardType: TextInputType.number,
            decoration: InputDecoration(
              labelText: '$label آية',
              helperText: 'من 1 إلى ${Quran.ayahs(surah)}',
            ),
            validator: validator,
          ),
        ),
      ],
    );
  }
}
