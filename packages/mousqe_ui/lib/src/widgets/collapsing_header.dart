import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart' show ScrollDirection;

/// أدواتُ البحث والتصفية فوق قائمة: تنطوي حين يُنزَل في القائمة وتعود عند أوّل رفعٍ إلى الأعلى، فتبقى الشاشةُ
/// لما يُقرأ لا لما يُضبط.
///
/// و[collapsed] شريطٌ نحيل يحلّ محلَّها وهي مطويّة (ما اختير في التقرير مثلاً) ولمستُه تعيدها؛ وبدونه تختفي كلُّها.
/// وبلا شريطٍ لا تنطوي فوق قائمةٍ قصيرة: لو انطوت لاتّسعت الشاشةُ لها كلِّها فلا يبقى ما يُمرَّر ليعيد الأدوات.
class CollapsingHeader extends StatefulWidget {
  const CollapsingHeader({
    super.key,
    required this.header,
    required this.child,
    this.collapsed,
  });

  final Widget header;
  final Widget child;
  final Widget Function(BuildContext context, VoidCallback expand)? collapsed;

  @override
  State<CollapsingHeader> createState() => _CollapsingHeaderState();
}

class _CollapsingHeaderState extends State<CollapsingHeader> {
  static const _slack = 48.0;

  /// أقلُّ مسافةٍ في اتّجاهٍ واحد تُعدّ قصداً: رفعُ الإصبع يرتدّ نقطةً أو نقطتين، فلو أُخذ بالاتّجاه وحده لانقلبت
  /// الأدواتُ عكسَ ما أُريد في آخر كلِّ تمريرة.
  static const _intent = 12.0;

  final _headerKey = GlobalKey();
  bool _hidden = false;
  bool _byUser = false;
  double _travel = 0;

  void _set(bool hidden) {
    if (hidden != _hidden && mounted) {
      setState(() => _hidden = hidden);
    }
  }

  /// الشريطُ النحيل يعيد الأدوات بلمسة، فلا يُخشى أن تقصر القائمةُ عن التمرير بعد الطيّ (تقريرٌ من صفحةٍ واحدة).
  bool _canHide(ScrollMetrics metrics) =>
      widget.collapsed != null ||
      metrics.maxScrollExtent > (_headerKey.currentContext?.size?.height ?? 0) + _slack;

  bool _onScroll(ScrollNotification notification) {
    final metrics = notification.metrics;

    if (metrics.axis != Axis.vertical) {
      return false;
    }

    if (notification is UserScrollNotification) {
      _byUser = notification.direction != ScrollDirection.idle;
      _travel = 0;
    } else if (_byUser) {
      // والشدُّ فوق رأس قائمةٍ لا تُمرَّر (صفحةٌ وسعتها الشاشةُ بعد الطيّ) قصدٌ كالتمرير.
      final delta = switch (notification) {
        ScrollUpdateNotification(:final scrollDelta?) when !metrics.outOfRange => scrollDelta,
        OverscrollNotification(:final overscroll) => overscroll,
        _ => 0.0,
      };

      if (delta != 0) {
        _travel = delta.sign == _travel.sign ? _travel + delta : delta;
      }

      if (_travel <= -_intent) {
        _set(false);
      } else if (_travel >= _intent && _canHide(metrics)) {
        _set(true);
      }
    }

    return false;
  }

  /// قصُرت القائمةُ وهي مطويّة (مرشّحٌ أو مزامنة) فلم يبقَ ما يُمرَّر: تعود الأدوات.
  bool _onMetrics(ScrollMetricsNotification notification) {
    if (_hidden && widget.collapsed == null && notification.metrics.axis == Axis.vertical && notification.metrics.maxScrollExtent <= 0) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _set(false));
    }

    return false;
  }

  @override
  Widget build(BuildContext context) {
    final duration = MediaQuery.disableAnimationsOf(context) ? Duration.zero : const Duration(milliseconds: 200);

    Widget fold({required bool shown, required Widget child}) => ClipRect(
          child: AnimatedAlign(
            duration: duration,
            curve: Curves.easeOut,
            alignment: Alignment.bottomCenter,
            heightFactor: shown ? 1 : 0,
            child: ExcludeFocus(
              excluding: !shown,
              child: ExcludeSemantics(excluding: !shown, child: child),
            ),
          ),
        );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        fold(shown: !_hidden, child: KeyedSubtree(key: _headerKey, child: widget.header)),
        if (widget.collapsed case final builder?)
          fold(shown: _hidden, child: builder(context, () => _set(false))),
        const Divider(height: 1),
        Expanded(
          child: NotificationListener<ScrollMetricsNotification>(
            onNotification: _onMetrics,
            child: NotificationListener<ScrollNotification>(onNotification: _onScroll, child: widget.child),
          ),
        ),
      ],
    );
  }
}
