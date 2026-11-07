import 'dart:async';

import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../di/app_scope.dart';
import '../../widgets/adaptive.dart';
import 'library_common.dart';

/// أرشيفُ الإعارات — كما في اللوحة: ما أُرجع بمستواه ونقاطه، وتصحيحُ تقييمٍ أخطأ فيه أمينُ المكتبة،
/// وإلغاءُ إعارةٍ سُجّلت خطأً.
class LibraryArchiveBody extends StatefulWidget {
  const LibraryArchiveBody({super.key});

  @override
  State<LibraryArchiveBody> createState() => _LibraryArchiveBodyState();
}

class _LibraryArchiveBodyState extends State<LibraryArchiveBody> {
  final _search = TextEditingController();
  Timer? _debounce;
  List<LibraryLoan> _loans = const [];
  int _page = 1;
  bool _hasMore = false;
  bool _loaded = false;
  bool _loadingMore = false;
  Object? _error;

  LibraryRepository get _library => AppScope.of(context).library;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_loaded && _error == null) {
      _load();
    }
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _search.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final result = await _library.loansPage(returned: true, query: _search.text);

      if (mounted) {
        setState(() {
          _loans = result.items;
          _hasMore = result.hasMore;
          _page = 1;
          _loaded = true;
          _error = null;
        });
      }
    } on Object catch (error) {
      if (mounted) {
        setState(() => _error = error);
      }
    }
  }

  Future<void> _more() async {
    setState(() => _loadingMore = true);

    try {
      final result = await _library.loansPage(returned: true, query: _search.text, page: _page + 1);

      if (mounted) {
        setState(() {
          _loans = [..._loans, ...result.items];
          _hasMore = result.hasMore;
          _page++;
        });
      }
    } on Object catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(messageFor(error))));
      }
    } finally {
      if (mounted) {
        setState(() => _loadingMore = false);
      }
    }
  }

  Future<void> _correct(LibraryLoan loan) async {
    if (await showLibraryForm<bool>(context, (_) => _CorrectForm(loan: loan)) == true) {
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_error != null && !_loaded) {
      return LibraryFailure(
        error: _error!,
        onRetry: () {
          setState(() => _error = null);
          _load();
        },
      );
    }

    if (!_loaded) {
      return const Center(child: CircularProgressIndicator());
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: EdgeInsets.fromLTRB(context.gutter(), NzSpace.s4, context.gutter(), 96),
        children: [
          LibrarySearchField(
            controller: _search,
            hint: 'ابحث بالكتاب أو الطالب',
            onChanged: (_) {
              _debounce?.cancel();
              _debounce = Timer(const Duration(milliseconds: 300), _load);
            },
          ),
          const SizedBox(height: NzSpace.s3),
          if (_loans.isEmpty) const EmptyState(message: 'لا إعاراتٍ مُرجَعة بعد.', icon: NzIcons.archive),
          for (final loan in _loans) _ArchiveCard(loan: loan, onCorrect: () => _correct(loan)),
          if (_hasMore) LibraryLoadMore(busy: _loadingMore, onPressed: _more),
        ],
      ),
    );
  }
}

class _ArchiveCard extends StatelessWidget {
  const _ArchiveCard({required this.loan, required this.onCorrect});

