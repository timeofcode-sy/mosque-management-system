import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

/// اختيارُ الأجزاء المحفوظة بأسنان شريط الأجزاء ([NzJuzProgress]) — نظيرُ `x-juz-picker` في اللوحة.
///
/// الضغطُ على سنٍّ يبدّله، والسحبُ أفقياً عبر الأسنان يحدّد السلسلةَ بين سنّ البدء وسنّ الرفع، في أيّ
/// اتجاهٍ ومن أيّ موضع، وتبقى السلاسلُ الأخرى كما هي — فالمحفوظُ القديم يكون غالباً من أوّل المصحف أو آخره.
/// والسحبُ يبدأ بحال سنّه: من سنٍّ محدَّد يُلغي السلسلة، ومن غيره يحدّدها. وأثناء السحب تُرسم المسودّة،
/// ولا يُستدعى [onChanged] إلا عند الرفع.
///
/// بين كل عشرة أجزاء فراغٌ أوسع (بعد 10 و20)، والأرقامُ تحتها كلُّها حين يتّسع الشريط، وفي الضيّق الأوّلُ
/// ومضاعفاتُ الخمسة. والسحبُ الرأسيّ يبقى لتمرير الصفحة.
class JuzPicker extends StatefulWidget {
  const JuzPicker({
    super.key,
    required this.selected,
    required this.onChanged,
    this.available,
  });

  /// أرقامُ الأجزاء المحدَّدة (1–30).
  final Set<int> selected;

  final ValueChanged<Set<int>> onChanged;

  /// الأجزاءُ التي لها بندٌ في المنهج — وما سواها سنٌّ باهتٌ لا يُختار. `null`: الثلاثون كلُّها.
  final Set<int>? available;

  @override
  State<JuzPicker> createState() => _JuzPickerState();
}

class _JuzPickerState extends State<JuzPicker> {
  static const double _toothHeight = 34;
  static const double _ticksHeight = 18;

  _Drag? _drag;
  Set<int>? _draft;

  Set<int> get _shown => _draft ?? widget.selected;

  bool _isAvailable(int juz) => widget.available?.contains(juz) ?? true;

  void _paint(int to) {
    final drag = _drag!;
    final from = drag.from < to ? drag.from : to;
    final until = drag.from < to ? to : drag.from;
    final range = {
      for (var juz = from; juz <= until; juz++)
        if (_isAvailable(juz)) juz,
    };

    setState(() {
      _draft = drag.adding ? {...drag.base, ...range} : drag.base.difference(range);
    });
  }

  void _start(int juz) {
    _drag = _Drag(
      from: juz,
      base: Set.of(widget.selected),
      adding: !widget.selected.contains(juz),
    );
    _paint(juz);
  }

  void _finish() {
    final draft = _draft;

    setState(() {
      _drag = null;
      _draft = null;
    });

    if (draft != null) {
      widget.onChanged(draft);
    }
  }

  void _toggle(int juz) {
    if (!_isAvailable(juz)) {
      return;
    }

    final next = Set.of(widget.selected);
    next.contains(juz) ? next.remove(juz) : next.add(juz);
    widget.onChanged(next);
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final rtl = Directionality.of(context) == TextDirection.rtl;
    final count = _shown.length;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(
          'اضغط على الجزء لتحديده أو إلغائه، أو اسحب عبر الأسنان لتحديد سلسلةٍ كاملة — والسحبُ من جزءٍ محدَّد يلغيها.',
          style: NzType.label.copyWith(color: c.inkMuted),
        ),
        const SizedBox(height: NzSpace.s2),
        Row(
          children: [
            Expanded(
              child: Text(
                'محفوظ ${nzDigits(count)} من 30 جزءًا',
                style: NzType.label.copyWith(fontWeight: FontWeight.w600, color: c.ink),
              ),
            ),
            if (widget.selected.isNotEmpty)
              TextButton(
                onPressed: () => widget.onChanged(<int>{}),
                child: const Text('مسح'),
              ),
          ],
        ),
        const SizedBox(height: NzSpace.s1),
        LayoutBuilder(
          builder: (context, constraints) {
            final layout = _JuzLayout(width: constraints.maxWidth, rtl: rtl);

            return Semantics(
              label: 'الأجزاء المحفوظة: ${nzDigits(count)} من 30',
              child: MouseRegion(
                cursor: SystemMouseCursors.click,
                child: GestureDetector(
                  behavior: HitTestBehavior.opaque,
                  dragStartBehavior: DragStartBehavior.down,
                  onTapUp: (details) => _toggle(layout.juzAt(details.localPosition.dx)),
                  onHorizontalDragStart: (details) => _start(layout.juzAt(details.localPosition.dx)),
                  onHorizontalDragUpdate: (details) => _paint(layout.juzAt(details.localPosition.dx)),
                  onHorizontalDragEnd: (_) => _finish(),
                  onHorizontalDragCancel: _finish,
                  child: SizedBox(
                    height: _toothHeight + _ticksHeight,
                    width: double.infinity,
                    child: CustomPaint(
                      painter: _JuzPickerPainter(
                        layout: layout,
                        selected: _shown,
                        available: widget.available,
                        toothHeight: _toothHeight,
                        done: c.primary,
                        rest: c.line,
                        ink: c.ink,
                        muted: c.inkMuted,
                        textDirection: Directionality.of(context),
                      ),
                    ),
                  ),
                ),
              ),
            );
          },
        ),
      ],
    );
  }
}

