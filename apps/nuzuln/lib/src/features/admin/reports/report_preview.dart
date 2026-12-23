import 'dart:async';
import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
import 'package:printing/printing.dart';

import 'report_image.dart';

/// معاينةُ التقرير وتصديرُه: صفحاتُ المستند نفسِه الذي يُطبع، وتحتها أفعالٌ بأسمائها (طباعة · PDF · صورة)
/// بدل شريطِ أيقوناتٍ بلا كلام.
///
/// ولمسةٌ واحدة على الصفحة تكبّرها حيث لُمست ([ReportZoomScreen]) — لا نقرتان لا يعرفهما أحد.
class ReportPreview extends StatefulWidget {
  const ReportPreview({super.key, required this.build, required this.fileName});

  /// يبني بايتات المستند — مرّةً واحدة، ومنها المعاينةُ والطباعةُ والصورة.
  final Future<Uint8List> Function() build;

  /// اسمُ الملف بلا امتداد.
  final String fileName;

  @override
  State<ReportPreview> createState() => _ReportPreviewState();
}

class _ReportPreviewState extends State<ReportPreview> {
  Future<Uint8List>? _bytes;

  /// الفعلُ الجاري (`print` · `pdf` · `image`) — فلا يُضغط زرّان معاً.
  String? _busy;

  // مرجعٌ ثابت: `PdfPreviewCustom` يعيد التنقيط كلّما تبدّلت الدالّة.
  Future<Uint8List> _document(Object? _) => _bytes ??= widget.build();

  String get _name => ReportImage.safeName(widget.fileName);