  final LibraryLoan loan;
  final VoidCallback onCorrect;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Card(
      margin: const EdgeInsets.only(bottom: NzSpace.s2),
      child: Padding(
        padding: const EdgeInsets.all(NzSpace.s3),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 4,
          children: [
            Row(
              spacing: NzSpace.s2,
              children: [
                Expanded(
                  child: Text('[${loan.book?.code ?? ''}] ${loan.book?.title ?? '—'}', style: NzType.label.copyWith(color: c.ink, fontWeight: FontWeight.w600)),
                ),
                NzTag(libraryBonus(loan.points), bronze: true),
              ],
            ),
            Text(loan.student ?? '—', style: NzType.caption.copyWith(color: c.inkMuted)),
            Wrap(
              spacing: NzSpace.s2,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Text('الإعارة ${loan.loanedOn ?? ''}', style: NzType.caption.copyWith(color: c.inkMuted)),
                Text('الإرجاع ${loan.returnedOn ?? ''}', style: NzType.caption.copyWith(color: c.inkMuted)),
                if (!loan.onTime) Text('متأخر', style: NzType.caption.copyWith(color: c.danger, fontWeight: FontWeight.w600)),
              ],
            ),
            Text(loan.levelLabel ?? '', style: NzType.caption.copyWith(color: c.ink)),
            if ((loan.notes ?? '').isNotEmpty) Text(loan.notes!, style: NzType.caption.copyWith(color: c.inkMuted)),
            Align(
              alignment: AlignmentDirectional.centerEnd,
              child: TextButton.icon(onPressed: onCorrect, icon: const NzIcon(NzIcons.edit, size: 16), label: const Text('تصحيح')),
            ),
          ],
        ),
      ),
    );
  }
}

class _CorrectForm extends StatefulWidget {
  const _CorrectForm({required this.loan});

  final LibraryLoan loan;

  @override
  State<_CorrectForm> createState() => _CorrectFormState();
}

class _CorrectFormState extends State<_CorrectForm> {
  late String _level = widget.loan.level ?? 'read';
  late bool _onTime = widget.loan.onTime;
  late final _notes = TextEditingController(text: widget.loan.notes ?? '');
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _notes.dispose();
    super.dispose();
  }

  Future<void> _run(Future<void> Function(LibraryRepository library) action, String done) async {
    setState(() {
      _busy = true;
      _error = null;
    });

    final messenger = ScaffoldMessenger.of(context);

    try {
      await action(AppScope.of(context).library);
      messenger.showSnackBar(SnackBar(content: Text(done)));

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

  Future<void> _cancel() async {
    if (await confirmLibraryAction(context, 'إلغاءُ الإعارة كلّها؟ تسقط نقاطها.', confirm: 'إلغاء الإعارة') && mounted) {
      await _run((library) => library.cancelLoan(widget.loan.uuid), 'أُلغيت الإعارة وسقطت نقاطها من مجموع الطالب.');
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return LibraryFormScaffold(
      title: 'تصحيح التقييم',
      error: _error,
      danger: TextButton.icon(
        onPressed: _busy ? null : _cancel,
          icon: NzIcon(NzIcons.trash, size: 18, color: c.danger),
          label: Text('إلغاء الإعارة', style: TextStyle(color: c.danger)),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('إغلاق')),
        FilledButton(
          onPressed: _busy
              ? null
              : () => _run(
                    (library) => library.correctLoan(widget.loan.uuid, level: _level, onTime: _onTime, notes: _notes.text),
                    'صُحّح التقييم وأُعيد حسابُ نقاط الإعارة.',
                  ),
          child: const Text('حفظ'),
        ),
      ],
      children: [
        Text('مستوى الإنجاز', style: NzType.label.copyWith(color: c.ink)),
        RadioGroup<String>(
          groupValue: _level,
          onChanged: (value) => setState(() => _level = value ?? _level),
          child: Column(
            children: [
              for (final MapEntry(key: value, value: label) in readingLevels.entries)
                RadioListTile<String>(value: value, title: Text(label), contentPadding: EdgeInsets.zero, dense: true),
            ],
          ),
        ),
        CheckboxListTile(
          value: _onTime,
          onChanged: (value) => setState(() => _onTime = value ?? _onTime),
          title: const Text('التزم بموعد الإرجاع'),
          contentPadding: EdgeInsets.zero,
          controlAffinity: ListTileControlAffinity.leading,
        ),
        TextField(controller: _notes, decoration: const InputDecoration(labelText: 'ملاحظات')),
      ],
    );
  }
}
