import 'package:flutter/material.dart';

/// Text that appears word by word in reading order, each word fading in after the one before.
///
/// The whole text is laid out from the first frame (words not yet shown are transparent), so
/// the lines never reflow while it appears. Plays once per mount; with animations disabled
/// (MediaQuery.disableAnimations) it is shown at once.
class NzRevealText extends StatefulWidget {
  const NzRevealText(
    this.text, {
    super.key,
    this.style,
    this.textAlign,
    this.delay = Duration.zero,
    this.step = const Duration(milliseconds: 150),
    this.fade = const Duration(milliseconds: 450),
  });

  final String text;
  final TextStyle? style;
  final TextAlign? textAlign;

  /// Before the first word.
  final Duration delay;

  /// Between the start of one word and the next.
  final Duration step;

  /// How long each word takes to fade in.
  final Duration fade;

  @override
  State<NzRevealText> createState() => _NzRevealTextState();
}

class _NzRevealTextState extends State<NzRevealText> with SingleTickerProviderStateMixin {
  late List<String> _words = _split(widget.text);
  late final AnimationController _controller = AnimationController(vsync: this, duration: _total);

  static List<String> _split(String text) => text.split(' ').where((w) => w.isNotEmpty).toList();

  Duration get _total => widget.delay + widget.step * (_words.isEmpty ? 0 : _words.length - 1) + widget.fade;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (MediaQuery.maybeDisableAnimationsOf(context) ?? false) {
      _controller.value = 1;
    } else if (_controller.value == 0 && !_controller.isAnimating) {
      _controller.forward();
    }
  }

  @override
  void didUpdateWidget(NzRevealText old) {
    super.didUpdateWidget(old);
    if (old.text != widget.text) {
      _words = _split(widget.text);
      _controller.duration = _total;
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final style = DefaultTextStyle.of(context).style.merge(widget.style);
    final color = style.color ?? const Color(0xFF000000);
    final total = _total.inMicroseconds;

    return AnimatedBuilder(
      animation: _controller,
      builder: (context, _) {
        final elapsed = _controller.value * total;
        return Text.rich(
          TextSpan(children: [
            for (var i = 0; i < _words.length; i++) ...[
              if (i > 0) const TextSpan(text: ' '),
              TextSpan(
                text: _words[i],
                style: TextStyle(color: color.withValues(alpha: color.a * _opacity(elapsed, i))),
              ),
            ],
          ]),
          style: style,
          textAlign: widget.textAlign,
        );
      },
    );
  }

  double _opacity(double elapsed, int index) {
    final start = (widget.delay + widget.step * index).inMicroseconds;
    final t = ((elapsed - start) / widget.fade.inMicroseconds).clamp(0.0, 1.0);
    return Curves.easeOut.transform(t);
  }
}
