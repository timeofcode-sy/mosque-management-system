import 'dart:async';

import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../di/app_scope.dart';
import '../../widgets/adaptive.dart';
import 'library_common.dart';

/// مكتبُ الإعارة — كما في اللوحة: الإعارةُ خطواتٌ ثلاث (القارئ ← الكتاب من شبكة أغلفة ← المدّة) يلخّصها
/// سطرٌ قبل التأكيد، والإعاراتُ الجارية بحسب الإلحاح، والإرجاعُ بلاطاتٌ ونقاطُه تُحسب أمام العين.
class LibraryDeskBody extends StatefulWidget {
  const LibraryDeskBody({super.key, this.initialSearch});

  /// بحثٌ يبدأ به الباب — من سطرٍ في «يُستحقّ قريباً».
  final String? initialSearch;

  @override
  State<LibraryDeskBody> createState() => _LibraryDeskBodyState();
}

class _LibraryDeskBodyState extends State<LibraryDeskBody> {
  late final _loanSearch = TextEditingController(text: widget.initialSearch ?? '');
  final _readerSearch = TextEditingController();
  final _bookSearch = TextEditingController();

  Timer? _debounce;
  bool _loaded = false;
  Object? _error;

  LibraryOverview _overview = const LibraryOverview();
  List<LibraryReaderRef> _recentReaders = const [];
  List<LibraryReaderRef> _matches = const [];
  List<LibraryBook> _books = const [];
  List<LibraryLoan> _loans = const [];

  LibraryReaderRef? _reader;
  ReaderProfile? _readerProfile;
  LibraryBook? _book;
  int _days = 14;
  bool _busy = false;
  String? _lendError;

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
    _loanSearch.dispose();
    _readerSearch.dispose();
    _bookSearch.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final library = _library;
      final (overview, hub, loans, books) = await (library.overview(), library.hub(), _allLoans(), _fetchBooks()).wait;

      if (!mounted) {
        return;
      }

