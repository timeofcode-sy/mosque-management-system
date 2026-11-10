import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../di/app_scope.dart';
import '../../widgets/adaptive.dart';
import 'library_common.dart';

String _day(DateTime date) => date.toIso8601String().substring(0, 10);

/// تحدّياتُ القراءة — كما في اللوحة: «أربعةُ كتب في رمضان»، لمستوى حلقاتٍ أو للمعهد كلّه، بمكافأةٍ من
/// نقاط المكتبة. يُنجَز التحدّي وحده عند الإرجاع الذي يبلغ به الطالبُ الهدف.
class LibraryChallengesBody extends StatelessWidget {
  const LibraryChallengesBody({super.key});

  @override
  Widget build(BuildContext context) {
    final library = AppScope.of(context).library;

    return LibraryOnline<(LibraryOverview, List<LibraryChallenge>)>(
      load: () async => (await library.overview(), await library.challenges()),
      builder: (context, data, reload) {
        final (overview, challenges) = data;

        Future<void> edit(LibraryChallenge? challenge) async {
          if (await showLibraryForm<bool>(context, (_) => _ChallengeForm(overview: overview, challenge: challenge)) == true) {
            reload();
          }
        }

        return ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.fromLTRB(context.gutter(), NzSpace.s4, context.gutter(), 96),
          children: [
            FilledButton.icon(
              key: const ValueKey('new-challenge'),
              onPressed: () => edit(null),
              icon: const NzIcon(NzIcons.plus, size: 18),
              label: const Text('تحدٍّ جديد'),
            ),
            const SizedBox(height: NzSpace.s3),
            if (challenges.isEmpty) const EmptyState(message: 'لا تحدّياتٍ بعد — أنشئ أوّلها: «أربعة كتب هذا الشهر».', icon: NzIcons.flame),
            for (final challenge in challenges) _ChallengeCard(challenge: challenge, onTap: () => edit(challenge)),
          ],
        );
      },
    );
  }
}

class _ChallengeCard extends StatelessWidget {
  const _ChallengeCard({required this.challenge, required this.onTap});

  final LibraryChallenge challenge;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final status = challenge.statusOn(_day(DateTime.now()));
    final running = status == 'جارٍ';
    final ink = running ? NzBrand.mist : c.ink;
    final soft = running ? NzBrand.mist.withValues(alpha: 0.8) : c.inkMuted;
    final target = [
      '${challenge.targetBooks} كتب',
      if (challenge.targetPages != null) ' و${challenge.targetPages} صفحة',
      if (challenge.shelf != null) ' من «${challenge.shelf}»',
      ' · ${challenge.circleLevel == null ? 'للمعهد كلّه' : 'للمستوى ${challenge.circleLevel}'}',
    ].join();

