import 'dart:io';

import 'package:flutter/services.dart';

/// خطوطُ الهوية من ملفّاتها — بخطّ الاختبار (مربّعات Ahem) لا يُقاس عرضُ نصٍّ
/// عربيّ على هاتف، ولا تُقرأ لقطة.
Future<void> loadBrandFonts() async {
  const root = '../../packages/nuzul_ui/fonts';
  const families = {
    'ReemKufi': ['Regular', 'SemiBold', 'Bold'],
    'IBMPlexSansArabic': ['Regular', 'Medium', 'SemiBold', 'Bold'],
    'Amiri': ['Regular'],
  };

  for (final MapEntry(key: family, value: weights) in families.entries) {
    final loader = FontLoader('packages/nuzul_ui/$family');

    for (final weight in weights) {
      final bytes = File('$root/$family-$weight.ttf').readAsBytesSync();
      loader.addFont(Future.value(ByteData.sublistView(bytes)));
    }

    await loader.load();
  }
}
