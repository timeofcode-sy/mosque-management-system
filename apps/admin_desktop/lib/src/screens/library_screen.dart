import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../media/image_picking.dart';
import '../widgets/adaptive.dart';
import '../widgets/sync_bar.dart';

/// بابُ المكتبة — م.10.5، و🔄 1.2.1 بوّابةٌ لا ألسنة: لوحةٌ ليلية بأرقام المكتبة وزرِّ الإعارة، ثم
/// أبوابُها بطاقاتٍ يحمل كلٌّ منها خبرَه (كم في الأيدي وكم تأخّر، وكم عنواناً، ومن الأول هذا الشهر)،
/// ثم ما يُستحقّ في الأيام الثلاثة القادمة يُرجَع من مكانه.
///
/// متّصلٌ كالإعلانات ([LibraryRepository]): إعارةُ كتابٍ من مخزنٍ قديم قد تُعير ما أُعير من جهازٍ
/// آخر، فبلا شبكةٍ يقول الباب «يحتاج اتصالاً». والإعداداتُ والتحدّياتُ والاستيرادُ في اللوحة.
class LibraryScreen extends StatelessWidget {
  const LibraryScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final library = AppScope.of(context).library;

    return Scaffold(
      appBar: AppBar(title: const Text('المكتبة'), actions: const [PhoneSyncAction()]),
      body: _Online<(LibraryOverview, List<LibraryLoan>, Leaderboard)>(
        load: () async => (await library.overview(), await library.loans(), await library.leaderboard()),
        builder: (context, data, reload) {
          final (overview, loans, board) = data;

          if (!overview.enabled) {
            return ListView(children: const [
              SizedBox(height: 80),
              EmptyState(message: 'المكتبةُ غير مفعّلة في هذا المعهد.\nيفعّلها مديرُ المعهد من إعداداتها في اللوحة.', icon: NzIcons.bookshelf),
            ]);
          }

          final counts = overview.counts ?? const LibraryCounts();
          final titles = overview.shelves.fold<int>(0, (sum, shelf) => sum + (shelf.booksCount ?? 0));
          LeaderboardEntry? leader;
          for (final level in board.levels) {
            final first = level.entries.firstOrNull;
            if (first != null && (leader == null || first.points > leader.points)) {
              leader = first;
            }
          }
          final dueSoon = [for (final loan in loans) if (loan.overdue || (loan.daysLeft ?? 99) <= 3) loan];

          Future<void> open(String title, Widget body) async {
            await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => _DoorPage(title: title, child: body)));
            reload();
          }

          return ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: EdgeInsets.fromLTRB(context.gutter(), 16, context.gutter(), 96),
            children: [
              LibraryHero(
                overline: AppScope.of(context).session.snapshot?.institute.name,
                title: 'مكتبة الشباب واليافعين',
                line: dueSoon.isEmpty ? 'لا شيءَ يُستحقّ في الأيام الثلاثة القادمة.' : '${dueSoon.length} إعاراتٍ تُستحقّ قريباً أو تأخّرت.',
                actions: [
                  HeroAction(
                    label: 'إعارةٌ جديدة',
                    icon: NzIcons.plus,
                    onPressed: () async {
                      if (await showDialog<bool>(context: context, builder: (_) => const _LendDialog()) == true) {
                        reload();
                      }
                    },
                  ),
                ],
                stats: [
                  HexStat(value: '${counts.loanable}', label: 'نسخةً تُعار', icon: NzIcons.bookshelf),
                  HexStat(value: '${counts.active}', label: 'في الأيدي', icon: NzIcons.book),
                  HexStat(value: '${counts.overdue}', label: 'متأخرة', icon: NzIcons.warning, alert: counts.overdue > 0),
                  HexStat(value: '${counts.readers}', label: 'قارئاً أنجز', icon: NzIcons.trophy),
                ],
              ),
              const SizedBox(height: NzSpace.s4),
              DoorGrid(
                children: [
                  DoorCard(
                    icon: NzIcons.review,
                    title: 'مكتب الإعارة',
                    about: 'ما في أيدي القرّاء بحسب الإلحاح، والإعارةُ والإرجاع.',
                    news: '${counts.active} في الأيدي${counts.overdue > 0 ? ' · ${counts.overdue} متأخرة' : ''}',
                    tone: counts.overdue > 0 ? DoorTone.danger : DoorTone.neutral,
                    onTap: () => open('مكتب الإعارة', const _LoansTab()),
                  ),
                  DoorCard(
                    icon: NzIcons.bookshelf,
                    title: 'الفهرس',
                    about: 'الكتبُ بأغلفتها على رفوفها، والإضافةُ والتحرير.',
                    news: '$titles عنواناً على ${overview.shelves.length} رفوف',
                    onTap: () => open('الفهرس', const _BooksTab()),
                  ),
                  DoorCard(
                    icon: NzIcons.trophy,
                    title: 'القرّاء ولوحة التميّز',
                    about: 'أوائلُ كلّ مستوى هذا الشهر.',
                    news: leader == null ? 'لا قراءةَ هذا الشهر بعد' : 'الأول هذا الشهر: ${leader.name ?? '—'}',
                    tone: leader == null ? DoorTone.neutral : DoorTone.bronze,
                    onTap: () => open('القرّاء ولوحة التميّز', const _ReadersTab()),
                  ),
                ],
              ),
              if (dueSoon.isNotEmpty) ...[
                const SizedBox(height: NzSpace.s5),
                Text('يُستحقّ قريباً', style: NzType.title.copyWith(color: context.nz.ink)),
                const SizedBox(height: NzSpace.s2),
                for (final loan in dueSoon.take(5)) _LoanCard(loan: loan, onReturned: reload),
              ],
            ],
          );
        },
      ),
    );
  }
}