    return Card(
      color: running ? NzBrand.night : null,
      margin: const EdgeInsets.only(bottom: NzSpace.s3),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(NzSpace.s4),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: NzSpace.s1,
            children: [
              Row(
                spacing: NzSpace.s2,
                children: [
                  NzIcon(NzIcons.flame, size: 20, color: running ? NzBrand.bronze : c.inkMuted),
                  Expanded(child: Text(challenge.title, style: NzType.title.copyWith(color: ink))),
                  NzTag(status),
                ],
              ),
              Text(target, style: NzType.caption.copyWith(color: soft)),
              Text('${challenge.startsOn} — ${challenge.endsOn}', style: NzType.caption.copyWith(color: soft)),
              Text(
                '${libraryBonus(challenge.rewardPoints)} نقطة · أنجزه ${challenge.completionsCount ?? 0}',
                style: NzType.label.copyWith(color: ink, fontWeight: FontWeight.w600),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _ChallengeForm extends StatefulWidget {
  const _ChallengeForm({required this.overview, this.challenge});

  final LibraryOverview overview;
  final LibraryChallenge? challenge;

  @override
  State<_ChallengeForm> createState() => _ChallengeFormState();
}

class _ChallengeFormState extends State<_ChallengeForm> {
  late final _title = TextEditingController(text: widget.challenge?.title ?? '');
  late final _description = TextEditingController(text: widget.challenge?.description ?? '');
  late final _books = TextEditingController(text: '${widget.challenge?.targetBooks ?? 4}');
  late final _pages = TextEditingController(text: widget.challenge?.targetPages?.toString() ?? '');
  late final _reward = TextEditingController(text: libraryNumber(widget.challenge?.rewardPoints ?? 20));
  late String _startsOn = widget.challenge?.startsOn ?? _day(DateTime.now());
  late String _endsOn = widget.challenge?.endsOn ?? _day(DateTime(DateTime.now().year, DateTime.now().month + 1, DateTime.now().day));
  late String? _shelf = widget.challenge?.shelfUuid;
  late String? _level = widget.challenge?.circleLevel;
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    for (final controller in [_title, _description, _books, _pages, _reward]) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _run(Future<void> Function(LibraryRepository library) action) async {
    setState(() {
      _busy = true;
      _error = null;
    });

    try {
      await action(AppScope.of(context).library);

      if (mounted) {
        Navigator.pop(context, true);
      }
    } on Object catch (error) {
      setState(() {
        _busy = false;
        _error = messageFor(error);
      });
    }
  }

  Future<void> _save() async {
    final books = int.tryParse(_books.text.trim());
    final reward = num.tryParse(_reward.text.trim());

    if (_title.text.trim().isEmpty || books == null || reward == null) {
      setState(() => _error = 'العنوانُ وعددُ الكتب والمكافأةُ مطلوبة.');

      return;
    }

    await _run(
      (library) => library.saveChallenge(
        uuid: widget.challenge?.uuid,
        title: _title.text.trim(),
        description: _description.text,
        startsOn: _startsOn,
        endsOn: _endsOn,
        targetBooks: books,
        targetPages: int.tryParse(_pages.text.trim()),
        shelfUuid: _shelf,
        circleLevel: _level,
        rewardPoints: reward,
      ),
    );
  }

  Future<void> _delete() async {
    if (await confirmLibraryAction(context, 'حذفُ التحدّي؟ تبقى مكافآتُ من أنجزه.') && mounted) {
      await _run((library) => library.deleteChallenge(widget.challenge!.uuid));
    }
  }

  Future<void> _pickDate(String current, ValueChanged<String> apply) async {
    final picked = await showDatePicker(
      context: context,
      initialDate: DateTime.tryParse(current) ?? DateTime.now(),
      firstDate: DateTime(2020),
      lastDate: DateTime(2100),
    );

    if (picked != null) {
      setState(() => apply(_day(picked)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    Widget date(String label, String value, ValueChanged<String> apply) => Expanded(
          child: InkWell(
            onTap: () => _pickDate(value, apply),
            child: InputDecorator(decoration: InputDecoration(labelText: label), child: Text(value)),
          ),
        );

    Widget number(TextEditingController controller, String label, {bool decimal = false}) => Expanded(
          child: TextField(
            controller: controller,
            keyboardType: TextInputType.numberWithOptions(decimal: decimal),
            decoration: InputDecoration(labelText: label),
          ),
        );

    return LibraryFormScaffold(
      title: widget.challenge == null ? 'تحدٍّ جديد' : 'تعديل تحدٍّ',
      error: _error,
      danger: widget.challenge == null
          ? null
          : TextButton.icon(
            onPressed: _busy ? null : _delete,
            icon: NzIcon(NzIcons.trash, size: 18, color: c.danger),
            label: Text('حذف', style: TextStyle(color: c.danger)),
            ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('إلغاء')),
        FilledButton(onPressed: _busy ? null : _save, child: const Text('حفظ')),
      ],
      children: [
        TextField(
          key: const ValueKey('challenge-title'),
          controller: _title,
          decoration: const InputDecoration(labelText: 'العنوان', hintText: 'أربعة كتب في رمضان'),
        ),
        TextField(controller: _description, minLines: 2, maxLines: 3, decoration: const InputDecoration(labelText: 'الوصف (اختياري)')),
        Row(
          spacing: NzSpace.s3,
          children: [date('من', _startsOn, (value) => _startsOn = value), date('إلى', _endsOn, (value) => _endsOn = value)],
        ),
        Row(
          spacing: NzSpace.s3,
          children: [number(_books, 'عدد الكتب'), number(_pages, 'الصفحات (اختياري)'), number(_reward, 'المكافأة', decimal: true)],
        ),
        DropdownButtonFormField<String?>(
          initialValue: _shelf,
          isExpanded: true,
          decoration: const InputDecoration(labelText: 'من تصنيف'),
          items: [
            const DropdownMenuItem(child: Text('أيّ تصنيف')),
            for (final shelf in widget.overview.shelves) DropdownMenuItem(value: shelf.uuid, child: Text(shelf.name)),
          ],
          onChanged: (value) => setState(() => _shelf = value),
        ),
        DropdownButtonFormField<String?>(
          initialValue: _level,
          isExpanded: true,
          decoration: const InputDecoration(labelText: 'لمستوى'),
          items: [
            const DropdownMenuItem(child: Text('المعهد كلّه')),
            for (final level in widget.overview.levels) DropdownMenuItem(value: level, child: Text(level)),
          ],
          onChanged: (value) => setState(() => _level = value),
        ),
      ],
    );
  }
}
