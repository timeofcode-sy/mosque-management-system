import 'dart:async';

import 'package:sentry_flutter/sentry_flutter.dart';

/// تقاريرُ الأعطال (Sentry) للتطبيقين — **تعمل بالبناء وحده**.
///
/// عنوانُ المشروع في Sentry (DSN) يُمرَّر عند البناء (`--dart-define=SENTRY_DSN=…`، من
/// `NUZULN_SENTRY_DSN` في [export-apps.ps1](../../../../../scripts/export-apps.ps1) أو من أسرار
/// GitHub في `release-apps.yml`). وبناءٌ بلا عنوان — التطويرُ والاختبارات — لا يرسل شيئاً
/// ولا يهيّئ Sentry أصلاً.
///
/// والإصدارُ يُرفق بكل تقريرٍ وحده: Sentry يقرأ معرّفَ التطبيق ونسختَه ورقمَ بنائه
/// (`com.timeofcode.nuzuln@1.0.1+12`)، وهي التي يكتبها السكربتُ في البناء — فيُعرف في أيّ
/// نسخةٍ ظهر العطل، وهل اختفى بعد تحديثها.
///
/// والخصوصيةُ أولاً (سياسة الخصوصية، «من يطّلع على البيانات»): لا اسمَ مستخدمٍ ولا عنوانَ
/// IP ولا لقطةَ شاشة ولا تتبّعَ أداء — نوعُ الجهاز ونظامُه وإصدارُ التطبيق وموضعُ الخطأ وحدها.
abstract final class CrashReports {
  static const _dsn = String.fromEnvironment('SENTRY_DSN');

  /// `release` أو `beta` — قناةُ البناء، ليُفصل عطلُ البيتا عن عطل الإصدار.
  static const _environment = String.fromEnvironment(
    'SENTRY_ENVIRONMENT',
    defaultValue: 'release',
  );

  static bool get enabled => _dsn.isNotEmpty;

  /// يشغّل التطبيق — داخل Sentry إن كان للبناء عنوانٌ، وكما هو إن لم يكن.
  static Future<void> run(FutureOr<void> Function() app) async {
    if (!enabled) {
      await app();

      return;
    }

    await SentryFlutter.init((options) {
      options
        ..dsn = _dsn
        ..environment = _environment
        ..sendDefaultPii = false
        ..attachScreenshot = false
        ..tracesSampleRate = null;
    }, appRunner: app);
  }
}