/// بابٌ مفتوحٌ من البوّابة: شاشةٌ بعنوانه فوق جسمه.
class _DoorPage extends StatelessWidget {
  const _DoorPage({required this.title, required this.child});

  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) => Scaffold(appBar: AppBar(title: Text(title)), body: child);
}

/// جسمٌ يُحمَّل من الشبكة بسحبٍ للتحديث، وخطأٌ يقول «يحتاج اتصالاً» إن انقطعت.
class _Online<T> extends StatefulWidget {
  const _Online({super.key, required this.load, required this.builder});

  final Future<T> Function() load;
  final Widget Function(BuildContext context, T value, VoidCallback reload) builder;

  @override
  State<_Online<T>> createState() => _OnlineState<T>();
}

class _OnlineState<T> extends State<_Online<T>> {
  late Future<T> _future = widget.load();

  void _reload() => setState(() => _future = widget.load());

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: () async {
        _reload();
        await _future.then((_) {}, onError: (_) {});
      },
      child: FutureBuilder<T>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            return ListView(
              children: [
                const SizedBox(height: 80),
                EmptyState(
                  message: isOffline(snapshot.error!) ? 'المكتبةُ تحتاج اتصالاً.' : messageFor(snapshot.error!),
                  icon: NzIcons.offline,
                  onRetry: _reload,
                ),
              ],
            );
          }

          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }

          return widget.builder(context, snapshot.data as T, _reload);
        },
      ),
    );
  }
}

class _LoansTab extends StatelessWidget {
  const _LoansTab();

  @override
  Widget build(BuildContext context) {
    final library = AppScope.of(context).library;

    return _Online<List<LibraryLoan>>(
      load: library.loans,
      builder: (context, loans, reload) {
        final groups = [
          ('متأخرة', NzIcons.warning, [for (final l in loans) if (l.overdue) l]),
          ('تُستحقّ خلال ثلاثة أيام', NzIcons.clock, [for (final l in loans) if (!l.overdue && (l.daysLeft ?? 99) <= 3) l]),
          ('جارية', NzIcons.book, [for (final l in loans) if (!l.overdue && (l.daysLeft ?? 99) > 3) l]),
        ];

        return ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.fromLTRB(context.gutter(), 16, context.gutter(), 96),
          children: [
            FilledButton.icon(
              onPressed: () async {
                if (await showDialog<bool>(context: context, builder: (_) => const _LendDialog()) == true) {
                  reload();
                }
              },
              icon: const NzIcon(NzIcons.plus, size: 18),
              label: const Text('إعارةٌ جديدة'),
            ),
            if (loans.isEmpty) const Padding(padding: EdgeInsets.only(top: 48), child: EmptyState(message: 'لا إعاراتٍ جارية.', icon: NzIcons.book)),
            for (final (title, icon, items) in groups)
              if (items.isNotEmpty) ...[
                const SizedBox(height: NzSpace.s4),
                Row(
                  spacing: NzSpace.s2,
                  children: [
                    NzIcon(icon, size: 18, color: context.nz.inkMuted),
                    Text(title, style: NzType.title.copyWith(color: context.nz.ink)),
                    Text('${items.length}', style: NzType.label.copyWith(color: context.nz.inkMuted)),
                  ],
                ),
                const SizedBox(height: NzSpace.s2),
                for (final loan in items) _LoanCard(loan: loan, onReturned: reload),
              ],
          ],
        );
      },
    );
  }
}

