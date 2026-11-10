import 'dart:async';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../di/app_scope.dart';
import '../../media/image_picking.dart';
import '../../widgets/adaptive.dart';
import 'library_common.dart';

/// فهرسُ المكتبة — كما في اللوحة: الكتبُ بأغلفتها، والتصنيفاتُ بنقاط أساسها، والبحثُ والحالة،
/// والاستيرادُ والتصدير.
class LibraryCatalogBody extends StatefulWidget {
  const LibraryCatalogBody({super.key, this.shelf, this.startNew = false});

  /// تصنيفٌ يبدأ به الباب — من طيف الرفوف في البوّابة.
  final String? shelf;

  /// تُفتح استمارةُ كتابٍ جديد فور فتح الباب — من زرّ «كتابٌ جديد» في البوّابة.
  final bool startNew;

  @override
  State<LibraryCatalogBody> createState() => _LibraryCatalogBodyState();
}

class _LibraryCatalogBodyState extends State<LibraryCatalogBody> {
  final _search = TextEditingController();
  late String? _shelf = widget.shelf;
  String? _status;
  Timer? _debounce;

  LibraryOverview _overview = const LibraryOverview();
  List<LibraryBook> _books = const [];
  int _page = 1;
  bool _hasMore = false;
  bool _loaded = false;
  bool _loadingMore = false;
  bool _exporting = false;
  bool _started = false;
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
      final library = _library;
      final overview = await library.overview();
      final result = await library.booksPage(query: _search.text, shelf: _shelf, status: _status);

      if (!mounted) {
        return;
      }

      setState(() {
        _overview = overview;
        _books = result.items;
        _hasMore = result.hasMore;
        _page = 1;
        _loaded = true;
        _error = null;
      });

      if (widget.startNew && !_started) {
        _started = true;
        unawaited(_editBook(null));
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
      final result = await _library.booksPage(query: _search.text, shelf: _shelf, status: _status, page: _page + 1);

      if (mounted) {
        setState(() {
          _books = [..._books, ...result.items];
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

  Future<void> _editBook(LibraryBook? book) async {
    final saved = await showLibraryForm<bool>(context, (_) => BookForm(overview: _overview, book: book));

    if (saved == true) {
      await _load();
    }
  }

  Future<void> _editShelf(LibraryShelfRef? shelf) async {
    if (await showLibraryForm<bool>(context, (_) => _ShelfForm(shelf: shelf)) == true) {
      await _load();
    }
  }

  Future<void> _import() async {
    if (await showDialog<bool>(context: context, builder: (_) => const _ImportDialog()) == true) {
      await _load();
    }
  }

  Future<void> _export() async {
    setState(() => _exporting = true);
    final messenger = ScaffoldMessenger.of(context);

    try {
      final bytes = await _library.exportCatalogue();
      final today = DateTime.now().toIso8601String().substring(0, 10);
      final saved = await FilePicker.saveFile(
        dialogTitle: 'حفظ فهرس المكتبة',
        fileName: 'library-catalogue-$today.csv',
        bytes: bytes,
        mimeType: 'text/csv',
      );

      if (saved != null) {
        messenger.showSnackBar(const SnackBar(content: Text('حُفظ الفهرس.')));
      }
    } on Object catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(messageFor(error))));
    } finally {
      if (mounted) {
        setState(() => _exporting = false);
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
          Wrap(
            spacing: NzSpace.s2,
            runSpacing: NzSpace.s2,
            children: [
              FilledButton.icon(
                key: const ValueKey('new-book'),
                onPressed: () => _editBook(null),
                icon: const NzIcon(NzIcons.plus, size: 18),
                label: const Text('إضافة كتاب'),
              ),
              OutlinedButton.icon(onPressed: _import, icon: const NzIcon(NzIcons.upload, size: 18), label: const Text('استيراد')),
              OutlinedButton.icon(
                onPressed: _exporting ? null : _export,
                icon: const NzIcon(NzIcons.download, size: 18),
                label: const Text('تصدير CSV'),
              ),
            ],
          ),
          const SizedBox(height: NzSpace.s3),
          _shelvesBar(context),
          const SizedBox(height: NzSpace.s3),
          LibrarySearchField(
            controller: _search,
            hint: 'ابحث بالرمز أو العنوان أو المؤلف',
            onChanged: (_) {
              _debounce?.cancel();
              _debounce = Timer(const Duration(milliseconds: 300), _load);
            },
          ),
          const SizedBox(height: NzSpace.s2),
          DropdownButtonFormField<String?>(
            initialValue: _status,
            isExpanded: true,
            decoration: const InputDecoration(labelText: 'الحالة'),
            items: const [
              DropdownMenuItem(child: Text('كلّ الحالات')),
              DropdownMenuItem(value: 'available', child: Text('متاح للإعارة')),
              DropdownMenuItem(value: 'loaned', child: Text('مُعار')),
              DropdownMenuItem(value: 'internal', child: Text('للمطالعة داخل المكتبة')),
            ],
            onChanged: (value) {
              setState(() => _status = value);
              _load();
            },
          ),
          const SizedBox(height: NzSpace.s4),
          if (_books.isEmpty)
            const EmptyState(message: 'لا كتبَ مطابقة.', icon: NzIcons.bookshelf)
          else
            _grid(context),
          if (_hasMore) LibraryLoadMore(busy: _loadingMore, onPressed: _more),
        ],
      ),
    );
  }