      setState(() {
        _overview = overview;
        _recentReaders = hub.recentReaders;
        _loans = loans;
        _books = books;
        if (!_loaded) {
          _days = overview.defaultLoanDays;
        }
        _loaded = true;
        _error = null;
      });
    } on Object catch (error) {
      if (mounted) {
        setState(() => _error = error);
      }
    }
  }

  Future<List<LibraryLoan>> _allLoans() async {
    final loans = <LibraryLoan>[];
    var page = 1;

    while (true) {
      final result = await _library.loansPage(query: _loanSearch.text, page: page);
      loans.addAll(result.items);

      if (!result.hasMore) {
        return loans;
      }

      page++;
    }
  }

  /// أحدثُ ما يُعار ثمانيةً، وستّةَ عشرَ من نتائج البحث — كشبكة اللوحة.
  Future<List<LibraryBook>> _fetchBooks() async {
    final query = _bookSearch.text.trim();
    final result = await _library.booksPage(query: query, loanable: true, latest: true, perPage: 16);

    return result.items.take(query.isEmpty ? 8 : 16).toList();
  }

  void _debounced(Future<void> Function() action) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 300), action);
  }

  Future<void> _searchReaders() async {
    final query = _readerSearch.text.trim();
    final matches = query.length < 2 ? const <LibraryReaderRef>[] : await _library.searchReaders(query);

    if (mounted) {
      setState(() => _matches = matches);
    }
  }

  Future<void> _searchBooks() async {
    final books = await _fetchBooks();

    if (mounted) {
      setState(() => _books = books);
    }
  }

  Future<void> _searchLoans() async {
    final loans = await _allLoans();

    if (mounted) {
      setState(() => _loans = loans);
    }
  }

  Future<void> _chooseReader(LibraryReaderRef reader) async {
    setState(() {
      _reader = reader;
      _readerProfile = null;
      _readerSearch.clear();
      _matches = const [];
      _lendError = null;
    });

    final profile = await _library.reader(reader.uuid);

    if (mounted && _reader?.uuid == reader.uuid) {
      setState(() => _readerProfile = profile);
    }
  }

  Future<void> _lend() async {
    final book = _book;
    final reader = _reader;

    if (book == null || reader == null) {
      return;
    }

    setState(() {
      _busy = true;
      _lendError = null;
    });

    final messenger = ScaffoldMessenger.of(context);

    try {
      await _library.lend(bookUuid: book.uuid, studentUuid: reader.uuid, days: _days);
      messenger.showSnackBar(SnackBar(content: Text('أُعير «${book.title}» إلى ${reader.firstName ?? reader.name}.')));

      if (mounted) {
        setState(() {
          _book = null;
          _reader = null;
          _readerProfile = null;
          _busy = false;
        });
      }

      await _load();
    } on Object catch (error) {
      if (mounted) {
        setState(() {
          _busy = false;
          _lendError = messageFor(error);
        });
      }
    }
  }

  Future<void> _return(LibraryLoan loan) async {
    if (await showLibraryForm<bool>(context, (_) => _ReturnForm(loan: loan)) == true) {
      await _load();
      final reader = _reader;

      if (reader != null) {
        await _chooseReader(reader);
      }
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
          _lendFlow(context),
          const SizedBox(height: NzSpace.s5),
          Text('ما في أيدي القرّاء', style: NzType.title.copyWith(color: context.nz.ink)),
          Text('المتأخرُ أولاً — ومن كلّ بطاقةٍ يُسجَّل الإرجاع.', style: NzType.caption.copyWith(color: context.nz.inkMuted)),
          const SizedBox(height: NzSpace.s2),
          LibrarySearchField(
            controller: _loanSearch,
            hint: 'ابحث بالكتاب أو القارئ',
            onChanged: (_) => _debounced(_searchLoans),
          ),
          const SizedBox(height: NzSpace.s3),
          ..._board(context),
        ],
      ),
    );
  }

  Widget _lendFlow(BuildContext context) {
    final c = context.nz;
    final ready = _book != null && _reader != null;

    return Card(
      margin: EdgeInsets.zero,
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Container(
            color: NzBrand.night,
            padding: const EdgeInsets.all(NzSpace.s4),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: NzSpace.s2,
              children: [
                Text('إعارةٌ جديدة', style: NzType.display3.copyWith(color: NzBrand.mist)),
                Text('اختر القارئ، ثم الكتاب من رفّه، ثم المدّة.', style: NzType.caption.copyWith(color: NzBrand.mist.withValues(alpha: 0.7))),
                Wrap(
                  spacing: NzSpace.s2,
                  runSpacing: NzSpace.s1,
                  children: [
                    _StepChip(number: 1, label: 'القارئ', done: _reader != null),
                    _StepChip(number: 2, label: 'الكتاب', done: _book != null),
                    _StepChip(number: 3, label: 'المدّة', done: ready),
                  ],
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(NzSpace.s4),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: NzSpace.s3,
              children: [
                const _StepTitle(number: 1, label: 'القارئ'),
                if (_reader != null) _readerCard(context) else ..._readerPicker(context),
                const Divider(),
                const _StepTitle(number: 2, label: 'الكتاب'),
                LibrarySearchField(
                  controller: _bookSearch,
                  hint: 'عنوانه أو رمزه أو مؤلّفه',
                  onChanged: (_) => _debounced(_searchBooks),
                ),
                _bookGrid(context),
                const Divider(),
                const _StepTitle(number: 3, label: 'المدّة'),
                Wrap(
                  spacing: NzSpace.s2,
                  runSpacing: NzSpace.s1,
                  children: [
                    for (final days in const [7, 10, 14, 21, 30])
                      ChoiceChip(label: Text('$days يوماً'), selected: _days == days, onSelected: (_) => setState(() => _days = days)),
                  ],
                ),
                if (ready)
                  Text(
                    '«${_book!.title}» إلى ${_reader!.firstName ?? _reader!.name}، يُرجعه قبل '
                    '${formatLongDate(DateTime.now().add(Duration(days: _days)), withYear: false)}',
                    style: NzType.body.copyWith(color: c.ink),
                  ),
                if (_lendError != null) Text(_lendError!, style: NzType.label.copyWith(color: c.danger)),
                FilledButton.icon(
                  onPressed: ready && !_busy ? _lend : null,
                  icon: const NzIcon(NzIcons.review, size: 18),
                  label: const Text('تسجيل الإعارة'),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  List<Widget> _readerPicker(BuildContext context) {
    final c = context.nz;
    final query = _readerSearch.text.trim();

    return [
      LibrarySearchField(
        controller: _readerSearch,
        hint: 'اسمه أو رقمه',
        onChanged: (_) {
          setState(() {});
          _debounced(_searchReaders);
        },
      ),
      for (final match in _matches)
        ListTile(
          contentPadding: EdgeInsets.zero,
          leading: StudentAvatar(photoPath: match.photoPath, size: 36),
          title: Text(match.name),
          subtitle: match.registrationNo == null ? null : Text(match.registrationNo!),
          trailing: (match.openLoans ?? 0) > 0 ? NzTag('معه ${match.openLoans}') : null,
          onTap: () => _chooseReader(match),
        ),
      if (_matches.isEmpty && query.length < 2 && _recentReaders.isNotEmpty) ...[
        Text('قرّاءُ الأيام الأخيرة — أو ابحث باسمه أو رقمه:', style: NzType.caption.copyWith(color: c.inkMuted)),
        Wrap(
          spacing: NzSpace.s2,
          runSpacing: NzSpace.s1,
          children: [
            for (final recent in _recentReaders)
              ActionChip(
                avatar: StudentAvatar(photoPath: recent.photoPath, size: 24),
                label: Text(recent.name),
                onPressed: () => _chooseReader(recent),
              ),
          ],
        ),
      ] else if (_matches.isEmpty)
        Text(query.length < 2 ? 'اكتب حرفين من اسمه أو رقمه.' : 'لا قارئ بهذا الاسم.', style: NzType.caption.copyWith(color: c.inkMuted)),
    ];
  }

  Widget _readerCard(BuildContext context) {
    final c = context.nz;
    final reader = _reader!;
    final profile = _readerProfile;
    final limit = _overview.maxActiveLoans;
    final open = profile?.current ?? const <LibraryLoan>[];

    Widget stat(String value, String label, {Color? color}) => Expanded(
          child: Container(
            padding: const EdgeInsets.all(NzSpace.s2),
            decoration: BoxDecoration(color: c.surfaceRaised, borderRadius: BorderRadius.circular(NzRadius.sm)),
            child: Column(
              children: [
                Text(value, style: NzType.title.copyWith(color: color ?? c.ink)),
                Text(label, style: NzType.caption.copyWith(color: c.inkMuted)),
              ],
            ),
          ),
        );

    return Container(
      padding: const EdgeInsets.all(NzSpace.s3),
      decoration: BoxDecoration(color: c.surfaceSunken, borderRadius: BorderRadius.circular(NzRadius.md)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: NzSpace.s2,
        children: [
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(reader.name, style: NzType.title.copyWith(color: c.ink)),
                    if (reader.registrationNo != null) Text(reader.registrationNo!, style: NzType.caption.copyWith(color: c.inkMuted)),
                  ],
                ),
              ),
              IconButton(
                tooltip: 'تغيير القارئ',
                onPressed: () => setState(() {
                  _reader = null;
                  _readerProfile = null;
                }),
                icon: const NzIcon(NzIcons.close, size: 18),
              ),
            ],
          ),
          if (profile == null)
            const LinearProgressIndicator()
          else ...[
            Row(
              spacing: NzSpace.s2,
              children: [
                stat('${open.length}/$limit', 'معه الآن'),
                stat('${profile.booksRead}', 'قرأها'),
                stat(libraryNumber(profile.points), 'نقطة', color: c.bronzeInk),
              ],
            ),
            if (open.length >= limit)
              Container(
                padding: const EdgeInsets.all(NzSpace.s2),
                decoration: BoxDecoration(color: c.warningSoft, borderRadius: BorderRadius.circular(NzRadius.sm)),
                child: Row(
                  spacing: NzSpace.s2,
                  children: [
                    NzIcon(NzIcons.warning, size: 16, color: c.warning),
                    Expanded(child: Text('بلغ حدَّ الإعارات المفتوحة — يُرجع كتاباً أولاً.', style: NzType.caption.copyWith(color: c.warning))),
                  ],
                ),
              ),
            for (final loan in open)
              Row(
                spacing: NzSpace.s2,
                children: [
                  if (loan.book != null) BookCover(title: loan.book!.title, coverPath: loan.book!.coverPath, shelfColor: loan.book!.shelf?.color, width: 28),
                  Expanded(child: Text(loan.book?.title ?? '—', maxLines: 1, overflow: TextOverflow.ellipsis)),
                  DueCountdownChip(daysLeft: loan.daysLeft ?? 0, overdue: loan.overdue),
                ],
              ),
          ],
        ],
      ),
    );
  }

  Widget _bookGrid(BuildContext context) {
    final c = context.nz;

    if (_books.isEmpty) {
      return Text('لا كتابَ بهذا البحث.', style: NzType.caption.copyWith(color: c.inkMuted));
    }

    Widget tile(LibraryBook book) => _LendBookTile(
          book: book,
          selected: _book?.uuid == book.uuid,
          onTap: () => setState(() {
            _book = book;
            _lendError = null;
          }),
        );

    // صفٌّ يُمرَّر على الهاتف فلا تدفع الأغلفةُ المدّةَ وزرَّ التسجيل بعيداً، وشبكةٌ على الحاسوب.
    if (context.isCompact) {
      return SingleChildScrollView(
        scrollDirection: Axis.horizontal,
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: NzSpace.s2,
          children: [for (final book in _books) SizedBox(width: 104, child: tile(book))],
        ),
      );
    }

    return LayoutBuilder(
      builder: (context, constraints) {
        final columns = (constraints.maxWidth / 112).floor().clamp(2, 8);
        final width = (constraints.maxWidth - (columns - 1) * NzSpace.s2) / columns;

        return Wrap(
          spacing: NzSpace.s2,
          runSpacing: NzSpace.s2,
          children: [
            for (final book in _books)
              SizedBox(width: width, child: tile(book)),
          ],
        );
      },
    );
  }

  List<Widget> _board(BuildContext context) {
    final c = context.nz;
    final groups = [
      ('متأخرة', NzIcons.warning, c.danger, [for (final l in _loans) if (l.overdue) l]),
      ('تُستحقّ خلال ثلاثة أيام', NzIcons.clock, c.warning, [for (final l in _loans) if (!l.overdue && (l.daysLeft ?? 99) <= 3) l]),
      ('جارية', NzIcons.book, c.success, [for (final l in _loans) if (!l.overdue && (l.daysLeft ?? 99) > 3) l]),
    ];

    return [
      for (final (title, icon, color, items) in groups) ...[
        LibrarySectionTitle(title: title, icon: icon, color: color, count: items.length),
        const SizedBox(height: NzSpace.s2),
        if (items.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: NzSpace.s3),
            child: Text('لا شيء هنا.', textAlign: TextAlign.center, style: NzType.caption.copyWith(color: c.inkMuted)),
          ),
        for (final loan in items) LoanCard(loan: loan, onReturn: () => _return(loan)),
        const SizedBox(height: NzSpace.s3),
      ],
    ];
  }
}