/// إعارةٌ جارية: حافّةٌ بلون إلحاحها، والغلافُ، والقارئ، وعدّادُ الموعد، وزرُّ الإرجاع.
class _LoanCard extends StatelessWidget {
  const _LoanCard({required this.loan, required this.onReturned});

  final LibraryLoan loan;
  final VoidCallback onReturned;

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
                          DueCountdownChip(daysLeft: loan.daysLeft ?? 0, overdue: loan.overdue),
                        ],
                      ),
                    ),
                    FilledButton.tonal(
                      onPressed: () async {
                        if (await showDialog<bool>(context: context, builder: (_) => _ReturnDialog(loan: loan)) == true) {
                          onReturned();
                        }
                      },
                      child: const Text('إرجاع'),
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

class _LendDialog extends StatefulWidget {
  const _LendDialog();

  @override
  State<_LendDialog> createState() => _LendDialogState();
}

class _LendDialogState extends State<_LendDialog> {
  final _bookQuery = TextEditingController();
  final _studentQuery = TextEditingController();
  List<LibraryBook> _books = const [];
  List<StudentListEntry> _students = const [];
  List<StudentListEntry> _allStudents = const [];
  LibraryBook? _book;
  StudentListEntry? _student;
  int _days = 14;
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      _allStudents = await AppScope.of(context).students.loadStudents();
    });
  }

  @override
  void dispose() {
    _bookQuery.dispose();
    _studentQuery.dispose();
    super.dispose();
  }

  Future<void> _searchBooks(String query) async {
    if (query.trim().isEmpty) {
      setState(() => _books = const []);

      return;
    }

    final books = await AppScope.of(context).library.books(query: query, status: 'available');

    if (mounted) {
      setState(() => _books = books.take(6).toList());
    }
  }

  void _searchStudents(String query) {
    final needle = query.trim();

    setState(() {
      _students = needle.length < 2
          ? const []
          : _allStudents
              .where((student) => student.fullName.contains(needle) || (student.registrationNo ?? '').contains(needle))
              .take(6)
              .toList();
    });
  }

  Future<void> _submit() async {
    if (_book == null || _student == null) {
      setState(() => _error = 'اختر الكتاب والطالب.');

      return;
    }

    setState(() => _busy = true);

    try {
      await AppScope.of(context).library.lend(bookUuid: _book!.uuid, studentUuid: _student!.uuid, days: _days);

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

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('إعارة جديدة'),
      content: SizedBox(
        width: 420,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 8,
            children: [
              if (_book == null) ...[
                TextField(
                  controller: _bookQuery,
                  decoration: const InputDecoration(labelText: 'الكتاب', hintText: 'رمزه أو عنوانه'),
                  onChanged: _searchBooks,
                ),
                for (final book in _books)
                  ListTile(dense: true, title: Text('[${book.code}] ${book.title}'), onTap: () => setState(() => _book = book)),
              ] else
                ListTile(
                  leading: BookCover(title: _book!.title, coverPath: _book!.coverPath, shelfColor: _book!.shelf?.color, width: 32),
                  title: Text(_book!.title),
                  trailing: TextButton(onPressed: () => setState(() => _book = null), child: const Text('تغيير')),
                ),
              if (_student == null) ...[
                TextField(
                  controller: _studentQuery,
                  decoration: const InputDecoration(labelText: 'الطالب', hintText: 'اسمه أو رقمه'),
                  onChanged: _searchStudents,
                ),
                for (final student in _students)
                  ListTile(dense: true, title: Text(student.fullName), subtitle: Text(student.circleName ?? ''), onTap: () => setState(() => _student = student)),
              ] else
                ListTile(
                  leading: StudentAvatar(photoPath: _student!.photoPath, size: 32),
                  title: Text(_student!.fullName),
                  trailing: TextButton(onPressed: () => setState(() => _student = null), child: const Text('تغيير')),
                ),
              DropdownButtonFormField<int>(
                initialValue: _days,
                decoration: const InputDecoration(labelText: 'المدة'),
                items: [for (final days in [7, 10, 14, 21, 30]) DropdownMenuItem(value: days, child: Text('$days يوماً'))],
                onChanged: (value) => setState(() => _days = value ?? _days),
              ),
              if (_error != null) Text(_error!, style: TextStyle(color: context.nz.danger)),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('إلغاء')),
        FilledButton(onPressed: _busy ? null : _submit, child: const Text('تسجيل الإعارة')),
      ],
    );
  }
}

