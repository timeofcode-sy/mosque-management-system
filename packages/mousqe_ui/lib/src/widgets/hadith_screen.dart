import 'package:flutter/material.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

/// روايةٌ من روايات الحديث بلفظها وتخريجها.
class HadithNarration {
  const HadithNarration({
    required this.collection,
    required this.text,
    required this.takhrij,
  });

  /// «صحيح البخاري».
  final String collection;

  /// اللفظُ مشكولاً كما في المصدر.
  final String text;

  /// الكتابُ والبابُ والرقم.
  final String takhrij;
}

/// 🔄 1.1.0 — الحديثُ الذي أُخذ منه اسمُ «نزلاً» بروايتيه في الصحيحين وتخريجهما، وغريبُه.
///
/// ⚠️ **محتوىً شرعيّ يراجعه صاحبُ المشروع قبل النشر**، ولا يُضاف إليه تخريجٌ لم يُتحقَّق منه. والرقمان على
/// ترقيم «صحيح البخاري» المشهور (فتح الباري) و«صحيح مسلم» بترقيم محمد فؤاد عبد الباقي.
abstract final class BrandHadithSources {
  static const companion = 'عن أبي هريرة رضي الله عنه، عن النبي ﷺ قال:';

  static const narrations = [
    HadithNarration(
      collection: 'صحيح البخاري',
      text: 'مَنْ غَدَا إِلَى المَسْجِدِ وَرَاحَ، أَعَدَّ اللَّهُ لَهُ نُزُلَهُ مِنَ الجَنَّةِ كُلَّمَا غَدَا أَوْ رَاحَ',
      takhrij: 'كتاب الأذان، باب فضل من غدا إلى المسجد ومن راح — رقم 662',
    ),
    HadithNarration(
      collection: 'صحيح مسلم',
      text: 'مَنْ غَدَا إِلَى الْمَسْجِدِ أَوْ رَاحَ، أَعَدَّ اللهُ لَهُ فِي الْجَنَّةِ نُزُلًا كُلَّمَا غَدَا أَوْ رَاحَ',
      takhrij: 'كتاب المساجد ومواضع الصلاة، باب المشي إلى الصلاة تُمحى به الخطايا وتُرفع به الدرجات — رقم 669',
    ),
  ];

  /// غريبُ الحديث: الكلمةُ ومعناها.
  static const glossary = [
    ('غَدَا', 'ذهب أوّلَ النهار، من الفجر إلى الضحى.'),
    ('رَاحَ', 'ذهب آخرَ النهار، من بعد الزوال.'),
    ('النُّزُل', 'ما يُهيَّأ للضيف عند نزوله من القِرى والكرامة.'),
  ];

  static const meaning =
      'كلُّ ذهابٍ إلى المسجد — في أوّل النهار أو آخره — يُعَدّ لصاحبه به في الجنة نُزُلٌ، ضيافةً وكرامة؛ '
      'فكلّما تكرّر الذهابُ تكرّر النُّزُل. ومن هذا اللفظ سُمّي النظامُ «نزلاً»: كلُّ غدوةٍ وروحةٍ إلى حلقة المسجد '
      'نُزُلٌ يُعَدّ.';
}

/// صفحةُ الحديث — تُفتح من بطاقته في رأس الرئيسية. بهوية نزلاً: رأسٌ بنقش الليل وعلامتِه، والمتنُ بخط Amiri،
/// والرواياتُ بطاقاتٌ بالنحاس.
class HadithScreen extends StatelessWidget {
  const HadithScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Scaffold(
      appBar: AppBar(title: const Text('حديث نُزُلاً')),
      body: ListView(
        children: [
          NzPattern(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(NzSpace.s5, NzSpace.s6, NzSpace.s5, NzSpace.s6),
              child: Column(
                spacing: NzSpace.s4,
                children: [
                  const NzMark(height: 56, ribbons: NzBrand.bronze, lights: NzBrand.star, semanticLabel: null),
                  Text(
                    BrandHadithSources.companion,
                    textAlign: TextAlign.center,
                    style: NzType.label.copyWith(color: NzBrand.bronze),
                  ),
                  Text(
                    BrandHadithSources.narrations.first.text,
                    textAlign: TextAlign.center,
                    style: NzType.hadith.copyWith(color: NzBrand.star, fontSize: 24, height: 2),
                  ),
                  Text('متفقٌ عليه', style: NzType.label.copyWith(color: NzBrand.bronze)),
                ],
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(NzSpace.s4),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: NzSpace.s4,
              children: [
                _Heading('الروايات والتخريج', color: c.ink),
                for (final narration in BrandHadithSources.narrations) _NarrationCard(narration: narration),
                _Heading('غريب الحديث', color: c.ink),
                Card(
                  margin: EdgeInsets.zero,
                  child: Padding(
                    padding: const EdgeInsets.all(NzSpace.s4),
                    child: Column(
                      spacing: NzSpace.s3,
                      children: [
                        for (final (word, sense) in BrandHadithSources.glossary)
                          Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            spacing: NzSpace.s3,
                            children: [
                              SizedBox(
                                width: 72,
                                child: Text(word, style: NzType.hadith.copyWith(fontSize: 18, color: c.bronzeInk)),
                              ),
                              Expanded(child: Text(sense, style: NzType.body.copyWith(color: c.ink))),
                            ],
                          ),
                      ],
                    ),
                  ),
                ),
                _Heading('المعنى، ومنه الاسم', color: c.ink),
                Text(BrandHadithSources.meaning, style: NzType.body.copyWith(color: c.ink, height: 1.9)),
                const SizedBox(height: NzSpace.s4),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _Heading extends StatelessWidget {
  const _Heading(this.text, {required this.color});

  final String text;
  final Color color;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(top: NzSpace.s2),
        child: Text(text, style: NzType.display3.copyWith(fontSize: 20, color: color)),
      );
}

class _NarrationCard extends StatelessWidget {
  const _NarrationCard({required this.narration});

  final HadithNarration narration;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    // حدٌّ موحَّد بزاويةٍ مدوّرة، وشريطُ النحاس على جهة البداية قطعةٌ مستقلّة: Flutter لا يرسم حدوداً مختلفةَ
    // الألوان بزوايا مدوّرة.
    return Container(
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        color: c.surfaceRaised,
        border: Border.all(color: c.line),
        borderRadius: BorderRadius.circular(NzRadius.sm),
      ),
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Container(width: 3, color: c.bronzeInk),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.all(NzSpace.s4),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: NzSpace.s3,
                  children: [
                    NzTag(narration.collection, bronze: true),
                    Text(narration.text, style: NzType.hadith.copyWith(color: c.ink, fontSize: 20, height: 2)),
                    Text(narration.takhrij, style: NzType.caption.copyWith(color: c.inkMuted)),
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