class _StepChip extends StatelessWidget {
  const _StepChip({required this.number, required this.label, required this.done});

  final int number;
  final String label;
  final bool done;

  @override
  Widget build(BuildContext context) {
    final ink = done ? NzBrand.night : NzBrand.mist.withValues(alpha: 0.7);

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: NzSpace.s2, vertical: 4),
      decoration: BoxDecoration(
        color: done ? NzBrand.bronze : NzBrand.mist.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(NzRadius.sm),
      ),
      child: Text('$number  $label', style: NzType.caption.copyWith(color: ink, fontWeight: FontWeight.w600)),
    );
  }
}

class _StepTitle extends StatelessWidget {
  const _StepTitle({required this.number, required this.label});

  final int number;
  final String label;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Row(
      spacing: NzSpace.s2,
      children: [
        Container(
          width: 24,
          height: 24,
          alignment: Alignment.center,
          decoration: BoxDecoration(color: c.surfaceSunken, borderRadius: BorderRadius.circular(NzRadius.sm)),
          child: Text('$number', style: NzType.caption.copyWith(color: c.inkMuted, fontWeight: FontWeight.w700)),
        ),
        Text(label, style: NzType.label.copyWith(color: c.inkMuted, fontWeight: FontWeight.w600)),
      ],
    );
  }
}