class _ReturnDialog extends StatefulWidget {
  const _ReturnDialog({required this.loan});

  final LibraryLoan loan;

  @override
  State<_ReturnDialog> createState() => _ReturnDialogState();
}

class _ReturnDialogState extends State<_ReturnDialog> {
  String _level = 'read';
  LibraryOverview? _overview;
  bool _asked = false;

  static const _icons = {'returned': NzIcons.undo, 'read': NzIcons.book, 'summary': NzIcons.edit, 'activity': NzIcons.voice};
  static const _hints = {
    'returned': 'رجع ولم يُسأل عنه',
    'read': 'سُئل عنه فأجاب',
    'summary': 'كتب ملخّصاً',
    'activity': 'مسرحيةٌ أو نشاط',
  };

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_asked) {
      return;
    }
    _asked = true;
    // المعاملاتُ من إعدادات المعهد، ولا تؤخّر الحوار: تظهر على البلاطات حين تصل.
    AppScope.of(context).library.overview().then((value) {
      if (mounted) {
        setState(() => _overview = value);
      }
    }, onError: (_) {});
  }

  String _multiplier(String level) {
    final value = _overview?.multiplierOf(level);
    if (value == null) {
      return '';
    }

    return '×${value == value.roundToDouble() ? value.round() : value}';
  }
  late bool _onTime = !widget.loan.overdue;
  final _notes = TextEditingController();
  bool _busy = false;
  String? _error;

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
      final points = returned.points == returned.points.roundToDouble() ? '${returned.points.round()}' : '${returned.points}';

      messenger.showSnackBar(SnackBar(content: Text('أُرجع الكتاب ونال ${returned.student ?? 'الطالب'} $points نقطة.')));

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

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('إرجاعُ كتابٍ وتقييمُ الإنجاز'),
      content: SizedBox(
        width: 560,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              spacing: NzSpace.s3,
              children: [
                if (widget.loan.book != null)
                  BookCover(title: widget.loan.book!.title, coverPath: widget.loan.book!.coverPath, shelfColor: widget.loan.book!.shelf?.color, width: 48),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: 4,
                    children: [
                      Text(widget.loan.book?.title ?? '', style: NzType.title),
                      Text(widget.loan.student ?? '', style: NzType.caption.copyWith(color: context.nz.inkMuted)),
                      DueCountdownChip(daysLeft: widget.loan.daysLeft ?? 0, overdue: widget.loan.overdue),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: NzSpace.s3),
            const SizedBox(height: 8),
            LayoutBuilder(
              builder: (context, constraints) {
                final columns = constraints.maxWidth > 420 ? 4 : 2;
                final width = (constraints.maxWidth - NzSpace.s2 * (columns - 1)) / columns;

                return Wrap(
                  spacing: NzSpace.s2,
                  runSpacing: NzSpace.s2,
                  children: [
                    for (final MapEntry(key: value, value: label) in readingLevels.entries)
                      SizedBox(
                        width: width,
                        child: LevelTile(
                          icon: _icons[value] ?? NzIcons.book,
                          label: label,
                          multiplier: _multiplier(value),
                          hint: _hints[value] ?? '',
                          selected: _level == value,
                          onTap: () => setState(() => _level = value),
                        ),
                      ),
                  ],
                );
              },
            ),
            const SizedBox(height: NzSpace.s2),
            SwitchListTile(
              value: _onTime,
              onChanged: (value) => setState(() => _onTime = value),
              title: const Text('التزم بموعد الإرجاع'),
              contentPadding: EdgeInsets.zero,
              dense: true,
            ),
            TextField(controller: _notes, decoration: const InputDecoration(labelText: 'ملاحظات (اختياري)')),
            if (_error != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text(_error!, style: TextStyle(color: context.nz.danger))),
          ],
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('إلغاء')),
        FilledButton(onPressed: _busy ? null : _submit, child: const Text('تأكيد الإرجاع')),
      ],
    );
  }
}