class _Drag {
  const _Drag({required this.from, required this.base, required this.adding});

  final int from;
  final Set<int> base;
  final bool adding;
}

/// مواضعُ الأسنان الثلاثين: فراغٌ ثابت بينها، وفراغٌ مضاعف بعد كل عشرة. الجزءُ الأوّل في البداية (اليمين).
class _JuzLayout {
  _JuzLayout({required this.width, required this.rtl})
      : tooth = (width - _gap * 29 - _decadeGap * 2) / 30;

  static const double _gap = 3;
  static const double _decadeGap = 3;

  final double width;
  final bool rtl;
  final double tooth;

  /// الحافّةُ اليسرى للجزء [juz].
  double left(int juz) {
    final fromStart = (juz - 1) * (tooth + _gap) + ((juz - 1) ~/ 10) * _decadeGap;

    return rtl ? width - fromStart - tooth : fromStart;
  }

  double center(int juz) => left(juz) + tooth / 2;

  /// أقربُ سنٍّ إلى [dx] — فيبقى السحبُ صحيحاً في الفراغ بين الأسنان وبعد طرفَي الشريط.
  int juzAt(double dx) {
    var nearest = 1;

    for (var juz = 2; juz <= 30; juz++) {
      if ((center(juz) - dx).abs() < (center(nearest) - dx).abs()) {
        nearest = juz;
      }
    }

    return nearest;
  }
}

class _JuzPickerPainter extends CustomPainter {
  _JuzPickerPainter({
    required this.layout,
    required this.selected,
    required this.available,
    required this.toothHeight,
    required this.done,
    required this.rest,
    required this.ink,
    required this.muted,
    required this.textDirection,
  });

  final _JuzLayout layout;
  final Set<int> selected;
  final Set<int>? available;
  final double toothHeight;
  final Color done;
  final Color rest;
  final Color ink;
  final Color muted;
  final TextDirection textDirection;

  @override
  void paint(Canvas canvas, Size size) {
    final w = layout.tooth;
    final rise = (w * nzSlope).clamp(0.0, 9.0);
    // في الشريط الضيّق لا تتّسع الأرقامُ الثلاثون: الأوّلُ ومضاعفاتُ الخمسة وحدها.
    final everyTick = w >= 14;

    for (var juz = 1; juz <= 30; juz++) {
      final x0 = layout.left(juz);
      final on = selected.contains(juz);
      final usable = available?.contains(juz) ?? true;
      final path = Path()
        ..moveTo(x0, rise)
        ..lineTo(x0 + w, 0)
        ..lineTo(x0 + w, toothHeight)
        ..lineTo(x0, toothHeight)
        ..close();

      canvas.drawPath(
        path,
        Paint()..color = (on ? done : rest).withValues(alpha: usable ? 1 : 0.35),
      );

      if (!everyTick && juz != 1 && juz % 5 != 0) {
        continue;
      }

      final label = TextPainter(
        text: TextSpan(
          text: '$juz',
          style: NzType.label.copyWith(
            fontSize: 10,
            height: 1.4,
            color: on ? ink : muted,
            fontWeight: on ? FontWeight.w700 : FontWeight.w500,
          ),
        ),
        textDirection: textDirection,
      )..layout();

      label.paint(canvas, Offset(x0 + (w - label.width) / 2, toothHeight + 3));
    }
  }

  @override
  bool shouldRepaint(_JuzPickerPainter old) =>
      old.selected != selected ||
      old.layout.width != layout.width ||
      old.layout.rtl != layout.rtl ||
      old.done != done ||
      old.rest != rest ||
      old.available != available;
}