/// كتابٌ في شبكة الإعارة: غلافُه وعنوانُه وما بقي منه، ومن أُعير كلُّه لا يُختار.
class _LendBookTile extends StatelessWidget {
  const _LendBookTile({required this.book, required this.selected, required this.onTap});

  final LibraryBook book;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final available = book.available ?? book.copies;

    return Opacity(
      opacity: available == 0 ? 0.4 : 1,
      child: Material(
        color: selected ? c.bronzeSoft : Colors.transparent,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(NzRadius.md),
          side: selected ? BorderSide(color: NzBrand.bronze, width: 2) : BorderSide.none,
        ),
        child: InkWell(
          onTap: available == 0 ? null : onTap,
          borderRadius: BorderRadius.circular(NzRadius.md),
          child: Padding(
            padding: const EdgeInsets.all(NzSpace.s1),
            child: Column(
              spacing: 4,
              children: [
                BookCover(title: book.title, author: book.author, coverPath: book.coverPath, shelfColor: book.shelf?.color, width: 80),
                Text(book.title, maxLines: 2, textAlign: TextAlign.center, overflow: TextOverflow.ellipsis, style: NzType.caption.copyWith(color: c.ink, fontWeight: FontWeight.w600)),
                FittedBox(fit: BoxFit.scaleDown, child: NzTag(available > 0 ? '$available متاح' : 'كلُّه مُعار')),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// إعارةٌ جارية: حافّةٌ بلون إلحاحها، والغلافُ، والقارئ، وعدّادُ الموعد، وزرُّ الإرجاع.
class LoanCard extends StatelessWidget {
  const LoanCard({super.key, required this.loan, required this.onReturn});

  final LibraryLoan loan;
  final VoidCallback onReturn;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final edge = loan.overdue ? c.danger : ((loan.daysLeft ?? 99) <= 3 ? c.warning : c.success);

    return Card(
      margin: const EdgeInsets.only(bottom: NzSpace.s2),
      clipBehavior: Clip.antiAlias,
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Container(width: 4, color: edge),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.all(NzSpace.s3),
                child: Row(
                  spacing: NzSpace.s3,
                  children: [
                    if (loan.book != null) BookCover(title: loan.book!.title, coverPath: loan.book!.coverPath, shelfColor: loan.book!.shelf?.color, width: 40),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        spacing: 4,
                        children: [
                          Text(loan.book?.title ?? '—', style: NzType.label.copyWith(color: c.ink, fontWeight: FontWeight.w600)),
                          Text(loan.student ?? '—', style: NzType.caption.copyWith(color: c.inkMuted)),
                          Wrap(
                            alignment: WrapAlignment.spaceBetween,
                            crossAxisAlignment: WrapCrossAlignment.center,
                            spacing: NzSpace.s2,
                            runSpacing: 4,
                            children: [
                              DueCountdownChip(daysLeft: loan.daysLeft ?? 0, overdue: loan.overdue),
                              FilledButton.tonal(onPressed: onReturn, child: const Text('إرجاع')),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// الإرجاعُ: بلاطاتُ المستوى ونقاطٌ تُحسب أمام العين.
class _ReturnForm extends StatefulWidget {
  const _ReturnForm({required this.loan});

  final LibraryLoan loan;

  @override
  State<_ReturnForm> createState() => _ReturnFormState();
}

class _ReturnFormState extends State<_ReturnForm> {
  final _notes = TextEditingController();
  late bool _onTime = !widget.loan.overdue;
  String _level = 'read';
  ReturnPreview? _preview;
  bool _asked = false;
  bool _busy = false;
  String? _error;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_asked) {
      return;
    }
    _asked = true;
    AppScope.of(context).library.loanPreview(widget.loan.uuid).then((value) {
      if (mounted) {
        setState(() => _preview = value);
      }
    }, onError: (_) {});
  }

  @override
  void dispose() {
    _notes.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() => _busy = true);
    final messenger = ScaffoldMessenger.of(context);

    try {
      final returned = await AppScope.of(context).library.returnLoan(widget.loan.uuid, level: _level, onTime: _onTime, notes: _notes.text);

      messenger.showSnackBar(SnackBar(content: Text('أُرجع الكتاب ونال ${returned.student ?? 'الطالب'} ${libraryNumber(returned.points)} نقطة.')));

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

  String _multiplier(String level) {
    for (final option in _preview?.levels ?? const <ReturnLevelPreview>[]) {
      if (option.value == level) {
        return '×${libraryNumber(option.multiplier)}';
      }
    }

    return '';
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final loan = widget.loan;
    final points = _preview?.pointsOf(_level, onTime: _onTime);

    return LibraryFormScaffold(
      title: 'إرجاعُ كتابٍ وتقييمُ الإنجاز',
      error: _error,
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('إلغاء')),
        FilledButton(onPressed: _busy ? null : _submit, child: const Text('تأكيد الإرجاع')),
      ],
      children: [
        Row(
          spacing: NzSpace.s3,
          children: [
            if (loan.book != null) BookCover(title: loan.book!.title, coverPath: loan.book!.coverPath, shelfColor: loan.book!.shelf?.color, width: 56),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 4,
                children: [
                  Text(loan.book?.title ?? '', style: NzType.title.copyWith(color: c.ink)),
                  Text(
                    [loan.student, loan.book?.shelf?.name].whereType<String>().join(' · '),
                    style: NzType.caption.copyWith(color: c.inkMuted),
                  ),
                  DueCountdownChip(daysLeft: loan.daysLeft ?? 0, overdue: loan.overdue),
                ],
              ),
            ),
          ],
        ),
        LayoutBuilder(
          builder: (context, constraints) {
            final columns = constraints.maxWidth > 480 ? 4 : 2;
            final width = (constraints.maxWidth - NzSpace.s2 * (columns - 1)) / columns;

            return Wrap(
              spacing: NzSpace.s2,
              runSpacing: NzSpace.s2,
              children: [
                for (final MapEntry(key: value, value: label) in readingLevels.entries)
                  SizedBox(
                    width: width,
                    child: LevelTile(
                      icon: readingLevelIcons[value] ?? NzIcons.book,
                      label: label,
                      multiplier: _multiplier(value),
                      hint: readingLevelHints[value] ?? '',
                      selected: _level == value,
                      onTap: () => setState(() => _level = value),
                    ),
                  ),
              ],
            );
          },
        ),
        SwitchListTile(
          value: _onTime,
          onChanged: (value) => setState(() => _onTime = value),
          title: const Text('التزم بموعد الإرجاع'),
          contentPadding: EdgeInsets.zero,
          dense: true,
        ),
        TextField(
          controller: _notes,
          minLines: 2,
          maxLines: 3,
          decoration: const InputDecoration(labelText: 'ملاحظات (اختيارية)', hintText: 'مثال: أبدى فهماً جيداً لمحتوى الكتاب'),
        ),
        if (points != null) _PreviewPanel(points: points),
      ],
    );
  }
}

class _PreviewPanel extends StatelessWidget {
  const _PreviewPanel({required this.points});

  final ReturnPoints points;

  @override
  Widget build(BuildContext context) {
    final soft = NzBrand.mist.withValues(alpha: 0.7);

    Widget line(String label, String value) => Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(label, style: NzType.caption.copyWith(color: soft)),
            Text(value, textDirection: TextDirection.ltr, style: NzType.caption.copyWith(color: NzBrand.mist)),
          ],
        );

    return Container(
      padding: const EdgeInsets.all(NzSpace.s3),
      decoration: BoxDecoration(color: NzBrand.night, borderRadius: BorderRadius.circular(NzRadius.md)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          line('الرف × المستوى', '${libraryNumber(points.base)} × ${libraryNumber(points.multiplier)}'),
          line('الصفحات', '+${libraryNumber(points.pages)}'),
          line('الموعد', '+${libraryNumber(points.onTime)}'),
          const Divider(),
          Text(libraryNumber(points.total), key: const ValueKey('return-total'), textAlign: TextAlign.center, style: NzType.display2.copyWith(color: NzBrand.bronze)),
          Text('نقطةً للقارئ', textAlign: TextAlign.center, style: NzType.caption.copyWith(color: soft)),
        ],
      ),
    );
  }
}