class _BooksTab extends StatelessWidget {
  const _BooksTab();

  @override
  Widget build(BuildContext context) {
    final library = AppScope.of(context).library;

    return _Online<(LibraryOverview, List<LibraryBook>)>(
      load: () async => (await library.overview(), await library.books()),
      builder: (context, data, reload) {
        final (overview, books) = data;

        return Scaffold(
          floatingActionButton: overview.enabled
              ? FloatingActionButton.extended(
                  onPressed: () async {
                    if (await _edit(context, overview.shelves, null) == true) {
                      reload();
                    }
                  },
                  icon: const NzIcon(NzIcons.plus),
                  label: const Text('إضافة كتاب'),
                )
              : null,
          body: LayoutBuilder(
            builder: (context, constraints) {
              final columns = (constraints.maxWidth / 140).floor().clamp(2, 8);
              final width = (constraints.maxWidth - 2 * context.gutter() - (columns - 1) * 12) / columns;

              return ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: EdgeInsets.fromLTRB(context.gutter(), 16, context.gutter(), 96),
                children: [
                  if (books.isEmpty) const EmptyState(message: 'لا كتبَ في الفهرس بعد.', icon: NzIcons.bookshelf),
                  Wrap(
                    spacing: 12,
                    runSpacing: 16,
                    children: [
                      for (final book in books)
                        InkWell(
                          onTap: () async {
                            if (await _edit(context, overview.shelves, book) == true) {
                              reload();
                            }
                          },
                          child: SizedBox(
                            width: width,
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              spacing: 4,
                              children: [
                                BookCover(title: book.title, author: book.author, coverPath: book.coverPath, shelfColor: book.shelf?.color, width: width),
                                Text(book.title, maxLines: 2, overflow: TextOverflow.ellipsis, style: NzType.label.copyWith(fontWeight: FontWeight.w600)),
                                Text('${book.code} · ${book.available ?? book.copies}/${book.copies} متاح', style: NzType.caption.copyWith(color: context.nz.inkMuted)),
                              ],
                            ),
                          ),
                        ),
                    ],
                  ),
                ],
              );
            },
          ),
        );
      },
    );
  }

  Future<bool?> _edit(BuildContext context, List<LibraryShelfRef> shelves, LibraryBook? book) =>
      showDialog<bool>(context: context, builder: (_) => _BookDialog(shelves: shelves, book: book));
}

class _BookDialog extends StatefulWidget {
  const _BookDialog({required this.shelves, this.book});

  final List<LibraryShelfRef> shelves;
  final LibraryBook? book;

  @override
  State<_BookDialog> createState() => _BookDialogState();
}

class _BookDialogState extends State<_BookDialog> {
  late final _code = TextEditingController(text: widget.book?.code ?? '');
  late final _title = TextEditingController(text: widget.book?.title ?? '');
  late final _author = TextEditingController(text: widget.book?.author ?? '');
  late final _pages = TextEditingController(text: widget.book == null ? '' : '${widget.book!.pages}');
  late final _copies = TextEditingController(text: '${widget.book?.copies ?? 1}');
  late String? _shelf = widget.book?.shelf?.uuid ?? widget.shelves.firstOrNull?.uuid;
  late bool _loanable = widget.book?.loanable ?? true;
  PreparedImage? _cover;
  bool _removeCover = false;
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    for (final controller in [_code, _title, _author, _pages, _copies]) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _pick() async {
    final image = await pickImage(context, MediaTarget.institute, dialogTitle: 'اختر صورة الغلاف');

    if (image != null && mounted) {
      setState(() {
        _cover = image;
        _removeCover = false;
      });
    }
  }

