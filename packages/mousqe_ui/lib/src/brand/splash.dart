import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

import '../widgets/home_hadith.dart';
import 'brand.dart';

/// شاشةُ البدء: العلامةُ وسطَ الأرضية الخضراء، بنفس لونِ شاشة أندرويد الأصلية
/// ومقاسِها (128dp) — فتنتقل هذه من تلك دون أن يلحظ المستخدمُ أنهما شاشتان.
class BrandSplash extends StatelessWidget {
  const BrandSplash({
    super.key,
    this.caption,
    this.onLogoTap,
    this.showHadith = true,
  });

  /// اسمُ التطبيق أسفلَ الشاشة — «تطبيق الأستاذ»، «إدارة المعهد».
  final String? caption;

  /// نقرةٌ على الشعار — لا يعرف هذا الودجت لماذا؛ [SplashGate] يعدّها.
  final VoidCallback? onLogoTap;

  /// الحديثُ الذي سُمّي منه النظام تحت العلامة.
  final bool showHadith;

  @override
  Widget build(BuildContext context) {
    final caption = this.caption;

    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Material(
        color: Brand.ground,
        child: Semantics(
          label: Brand.name,
          child: Stack(
            children: [
              Center(
                // `opaque` لأن العلامةَ شفافةُ الأطراف: النقرةُ على فراغٍ بين
                // الهلال والنجمة تُحسب نقرةً على الشعار.
                child: GestureDetector(
                  behavior: HitTestBehavior.opaque,
                  onTap: onLogoTap,
                  // تُرسم أمام العين كما في فيديو البدء في الهوية، بلا صوت.
                  child: const BrandGlyph(height: 128, animated: true),
                ),
              ),
              // العلامةُ تبقى في مكان شاشة أندرويد الأصلية تماماً، والحديثُ في النصف السفليّ
              // تحتها لا يخرج منه: يبدأ تحت العلامة ويُصغَّر إن لم يتّسع له ما بينها وبين
              // اسم التطبيق — فلا يعلو الشعارَ مهما كبر خطُّ الجهاز أو ضاقت شاشتُه.
              Positioned.fill(
                child: Column(
                  children: [
                    const Spacer(),
                    Expanded(
                      child: SafeArea(
                        top: false,
                        child: Column(
                          children: [
                            // نصفُ العلامة (128) ومسافةٌ بعدها.
                            const SizedBox(height: 64 + NzSpace.s6),
                            Expanded(
                              child: showHadith
                                  ? const _SplashHadith()
                                  : const SizedBox.shrink(),
                            ),
                            if (caption != null) ...[
                              const SizedBox(height: NzSpace.s4),
                              Text(
                                caption,
                                style: Theme.of(context).textTheme.titleSmall
                                    ?.copyWith(color: Brand.ribbon),
                              ),
                            ],
                            const SizedBox(height: 16),
                            const SizedBox.square(
                              dimension: 20,
                              child: CircularProgressIndicator(
                                strokeWidth: 2,
                                color: Brand.ribbon,
                              ),
                            ),
                            const SizedBox(height: 48),
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// الحديثُ على شاشة البدء: يظهر كلمةً بعد كلمة بعد لحظةٍ من العلامة، ثم مصدرُه — بلا إطار،
/// فالأرضيةُ أرضيتُه. ينتهي قبل [SplashGate.minimum] فيُقرأ كاملاً.
class _SplashHadith extends StatelessWidget {
  const _SplashHadith();

  static const _delay = Duration(milliseconds: 250);
  static const _step = Duration(milliseconds: 130);

  @override
  Widget build(BuildContext context) {
    final words = BrandHadith.text.split(' ').length;

    // خطُّ الجهاز يُحترم إلى حدّ، وما زاد عن المكان يُصغَّر كلُّه معاً (FittedBox)
    // بعد أن يلتفّ على العرض الحقيقيّ — فلا يُقصّ ولا يعلو العلامة.
    return MediaQuery.withClampedTextScaling(
      maxScaleFactor: 1.3,
      child: LayoutBuilder(
        builder: (context, constraints) => FittedBox(
          fit: BoxFit.scaleDown,
          alignment: Alignment.topCenter,
          child: SizedBox(
            width: constraints.maxWidth.clamp(0.0, 420 + 2 * NzSpace.s6),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: NzSpace.s6),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  NzRevealText(
                    BrandHadith.text,
                    textAlign: TextAlign.center,
                    delay: _delay,
                    step: _step,
                    style: NzType.hadith.copyWith(
                      color: NzBrand.star,
                      fontSize: 20,
                      height: 1.8,
                    ),
                  ),
                  const SizedBox(height: NzSpace.s2),
                  NzRevealText(
                    BrandHadith.source,
                    delay: _delay + _step * words,
                    step: Duration.zero,
                    style: NzType.label.copyWith(color: Brand.ribbon),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// يُبقي [BrandSplash] ظاهرةً حتى يجتمع أمران: أن يجهز التطبيق ([ready])، وأن
/// تمضي [minimum] — ثم يتلاشى إلى [child].
///
/// ثلاثُ نقراتٍ متتابعةٍ على الشعار تفتح [onServerChoice] — اختيارُ الخادم
/// (الرئيسي أو المحلّي). مخفيّةٌ عمداً: لا يحتاجها المستخدمُ العاديّ، ولا يصحّ
/// أن يمرّ بها بالخطأ فيبدّل خادمَه.
///
/// الحدُّ الأدنى لأن استعادة الجلسة من المخزن المحلي تتمّ في جزءٍ من الثانية،
/// فبدونه تومض الشاشةُ ولا تُرى. وهو ثانيتان لا ثانية: الحديثُ تحت العلامة يحتاج وقتاً ليُقرأ.
class SplashGate extends StatefulWidget {
  const SplashGate({
    super.key,
    required this.ready,
    required this.child,
    this.caption,
    // يكفي لترتسم العلامةُ كلُّها (NzAnimatedMark: 2.4 ثانية) ثم تُرى لحظةً كاملة.
    this.minimum = const Duration(milliseconds: 2900),
    this.onServerChoice,
  });

  final bool ready;
  final Widget child;
  final String? caption;
  final Duration minimum;

  /// تُستدعى بعد ثلاث نقراتٍ على الشعار، وتبقى الشاشةُ قائمةً حتى تنتهي — فلا
  /// تُسحب من تحت النافذة إن جهزت الجلسةُ وهي مفتوحة. `null` يعطّل الإيماءة.
  final Future<void> Function(BuildContext context)? onServerChoice;

  /// نقراتٌ أبعدُ من هذه عن سابقتها لا تُحسب معها.
  static const Duration tapWindow = Duration(milliseconds: 1500);
  static const int tapsNeeded = 3;

  @override
  State<SplashGate> createState() => _SplashGateState();
}

class _SplashGateState extends State<SplashGate> {
  late final Timer _timer;
  Timer? _tapTimer;
  bool _elapsed = false;
  int _taps = 0;
  bool _choosing = false;

  @override
  void initState() {
    super.initState();
    _timer = Timer(widget.minimum, () => setState(() => _elapsed = true));
  }

  @override
  void dispose() {
    _timer.cancel();
    _tapTimer?.cancel();
    super.dispose();
  }

  /// أولُ نقرةٍ تُمسك الشاشةَ: الحدُّ الأدنى ثانيةٌ واحدة، وثلاثُ نقراتٍ تحتاج
  /// أكثر منها لمن لا يعرفها — فبدون الإمساك تُسحب الشاشةُ من تحت إصبعه.
  void _onLogoTap() {
    _tapTimer?.cancel();
    _taps++;

    if (_taps >= SplashGate.tapsNeeded) {
      _taps = 0;
      _choose();
      return;
    }

    // إعادةُ التوقيت عند كل نقرة تجعل النافذةَ «بين نقرتين» لا «منذ الأولى»،
    // ثم يعيد انقضاؤها تقييمَ الشاشة لتنسحب إن كانت الجلسةُ جاهزة.
    _tapTimer = Timer(SplashGate.tapWindow, () {
      setState(() => _taps = 0);
    });
    setState(() {});
  }

  Future<void> _choose() async {
    final choose = widget.onServerChoice;

    if (choose == null) {
      return;
    }

    setState(() => _choosing = true);

    try {
      await choose(context);
    } finally {
      if (mounted) {
        setState(() => _choosing = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final holding = _taps > 0 || _choosing;
    final showSplash = !(widget.ready && _elapsed) || holding;

    return AnimatedSwitcher(
      duration: const Duration(milliseconds: 350),
      child: showSplash
          ? BrandSplash(
              key: const ValueKey('splash'),
              caption: widget.caption,
              onLogoTap: widget.onServerChoice == null ? null : _onLogoTap,
            )
          : KeyedSubtree(key: const ValueKey('app'), child: widget.child),
    );
  }
}
