import 'package:flutter/material.dart';

import 'generated/tokens.dart';

/// The house-lattice pattern (v3 `Pattern`): the logo's hexagon repeated like a honeycomb, a four-point star
/// in one cell of every four, so the six cells around each star stay empty. Use it as a quiet ground behind
/// content, never behind small text.
///
/// Ported from `nuzuln-pattern-tile-*.svg` (tile 240 x 448): the lines and stars are the same polygons.
enum NzPatternTone {
  /// Night ground with a lattice just above it: login, splash, heroes.
  night(NzBrand.night, Color(0xFF143A32), Color(0xFF1F463C)),

  /// Mist ground for quiet bands in the light theme.
  mist(NzBrand.mist, Color(0xFFE6EBE6), Color(0xFFD8DFD9));

  const NzPatternTone(this.ground, this.line, this.star);

  final Color ground;
  final Color line;
  final Color star;
}

class NzPattern extends StatelessWidget {
  const NzPattern({super.key, this.tone = NzPatternTone.night, this.scale = 1, this.child});

  final NzPatternTone tone;

  /// 1 draws the hexagons at their natural 120px width.
  final double scale;
  final Widget? child;

  @override
  Widget build(BuildContext context) => CustomPaint(
        painter: _PatternPainter(tone, scale),
        child: child,
      );
}

const double _cellW = 120;
const double _cellH = 224;
const double _starTileW = 240;
const double _starTileH = 448;

/// Hexagon centres on the cell grid (ten hexagons so that it joins seamlessly).
const List<List<double>> _centres = [
  [0, 0], [60, 112], [120, 0], [0, 224], [120, 224], [-60, 112], [60, -112], [60, 336], [-60, -112], [180, 112],
];

/// One star in every four cells, in staggered rows: none of the six cells around a star holds another.
const List<List<double>> _stars = [
  [60, 112], [180, 336],
];

class _PatternPainter extends CustomPainter {
  _PatternPainter(this.tone, this.scale);

  final NzPatternTone tone;
  final double scale;

  @override
  void paint(Canvas canvas, Size size) {
    canvas.drawRect(Offset.zero & size, Paint()..color = tone.ground);
    canvas.clipRect(Offset.zero & size);
    final line = Paint()
      ..color = tone.line
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.5
      ..strokeJoin = StrokeJoin.miter;
    final fill = Paint()..color = tone.star;

    final hex = Path()
      ..moveTo(0, -77)
      ..lineTo(60, -35)
      ..lineTo(60, 35)
      ..lineTo(0, 77)
      ..lineTo(-60, 35)
      ..lineTo(-60, -35)
      ..close();
    final star = Path()
      ..moveTo(0, -11)
      ..lineTo(3.5, -3.5)
      ..lineTo(11, 0)
      ..lineTo(3.5, 3.5)
      ..lineTo(0, 11)
      ..lineTo(-3.5, 3.5)
      ..lineTo(-11, 0)
      ..lineTo(-3.5, -3.5)
      ..close();

    final w = _cellW * scale;
    final h = _cellH * scale;
    for (var ty = -1; ty * h < size.height; ty++) {
      for (var tx = -1; tx * w < size.width; tx++) {
        canvas.save();
        canvas.translate(tx * w, ty * h);
        canvas.scale(scale);
        for (final c in _centres) {
          canvas.drawPath(hex.shift(Offset(c[0], c[1])), line);
        }
        canvas.restore();
      }
    }

    final starW = _starTileW * scale;
    final starH = _starTileH * scale;
    for (var ty = 0; ty * starH < size.height; ty++) {
      for (var tx = 0; tx * starW < size.width; tx++) {
        canvas.save();
        canvas.translate(tx * starW, ty * starH);
        canvas.scale(scale);
        for (final c in _stars) {
          canvas.drawPath(star.shift(Offset(c[0], c[1])), fill);
        }
        canvas.restore();
      }
    }
  }

  @override
  bool shouldRepaint(_PatternPainter old) => old.tone != tone || old.scale != scale;
}