  Future<void> _save() async {
    if (_code.text.trim().isEmpty || _title.text.trim().isEmpty || _shelf == null) {
      setState(() => _error = 'الرمزُ والعنوانُ والتصنيفُ مطلوبة.');

      return;
    }

    setState(() => _busy = true);

    try {
      await AppScope.of(context).library.saveBook(
            uuid: widget.book?.uuid,
            code: _code.text,
            title: _title.text,
            author: _author.text,
            shelfUuid: _shelf!,
            pages: int.tryParse(_pages.text.trim()),
            copies: int.tryParse(_copies.text.trim()) ?? 1,
            loanable: _loanable,
            cover: _cover,
            removeCover: _removeCover,
          );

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

  @override
  Widget build(BuildContext context) {
    final existing = widget.book?.coverPath;
    final preview = _cover != null
        ? MemoryImage(_cover!.bytes) as ImageProvider
        : (_removeCover ? null : MediaScope.imageOf(context, existing));

    return AlertDialog(
      title: Text(widget.book == null ? 'إضافة كتاب' : 'تعديل الكتاب'),
      content: SizedBox(
        width: 460,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 8,
            children: [
              Row(
                spacing: 12,
                children: [
                  SizedBox(width: 100, child: TextField(controller: _code, decoration: const InputDecoration(labelText: 'الرمز'))),
                  Expanded(child: TextField(controller: _title, decoration: const InputDecoration(labelText: 'العنوان'))),
                ],
              ),
              TextField(controller: _author, decoration: const InputDecoration(labelText: 'المؤلف')),
              DropdownButtonFormField<String>(
                initialValue: _shelf,
                decoration: const InputDecoration(labelText: 'التصنيف'),
                items: [for (final shelf in widget.shelves) DropdownMenuItem(value: shelf.uuid, child: Text(shelf.name))],
                onChanged: (value) => setState(() => _shelf = value),
              ),
              Row(
                spacing: 12,
                children: [
                  Expanded(child: TextField(controller: _pages, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'الصفحات'))),
                  Expanded(child: TextField(controller: _copies, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'النسخ'))),
                ],
              ),
              SwitchListTile(value: _loanable, onChanged: (value) => setState(() => _loanable = value), title: const Text('متاحٌ للإعارة')),
              Row(
                spacing: 12,
                children: [
                  ClipRRect(
                    borderRadius: BorderRadius.circular(NzRadius.sm),
                    child: preview == null
                        ? BookCover(title: _title.text.isEmpty ? 'كتاب' : _title.text, width: 64)
                        : Image(image: preview, width: 64, height: 96, fit: BoxFit.cover),
                  ),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        OutlinedButton.icon(onPressed: _pick, icon: const NzIcon(NzIcons.image, size: 18), label: const Text('صورة الغلاف')),
                        if (preview != null)
                          TextButton(onPressed: () => setState(() {
                                _cover = null;
                                _removeCover = true;
                              }), child: const Text('حذف الغلاف')),
                      ],
                    ),
                  ),
                ],
              ),
              if (_error != null) Text(_error!, style: TextStyle(color: context.nz.danger)),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('إلغاء')),
        FilledButton(onPressed: _busy ? null : _save, child: const Text('حفظ')),
      ],
    );
  }
}

class _ReadersTab extends StatelessWidget {
  const _ReadersTab();

  @override
  Widget build(BuildContext context) {
    final library = AppScope.of(context).library;

    return _Online<Leaderboard>(
      load: () => library.leaderboard(),
      builder: (context, board, reload) {
        if (board.levels.isEmpty) {
          return ListView(children: const [
            SizedBox(height: 80),
            EmptyState(message: 'لم يُنجز أحدٌ كتاباً هذا الشهر بعد.', icon: NzIcons.trophy),
          ]);
        }

        String number(num value) => value == value.roundToDouble() ? '${value.round()}' : '$value';

        return ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.fromLTRB(context.gutter(), 16, context.gutter(), 32),
          children: [
            for (final level in board.levels)
              Card(
                margin: const EdgeInsets.only(bottom: 16),
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 12,
                    children: [
                      Text('المستوى ${level.level} · ${level.readers} قارئاً', style: Theme.of(context).textTheme.titleMedium),
                      LeaderboardPodium(
                        entries: [
                          for (final entry in level.entries.take(3))
                            (rank: entry.rank, name: entry.name ?? '—', detail: '${number(entry.points)} نقطة', photoPath: entry.photoPath, isMe: false),
                        ],
                      ),
                      for (final entry in level.entries.skip(3))
                        ListTile(
                          dense: true,
                          leading: Text('${entry.rank}', style: NzType.label),
                          title: Text(entry.name ?? '—'),
                          trailing: NzTag('${number(entry.points)} نقطة', bronze: true),
                        ),
                    ],
                  ),
                ),
              ),
          ],
        );
      },
    );
  }
}