  Widget _shelvesBar(BuildContext context) {
    final c = context.nz;

    return Wrap(
      spacing: NzSpace.s1,
      runSpacing: NzSpace.s1,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        ChoiceChip(
          label: const Text('الكل'),
          selected: _shelf == null,
          onSelected: (_) {
            setState(() => _shelf = null);
            _load();
          },
        ),
        for (final shelf in _overview.shelves)
          Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              ChoiceChip(
                avatar: Container(width: 10, height: 10, color: BookCover.parseHex(shelf.color) ?? c.inkMuted),
                label: Text('${shelf.name} (${shelf.booksCount ?? 0})'),
                selected: _shelf == shelf.uuid,
                onSelected: (_) {
                  setState(() => _shelf = shelf.uuid);
                  _load();
                },
              ),
              IconButton(
                tooltip: 'تعديل التصنيف',
                visualDensity: VisualDensity.compact,
                onPressed: () => _editShelf(shelf),
                icon: NzIcon(NzIcons.edit, size: 16, color: c.inkMuted),
              ),
            ],
          ),
        TextButton.icon(
          key: const ValueKey('new-shelf'),
          onPressed: () => _editShelf(null),
          icon: const NzIcon(NzIcons.plus, size: 16),
          label: const Text('تصنيف'),
        ),
      ],
    );
  }

  Widget _grid(BuildContext context) {
    final c = context.nz;

    return LayoutBuilder(
      builder: (context, constraints) {
        final columns = (constraints.maxWidth / 150).floor().clamp(2, 8);
        final width = (constraints.maxWidth - (columns - 1) * NzSpace.s3) / columns;

        return Wrap(
          spacing: NzSpace.s3,
          runSpacing: NzSpace.s4,
          children: [
            for (final book in _books)
              InkWell(
                onTap: () => _editBook(book),
                child: SizedBox(
                  width: width,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: 4,
                    children: [
                      BookCover(title: book.title, author: book.author, coverPath: book.coverPath, shelfColor: book.shelf?.color, width: width),
                      Text(book.title, maxLines: 2, overflow: TextOverflow.ellipsis, style: NzType.label.copyWith(color: c.ink, fontWeight: FontWeight.w600)),
                      Text('${book.code} · ${book.author ?? '—'}', maxLines: 1, overflow: TextOverflow.ellipsis, style: NzType.caption.copyWith(color: c.inkMuted)),
                      _BookStatus(book: book),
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

class _BookStatus extends StatelessWidget {
  const _BookStatus({required this.book});

  final LibraryBook book;

  @override
  Widget build(BuildContext context) {
    if (!book.loanable) {
      return const NzTag('داخل المكتبة');
    }

    final available = book.available ?? book.copies;

    return available == 0 ? const NzTag('مُعار', bronze: true) : NzTag('متاح $available/${book.copies}');
  }
}

/// إضافةُ كتابٍ أو تعديلُه — حقولُ اللوحة كلُّها.
class BookForm extends StatefulWidget {
  const BookForm({super.key, required this.overview, this.book});

  final LibraryOverview overview;
  final LibraryBook? book;

  @override
  State<BookForm> createState() => _BookFormState();
}

class _BookFormState extends State<BookForm> {
  late final _code = TextEditingController(text: widget.book?.code ?? widget.overview.nextBookCode ?? '');
  late final _title = TextEditingController(text: widget.book?.title ?? '');
  late final _author = TextEditingController(text: widget.book?.author ?? '');
  late final _pages = TextEditingController(text: widget.book == null ? '' : '${widget.book!.pages}');
  late final _copies = TextEditingController(text: '${widget.book?.copies ?? 1}');
  late final _ageMin = TextEditingController(text: widget.book?.ageMin?.toString() ?? '');
  late final _ageMax = TextEditingController(text: widget.book?.ageMax?.toString() ?? '');
  late final _notes = TextEditingController(text: widget.book?.notes ?? '');
  late String? _shelf = widget.book?.shelf?.uuid ?? widget.overview.shelves.firstOrNull?.uuid;
  late bool _loanable = widget.book?.loanable ?? true;
  PreparedImage? _cover;
  bool _removeCover = false;
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    for (final controller in [_code, _title, _author, _pages, _copies, _ageMin, _ageMax, _notes]) {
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

    setState(() {
      _busy = true;
      _error = null;
    });

    final messenger = ScaffoldMessenger.of(context);

    try {
      final book = await AppScope.of(context).library.saveBook(
            uuid: widget.book?.uuid,
            code: _code.text,
            title: _title.text,
            author: _author.text,
            shelfUuid: _shelf!,
            pages: int.tryParse(_pages.text.trim()),
            copies: int.tryParse(_copies.text.trim()) ?? 1,
            loanable: _loanable,
            ageMin: int.tryParse(_ageMin.text.trim()),
            ageMax: int.tryParse(_ageMax.text.trim()),
            notes: _notes.text,
            cover: _cover,
            removeCover: _removeCover,
          );

      messenger.showSnackBar(SnackBar(content: Text('حُفظ «${book.title}».')));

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

  Future<void> _delete() async {
    if (!await confirmLibraryAction(context, 'حذفُ الكتاب من الفهرس؟') || !mounted) {
      return;
    }

    setState(() => _busy = true);
    final messenger = ScaffoldMessenger.of(context);

    try {
      await AppScope.of(context).library.deleteBook(widget.book!.uuid);
      messenger.showSnackBar(const SnackBar(content: Text('حُذف الكتاب من الفهرس، وتبقى إعاراتُه في أرشيف قرّائه.')));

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
    final preview = _cover != null ? MemoryImage(_cover!.bytes) as ImageProvider : (_removeCover ? null : MediaScope.imageOf(context, existing));

    Widget number(TextEditingController controller, String label) => Expanded(
          child: TextField(controller: controller, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: label)),
        );

    return LibraryFormScaffold(
      title: widget.book == null ? 'إضافة كتاب جديد' : 'تعديل بيانات الكتاب',
      error: _error,
      danger: widget.book == null
          ? null
          : TextButton.icon(
            onPressed: _busy ? null : _delete,
            icon: NzIcon(NzIcons.trash, size: 18, color: context.nz.danger),
            label: Text('حذف', style: TextStyle(color: context.nz.danger)),
            ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('إلغاء')),
        FilledButton(key: const ValueKey('save-book'), onPressed: _busy ? null : _save, child: const Text('حفظ الكتاب')),
      ],
      children: [
        Row(
          spacing: NzSpace.s3,
          children: [
            SizedBox(width: 110, child: TextField(controller: _code, decoration: const InputDecoration(labelText: 'الرمز', hintText: 'ق1'))),
            Expanded(child: TextField(key: const ValueKey('book-title'), controller: _title, decoration: const InputDecoration(labelText: 'العنوان'))),
          ],
        ),
        TextField(controller: _author, decoration: const InputDecoration(labelText: 'المؤلف')),
        DropdownButtonFormField<String>(
          initialValue: _shelf,
          isExpanded: true,
          decoration: const InputDecoration(labelText: 'التصنيف'),
          items: [for (final shelf in widget.overview.shelves) DropdownMenuItem(value: shelf.uuid, child: Text(shelf.name))],
          onChanged: (value) => setState(() => _shelf = value),
        ),
        Row(spacing: NzSpace.s3, children: [number(_pages, 'الصفحات'), number(_copies, 'النسخ')]),
        Row(spacing: NzSpace.s3, children: [number(_ageMin, 'من عمر'), number(_ageMax, 'إلى عمر')]),
        CheckboxListTile(
          value: _loanable,
          onChanged: (value) => setState(() => _loanable = value ?? _loanable),
          title: const Text('متاحٌ للإعارة'),
          subtitle: const Text('وإلا فللمطالعة داخل المكتبة فقط.'),
          contentPadding: EdgeInsets.zero,
          controlAffinity: ListTileControlAffinity.leading,
        ),
        TextField(
          key: const ValueKey('book-notes'),
          controller: _notes,
          minLines: 2,
          maxLines: 4,
          decoration: const InputDecoration(labelText: 'ملاحظات', hintText: 'مثال: مناسب لمن تجاوزوا 12 سنة'),
        ),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: NzSpace.s3,
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(NzRadius.sm),
              child: preview == null
                  ? BookCover(title: _title.text.isEmpty ? 'كتاب' : _title.text, width: 72)
                  : Image(image: preview, width: 72, height: 108, fit: BoxFit.cover),
            ),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 4,
                children: [
                  OutlinedButton.icon(onPressed: _pick, icon: const NzIcon(NzIcons.image, size: 18), label: const Text('صورة الغلاف (اختيارية)')),
                  Text(
                    'صورةٌ طولية للغلاف — PNG أو JPG أو WebP حتى 2 ميغابايت. وبلا صورةٍ يُرسم غلافٌ بلون التصنيف.',
                    style: NzType.caption.copyWith(color: context.nz.inkMuted),
                  ),
                  if (preview != null)
                    TextButton.icon(
                      onPressed: () => setState(() {
                        _cover = null;
                        _removeCover = true;
                      }),
                      icon: const NzIcon(NzIcons.trash, size: 16),
                      label: const Text('حذف الغلاف'),
                    ),
                ],
              ),
            ),
          ],
        ),
      ],
    );
  }
}

/// ألوانُ الغلاف المولَّد الجاهزة — ويُكتب غيرُها بصيغة `#RRGGBB`.
const _shelfColors = ['#7D0A0A', '#A65A1F', '#7A5F46', '#2F6B4F', '#1F5A6B', '#2B3F73', '#5B3A7A', '#3A3A3A'];

class _ShelfForm extends StatefulWidget {
  const _ShelfForm({this.shelf});

  final LibraryShelfRef? shelf;

  @override
  State<_ShelfForm> createState() => _ShelfFormState();
}

class _ShelfFormState extends State<_ShelfForm> {
  late final _name = TextEditingController(text: widget.shelf?.name ?? '');
  late final _base = TextEditingController(text: libraryNumber(widget.shelf?.basePoints ?? 10));
  late final _color = TextEditingController(text: widget.shelf?.color ?? _shelfColors.first);
  late bool _reference = widget.shelf?.isReference ?? false;
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _name.dispose();
    _base.dispose();
    _color.dispose();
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
    final base = num.tryParse(_base.text.trim());

    if (_name.text.trim().isEmpty || base == null) {
      setState(() => _error = 'الاسمُ ونقاطُ الأساس مطلوبة.');

      return;
    }

    await _run(
      (library) => library.saveShelf(
        uuid: widget.shelf?.uuid,
        name: _name.text.trim(),
        basePoints: base,
        color: _color.text.trim(),
        isReference: _reference,
      ),
    );
  }

  Future<void> _delete() async {
    if (await confirmLibraryAction(context, 'حذفُ التصنيف؟') && mounted) {
      await _run((library) => library.deleteShelf(widget.shelf!.uuid));
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return LibraryFormScaffold(
      title: widget.shelf == null ? 'تصنيف جديد' : 'تعديل تصنيف',
      error: _error,
      danger: widget.shelf == null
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
        TextField(key: const ValueKey('shelf-name'), controller: _name, decoration: const InputDecoration(labelText: 'الاسم')),
        TextField(
          controller: _base,
          keyboardType: const TextInputType.numberWithOptions(decimal: true),
          decoration: const InputDecoration(labelText: 'نقاط الأساس', helperText: 'تُضرب في معامل مستوى الإنجاز.'),
        ),
        Text('لون الغلاف المولَّد', style: NzType.label.copyWith(color: c.ink)),
        Wrap(
          spacing: NzSpace.s2,
          runSpacing: NzSpace.s2,
          children: [
            for (final hex in _shelfColors)
              InkWell(
                onTap: () => setState(() => _color.text = hex),
                child: Container(
                  width: 36,
                  height: 36,
                  decoration: BoxDecoration(
                    color: BookCover.parseHex(hex),
                    borderRadius: BorderRadius.circular(NzRadius.sm),
                    border: _color.text.toUpperCase() == hex ? Border.all(color: c.ink, width: 3) : null,
                  ),
                ),
              ),
          ],
        ),
        TextField(
          controller: _color,
          textDirection: TextDirection.ltr,
          onChanged: (_) => setState(() {}),
          decoration: const InputDecoration(labelText: 'أو اكتب اللون', hintText: '#7D0A0A'),
        ),
        CheckboxListTile(
          value: _reference,
          onChanged: (value) => setState(() => _reference = value ?? _reference),
          title: const Text('مرجعيّ (كتبه للمطالعة الداخلية افتراضياً)'),
          contentPadding: EdgeInsets.zero,
          controlAffinity: ListTileControlAffinity.leading,
        ),
      ],
    );
  }
}

class _ImportDialog extends StatefulWidget {
  const _ImportDialog();

  @override
  State<_ImportDialog> createState() => _ImportDialogState();
}

class _ImportDialogState extends State<_ImportDialog> {
  PlatformFile? _file;
  LibraryImportResult? _result;
  bool _busy = false;
  String? _error;

  Future<void> _pick() async {
    final files = await FilePicker.pickFiles(
      dialogTitle: 'اختر ملف المكتبة',
      type: FileType.custom,
      allowedExtensions: const ['json', 'csv'],
    );

    if (files.isNotEmpty && mounted) {
      setState(() {
        _file = files.first;
        _result = null;
        _error = null;
      });
    }
  }

  Future<void> _run() async {
    final file = _file;

    if (file == null) {
      setState(() => _error = 'اختر الملف أولاً.');

      return;
    }

    setState(() {
      _busy = true;
      _error = null;
    });

    try {
      final library = AppScope.of(context).library;
      final bytes = await file.readAsBytes();
      final result = await library.importFile(bytes, file.name);

      if (mounted) {
        setState(() {
          _result = result;
          _file = null;
          _busy = false;
        });
      }
    } on Object catch (error) {
      if (mounted) {
        setState(() {
          _busy = false;
          _error = messageFor(error);
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final result = _result;

    return AlertDialog(
      title: const Text('استيراد إلى المكتبة'),
      content: SizedBox(
        width: 480,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: NzSpace.s3,
            children: [
              const Text(
                'نسخةُ ملف المكتبة القديم (JSON): التصنيفاتُ والكتبُ والإعاراتُ بنقاطها، ويُطابَق كلُّ قارئٍ باسمه في طلاب المعهد. '
                'أو فهرسٌ CSV من الملف نفسه أو من تطبيق Book Catalogue. وما سبق رمزُه لا يتكرّر.',
              ),
              OutlinedButton.icon(
                onPressed: _busy ? null : _pick,
                icon: const NzIcon(NzIcons.upload, size: 18),
                label: Text(_file?.name ?? 'اختر الملف'),
              ),
              if (_error != null) Text(_error!, style: NzType.label.copyWith(color: c.danger)),
              if (result != null)
                Container(
                  padding: const EdgeInsets.all(NzSpace.s3),
                  decoration: BoxDecoration(color: c.successSoft, borderRadius: BorderRadius.circular(NzRadius.sm)),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: 4,
                    children: [
                      Text(
                        'أُضيف ${result.books} كتاباً و${result.shelves} تصنيفاً${result.loans == null ? '' : ' و${result.loans} إعارة'}.',
                        style: NzType.label.copyWith(color: c.success),
                      ),
                      if (result.unmatched.isNotEmpty)
                        Text(
                          'لم يُطابَق في الطلاب: ${result.unmatched.join('، ')} — صحّح أسماءهم أو سجّلهم ثم أعد الاستيراد.',
                          style: NzType.caption.copyWith(color: c.warning),
                        ),
                    ],
                  ),
                ),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, result != null), child: const Text('إغلاق')),
        FilledButton(onPressed: _busy ? null : _run, child: const Text('استيراد')),
      ],
    );
  }
}
