part of 'mark.dart';

/// العلامةُ تُرسم أمام العين كما في فيديو البدء في الهوية (`nuzuln_v3_splash`) — بلا صوت:
/// التنوينُ أولاً، ثم النونُ والزاي، ثم اللامُ والألف، ثم السقف، فالهلال، فالنجمتان تلمعان.
///
/// من الرسم نفسه لا من ملف فيديو: يعمل على أندرويد وويندوز بلا إضافة، ويبقى حادّاً بكل مقاس.
/// ومن طلب تقليلَ الحركة في نظامه يرى العلامةَ كاملةً من أوّل إطار.
class NzAnimatedMark extends StatefulWidget {
  const NzAnimatedMark({
    super.key,
    this.height = 128,
    this.ribbons,
    this.lights,
    this.duration = const Duration(milliseconds: 2400),
    this.semanticLabel = 'نزلاً',
  });

  final double height;
  final Color? ribbons;
  final Color? lights;
  final Duration duration;
  final String? semanticLabel;

  @override
  State<NzAnimatedMark> createState() => _NzAnimatedMarkState();
}

class _NzAnimatedMarkState extends State<NzAnimatedMark> with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(vsync: this, duration: widget.duration);

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();

    if (MediaQuery.maybeDisableAnimationsOf(context) ?? false) {
      _controller.value = 1;
    } else if (!_controller.isAnimating && _controller.value == 0) {
      _controller.forward();
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final paint = AnimatedBuilder(
      animation: _controller,
      builder: (context, _) => CustomPaint(
        size: Size(NzMark.widthFor(widget.height), widget.height),
        painter: _NzAnimatedMarkPainter(
          widget.ribbons ?? scheme.primary,
          widget.lights ?? scheme.onSurface,
          _controller.value,
        ),
      ),
    );
    final label = widget.semanticLabel;

    return label == null ? ExcludeSemantics(child: paint) : Semantics(label: label, image: true, child: paint);
  }
}

class _NzAnimatedMarkPainter extends CustomPainter {
  _NzAnimatedMarkPainter(this.ribbons, this.lights, this.t);

  final Color ribbons;
  final Color lights;

  /// تقدّمُ الرسم من 0 إلى 1.
  final double t;

  /// ترتيبُ ظهور الأشرطة (فهارسُها في `_ribbons`): التنوين، النون والزاي، اللام والألف، السقف.
  static const List<int> _order = [8, 9, 0, 1, 2, 4, 5, 6, 3, 7, 10, 11];

  /// الأشرطةُ تملأ أوّل 70% من الزمن، كلٌّ في 16% منه بفاصلٍ ثابت بين بداياتها.
  static const double _ribbonSpan = 0.70;
  static const double _each = 0.16;

  static double _phase(double t, double start, double length) => ((t - start) / length).clamp(0.0, 1.0);

  @override
  void paint(Canvas canvas, Size size) {
    canvas.scale(size.height / _markH);
    final r = Paint()..color = ribbons;
    final step = (_ribbonSpan - _each) / (_order.length - 1);

    for (var i = 0; i < _order.length; i++) {
      final progress = Curves.easeOutCubic.transform(_phase(t, i * step, _each));

      if (progress <= 0) {
        continue;
      }

      final poly = _ribbons[_order[i]];
      final path = Path()..moveTo(poly[0], poly[1]);
      for (var k = 2; k < poly.length; k += 2) {
        path.lineTo(poly[k], poly[k + 1]);
      }
      path.close();

      // الشريطُ يُرسم كأنّ قلماً يمدّه: القائمُ من أسفله إلى أعلاه، والمائلُ من يمينه — اتجاهُ الكتابة.
      final bounds = path.getBounds();
      final reveal = bounds.height >= bounds.width
          ? Rect.fromLTRB(bounds.left, bounds.bottom - bounds.height * progress, bounds.right, bounds.bottom)
          : Rect.fromLTRB(bounds.right - bounds.width * progress, bounds.top, bounds.right, bounds.bottom);

      canvas.save();
      canvas.clipRect(reveal.inflate(0.5));
      canvas.drawPath(path, r);
      canvas.restore();
    }

    // الهلال: يظهر ويكبر قليلاً بعد السقف.
    final moon = Curves.easeOut.transform(_phase(t, 0.68, 0.14));
    if (moon > 0) {
      final center = Offset(_moonOuter[0], _moonOuter[1]);
      final path = Path.combine(
        PathOperation.difference,
        Path()..addOval(Rect.fromCircle(center: center, radius: _moonOuter[2])),
        Path()..addOval(Rect.fromCircle(center: Offset(_moonInner[0], _moonInner[1]), radius: _moonInner[2])),
      );
      _drawScaled(canvas, path, center, 0.6 + 0.4 * moon, Paint()..color = lights.withValues(alpha: lights.a * moon));
    }

    // النجمتان: تتلألآن واحدةً بعد الأخرى — تكبران فوق حجمهما قليلاً ثم تستقرّان.
    for (var s = 0, n = 0; s < _starSegs.length; s += 4, n++) {
      final phase = _phase(t, 0.80 + n * 0.06, 0.14);
      if (phase <= 0) {
        continue;
      }

      final star = Path()..moveTo(_starSegs[s][0], _starSegs[s][1]);
      for (var k = s; k < s + 4; k++) {
        final g = _starSegs[k];
        star.cubicTo(g[2], g[3], g[4], g[5], g[6], g[7]);
      }
      star.close();

      final twinkle = Curves.elasticOut.transform(phase);
      _drawScaled(canvas, star, star.getBounds().center, twinkle, Paint()..color = lights.withValues(alpha: lights.a * phase.clamp(0.0, 1.0)));
    }
  }

  static void _drawScaled(Canvas canvas, Path path, Offset center, double scale, Paint paint) {
    canvas.save();
    canvas.translate(center.dx, center.dy);
    canvas.scale(scale);
    canvas.translate(-center.dx, -center.dy);
    canvas.drawPath(path, paint);
    canvas.restore();
  }

  @override
  bool shouldRepaint(_NzAnimatedMarkPainter old) => old.t != t || old.ribbons != ribbons || old.lights != lights;
}
