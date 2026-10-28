import 'package:flutter/material.dart';

import '../generated/tokens.dart';
import '../theme.dart';
import 'reveal_text.dart';

/// The hadith or a Quranic passage, in Amiri with full tashkeel, always with its source.
class NzHadithQuote extends StatelessWidget {
  const NzHadithQuote(this.text, {super.key, required this.source, this.night = false, this.reveal = false});

  final String text;
  final String source;

  /// On the brand ground (splash, onboarding, the home screen header).
  final bool night;

  /// The text appears word by word ([NzRevealText]), then the source after it.
  final bool reveal;

  static const _step = Duration(milliseconds: 150);

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final ink = night ? NzBrand.star : c.ink;
    final src = night ? NzBrand.bronze : c.bronzeInk;
    return Container(
      padding: const EdgeInsetsDirectional.fromSTEB(NzSpace.s5, NzSpace.s5, NzSpace.s5, NzSpace.s4),
      decoration: BoxDecoration(
        color: night ? NzBrand.night : c.surfaceRaised,
        border: Border.all(color: night ? NzBrand.nightLine : c.line),
        borderRadius: BorderRadius.circular(NzRadius.md),
      ),
      child: Column(mainAxisSize: MainAxisSize.min, children: [
        if (reveal) ...[
          NzRevealText(text, textAlign: TextAlign.center, style: NzType.hadith.copyWith(color: ink), step: _step),
          const SizedBox(height: NzSpace.s2),
          NzRevealText(
            source,
            style: NzType.label.copyWith(color: src),
            delay: _step * text.split(' ').where((w) => w.isNotEmpty).length,
            step: Duration.zero,
          ),
        ] else ...[
          Text(text, textAlign: TextAlign.center, style: NzType.hadith.copyWith(color: ink)),
          const SizedBox(height: NzSpace.s2),
          Text(source, style: NzType.label.copyWith(color: src)),
        ],
      ]),
    );
  }
}