  Future<void> _run(
    String action,
    Future<void> Function(Uint8List bytes) body,
  ) async {
    final messenger = ScaffoldMessenger.of(context);
    setState(() => _busy = action);

    try {
      await body(await _document(null));
    } on Object catch (error) {
      messenger.showSnackBar(
        SnackBar(content: Text('تعذّر تصديرُ التقرير: $error')),
      );
    } finally {
      if (mounted) {
        setState(() => _busy = null);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final messenger = ScaffoldMessenger.of(context);

    Widget glyph(String action, String icon) => _busy == action
        ? const SizedBox.square(
            dimension: 18,
            child: CircularProgressIndicator(strokeWidth: 2),
          )
        : NzIcon(icon, size: 18);

    VoidCallback? run(
      String action,
      Future<void> Function(Uint8List bytes) body,
    ) => _busy == null ? () => _run(action, body) : null;

    const label = TextStyle(fontWeight: FontWeight.w600);

    return Column(
      children: [
        Expanded(
          child: PdfPreviewCustom(
            build: _document,
            maxPageWidth: 860,
            scrollViewDecoration: BoxDecoration(color: c.surfaceSunken),
            onError: (context, error) => EmptyState(
              message: 'تعذّر بناءُ التقرير: $error',
              icon: NzIcons.warning,
            ),
            pagesBuilder: _pages,
          ),
        ),
        Material(
          color: c.surfaceRaised,
          shape: Border(top: BorderSide(color: c.line)),
          child: Padding(
            padding: const EdgeInsets.symmetric(
              horizontal: NzSpace.s4,
              vertical: NzSpace.s3,
            ),
            child: Center(
              heightFactor: 1,
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 560),
                child: Row(
                  spacing: NzSpace.s2,
                  children: [
                    Expanded(
                      child: FilledButton.icon(
                        key: const ValueKey('report-print'),
                        onPressed: run(
                          'print',
                          (bytes) => Printing.layoutPdf(
                            name: _name,
                            onLayout: (_) => bytes,
                          ),
                        ),
                        icon: glyph('print', NzIcons.printer),
                        label: const FittedBox(
                          child: Text('طباعة', style: label),
                        ),
                      ),
                    ),
                    Expanded(
                      child: OutlinedButton.icon(
                        key: const ValueKey('report-pdf'),
                        onPressed: run(
                          'pdf',
                          (bytes) => Printing.sharePdf(
                            bytes: bytes,
                            filename: '$_name.pdf',
                          ),
                        ),
                        icon: glyph('pdf', NzIcons.reports),
                        label: const FittedBox(
                          child: Text('PDF', style: label),
                        ),
                      ),
                    ),
                    Expanded(
                      child: OutlinedButton.icon(
                        key: const ValueKey('report-image'),
                        onPressed: run(
                          'image',
                          (bytes) => ReportImage.export(
                            messenger,
                            pdf: bytes,
                            baseName: _name,
                          ),
                        ),
                        icon: glyph('image', NzIcons.image),
                        label: const FittedBox(
                          child: Text('صورة', style: label),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ],
    );
  }

  Widget _pages(BuildContext context, List<PdfPreviewPageData> pages) {
    final c = context.nz;

    return ListView.builder(
      padding: const EdgeInsets.fromLTRB(
        NzSpace.s3,
        NzSpace.s3,
        NzSpace.s3,
        NzSpace.s5,
      ),
      itemCount: pages.length + 1,
      itemBuilder: (context, index) {
        if (index == 0) {
          return Padding(
            padding: const EdgeInsets.only(bottom: NzSpace.s2),
            child: Text(
              pages.length == 1
                  ? 'المس الصفحةَ لتكبيرها'
                  : '${pages.length} صفحات · المس الصفحةَ لتكبيرها',
              textAlign: TextAlign.center,
              style: NzType.caption.copyWith(color: c.inkMuted),
            ),
          );
        }

        final page = pages[index - 1];

        return Padding(
          padding: const EdgeInsets.only(bottom: NzSpace.s3),
          child: ReportPageCard(
            page: page,
            label: 'الصفحة $index — المس للتكبير',
            onTapAt: (at) => Navigator.of(context, rootNavigator: true).push(
              MaterialPageRoute<void>(
                fullscreenDialog: true,
                builder: (_) => ReportZoomScreen(
                  page: page,
                  title: 'صفحة $index من ${pages.length}',
                  focus: at,
                  sharp: () => _sharp(index - 1),
                ),
              ),
            ),
          ),
        );
      },
    );
  }

  /// الصفحةُ بدقّة التصدير — المعاينةُ بعرض الشاشة فتتغبّش حين تُكبَّر.
  Future<ui.Image?> _sharp(int index) async {
    await for (final page in Printing.raster(
      await _document(null),
      pages: [index],
      dpi: ReportImage.dpi,
    )) {
      return page.toImage();
    }

    return null;
  }
}

/// صفحةٌ في المعاينة: ورقةٌ بيضاء تُلمس مرّةً، ويصل موضعُ اللمس كسراً من عرضها وارتفاعها.
class ReportPageCard extends StatelessWidget {
  const ReportPageCard({
    super.key,
    required this.page,
    required this.onTapAt,
    this.label,
  });

  final PdfPreviewPageData page;
  final ValueChanged<Offset> onTapAt;
  final String? label;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      label: label,
      child: AspectRatio(
        aspectRatio: page.aspectRatio,
        child: LayoutBuilder(
          builder: (context, constraints) => MouseRegion(
            cursor: SystemMouseCursors.zoomIn,
            child: GestureDetector(
              onTapUp: (details) => onTapAt(
                Offset(
                  details.localPosition.dx / constraints.maxWidth,
                  details.localPosition.dy / constraints.maxHeight,
                ),
              ),
              child: DecoratedBox(
                decoration: BoxDecoration(
                  color: Colors.white,
                  border: Border.all(color: context.nz.line),
                ),
                child: Image(
                  image: page.image,
                  fit: BoxFit.fill,
                  gaplessPlayback: true,
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// صفحةٌ مكبَّرة بملء الشاشة: تُفتح على ما لُمس، ولمسةٌ أخرى تعيدها كاملةً ثم تكبّرها، والإصبعان والعجلةُ كما هما.
class ReportZoomScreen extends StatefulWidget {
  const ReportZoomScreen({
    super.key,
    required this.page,
    required this.title,
    required this.focus,
    required this.sharp,
  });

  final PdfPreviewPageData page;
  final String title;

  /// موضعُ اللمس من الصفحة (0–1 في كلّ محور).
  final Offset focus;

  /// الصفحةُ بدقّةٍ أعلى — تحلّ محلّ صورة المعاينة حين تجهز.
  final Future<ui.Image?> Function() sharp;

  static const double scale = 2.5;

  @override
  State<ReportZoomScreen> createState() => _ReportZoomScreenState();
}

class _ReportZoomScreenState extends State<ReportZoomScreen> {
  final _transform = TransformationController();
  ui.Image? _sharp;
  bool _opened = false;

  @override
  void initState() {
    super.initState();
    unawaited(_load());
  }

  Future<void> _load() async {
    try {
      final image = await widget.sharp();

      if (!mounted) {
        image?.dispose();

        return;
      }

      setState(() => _sharp = image);
    } on Object {
      // تبقى صورةُ المعاينة.
    }
  }

  @override
  void dispose() {
    _transform.dispose();
    _sharp?.dispose();
    super.dispose();
  }

  /// يكبّر حول [point] (بإحداثيات المشهد) دون أن يخرج المشهدُ من إطار الشاشة.
  void _zoomAt(Offset point, Size view) {
    const s = ReportZoomScreen.scale;
    final x = (view.width / 2 - point.dx * s).clamp(view.width * (1 - s), 0.0);
    final y = (view.height / 2 - point.dy * s).clamp(
      view.height * (1 - s),
      0.0,
    );

    _transform.value = Matrix4.identity()
      ..translateByDouble(x, y, 0, 1)
      ..scaleByDouble(s, s, s, 1);
  }

  void _tap(Offset local, Size view) {
    if (_transform.value.getMaxScaleOnAxis() > 1.05) {
      _transform.value = Matrix4.identity();
    } else {
      _zoomAt(_transform.toScene(local), view);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final sharp = _sharp;

    return Scaffold(
      backgroundColor: c.surfaceSunken,
      appBar: AppBar(title: Text(widget.title)),
      body: LayoutBuilder(
        builder: (context, constraints) {
          final view = constraints.biggest;
          final fitted = applyBoxFit(
            BoxFit.contain,
            Size(widget.page.aspectRatio, 1),
            view,
          ).destination;

          if (!_opened) {
            _opened = true;
            _zoomAt(
              Offset(
                (view.width - fitted.width) / 2 +
                    widget.focus.dx * fitted.width,
                (view.height - fitted.height) / 2 +
                    widget.focus.dy * fitted.height,
              ),
              view,
            );
          }

          return GestureDetector(
            key: const ValueKey('report-zoom'),
            behavior: HitTestBehavior.opaque,
            onTapUp: (details) => _tap(details.localPosition, view),
            child: InteractiveViewer(
              transformationController: _transform,
              maxScale: 8,
              child: SizedBox.fromSize(
                size: view,
                child: Center(
                  child: SizedBox.fromSize(
                    size: fitted,
                    child: ColoredBox(
                      color: Colors.white,
                      child: sharp == null
                          ? Image(image: widget.page.image, fit: BoxFit.fill)
                          : RawImage(
                              image: sharp,
                              fit: BoxFit.fill,
                              filterQuality: FilterQuality.medium,
                            ),
                    ),
                  ),
                ),
              ),
            ),
          );
        },
      ),
    );
  }
}
