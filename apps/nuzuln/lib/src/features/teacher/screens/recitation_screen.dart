import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';

/// تسجيل التسميع وتصحيحه — قرآناً، أو حديثاً، أو متناً.
///
/// **لا أسطر ولا نقاط تُحسب هنا.** الخادم يحسبهما من المدى ويجمّدهما وقت
/// التسجيل ([API.md §6](../../../../../../../docs/API.md))، فحسابُهما في العميل يخلق
/// مصدرَ حقيقةٍ ثانياً يختلف عن الأول عند أول تعديلٍ في جدول الأسطر.
///
/// **وقواعدُ المدى ليست هنا** 🔄 م.6.4: الجزءُ يقيّد السورتين، و«إلى» لا تسبق
/// «من»، والآيةُ محدودةٌ بسورتها — كلُّه في [RecitationDraft] داخل `mousqe_core`،
/// ونظيرُه للحديث والمتون [CurriculumRecitationDraft]، لأن حوارَ الديسكتوب يحتاجهما
/// بحرفهما. وما بقي هنا **رسمُ الحقول لا حكمُها**.
///
/// **والقسمُ أوّلُ ما في الشاشة، والقرآن مختارٌ عند كل فتح.** والحديثُ والمتون لمن
/// أذن له المعهدُ بهما من بطاقته (`recitations.hadith` و`recitations.mutun`).
class RecitationScreen extends StatefulWidget {
  const RecitationScreen({
    super.key,
    required this.session,
    required this.entry,
    this.recitation,
    this.last,
  });

  final SessionView session;
  final RosterEntry entry;

  /// تسميعٌ مسجَّل يُفتح لتصحيحه — و`null` يعني تسميعاً جديداً.
  final RecitationEntry? recitation;

  /// آخر تسميعٍ قرآنيٍّ للطالب — منه يُفتح التسميع الجديد حيث وقف ([RecitationDraft.resuming]).
  final RecitationEntry? last;

  @override
  State<RecitationScreen> createState() => _RecitationScreenState();
}

class _RecitationScreenState extends State<RecitationScreen> {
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

  bool get _isEditing => _draft.isEditing;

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
      _syncFields();
    });
  }

  void _syncFields() {
    final curriculum = _curriculum;

    if (_category == RecitationCategory.quran || curriculum == null) {
      _fromAyah.text = '${_draft.fromAyah}';
      _toAyah.text = '${_draft.toAyah}';
    } else {
      _fromAyah.text = '${curriculum.from}';
      _toAyah.text = '${curriculum.to}';
    }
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

    final repository = AppScope.of(context).repository;
    final items = await repository.recitationItems(category);
    final last = editing == null
        ? await repository.lastRecitationOf(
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
      await deps.repository.saveRecitation(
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
            _isEditing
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

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);
    final canRecord = widget.session.exists;
    final allowed = RecitationCategory.allowed(deps.session.can);
    final isQuran = _category == RecitationCategory.quran;
    final curriculum = _curriculum;

    return Scaffold(
      appBar: AppBar(title: Text(_isEditing ? 'تعديل تسميع' : 'تسجيل تسميع')),
      body: Form(
        key: _formKey,
        autovalidateMode: AutovalidateMode.onUserInteraction,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Row(
              spacing: 12,
              children: [
                StudentAvatar(photoPath: widget.entry.photoPath, size: 44),
                Expanded(
                  child: Text(
                    widget.entry.fullName,
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 16),
            if (!canRecord)
              const Padding(
                padding: EdgeInsets.only(bottom: 12),
                // التسميع يُعلَّق على جلسة، فلا بدّ من فتحها أولاً — والفتحُ يقع
                // بحفظ التفقّد ولو بلا شبكة.
                child: Text('افتح جلسة اليوم من شاشة التفقّد أولاً.'),
              ),
            // القسمُ أوّلاً — والقسمُ الذي لم يُؤذن به يظهر معطَّلاً، وتصحيحُ
            // تسميعٍ قائم لا ينقله من قسمه.
            SizedBox(
              width: double.infinity,
              child: SegmentedButton<RecitationCategory>(
                showSelectedIcon: false,
                segments: [
                  for (final category in RecitationCategory.values)
                    ButtonSegment(
                      value: category,
                      label: Text(category.label),
                      enabled: allowed.contains(category) && !_isEditing,
                    ),
                ],
                selected: {_category},
                onSelectionChanged: (values) => _openCategory(values.first),
              ),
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
            const SizedBox(height: 16),
            DropdownButtonFormField<RecitationGrade?>(
              initialValue: _draft.grade,
              decoration: const InputDecoration(labelText: 'التقدير'),
              items: const [
                DropdownMenuItem(
                  value: RecitationGrade.excellent,
                  child: Text('ممتاز'),
                ),
                DropdownMenuItem(
                  value: RecitationGrade.veryGood,
                  child: Text('جيد جداً'),
                ),
                DropdownMenuItem(
                  value: RecitationGrade.good,
                  child: Text('جيد'),
                ),
                DropdownMenuItem(value: null, child: Text('بلا تقدير')),
              ],
              onChanged: (value) => setState(() => _draft.grade = value),
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _notes,
              maxLines: 3,
              decoration: const InputDecoration(labelText: 'ملاحظات'),
            ),
            const SizedBox(height: 24),
            FilledButton(
              onPressed:
                  _busy ||
                      !canRecord ||
                      _loading ||
                      !allowed.contains(_category) ||
                      (!isQuran && curriculum?.item == null)
                  ? null
                  : _submit,
              child: Text(_isEditing ? 'حفظ التعديل' : 'حفظ التسميع'),
            ),
          ],
        ),
      ),
    );
  }

  List<Widget> _quranFields() => [
    SizedBox(
      width: double.infinity,
      child: SegmentedButton<RecitationType>(
        showSelectedIcon: false,
        segments: const [
          ButtonSegment(value: RecitationType.hifz, label: Text('حفظ')),
          ButtonSegment(value: RecitationType.tilawah, label: Text('تلاوة')),
        ],
        selected: {_draft.type},
        onSelectionChanged: (values) =>
            setState(() => _draft.type = values.first),
      ),
    ),
    const SizedBox(height: 16),
    // الجزء أولاً: هو ما يقيّد القائمتين تحته.
    DropdownButtonFormField<int>(
      initialValue: _draft.juz,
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
