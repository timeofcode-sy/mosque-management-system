import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import 'firebase_options.dart';
import 'src/push/foreground_push.dart';
import 'src/app.dart';
import 'src/config.dart';
import 'src/di/accounts.dart';
import 'src/di/app_scope.dart';
import 'src/di/windows_migration.dart';
import 'src/window/desktop_window.dart';

/// داخل تقارير الأعطال: ما يسقط في التطبيق يصل Sentry بنسخته — [CrashReports].
Future<void> main() => CrashReports.run(_start);

Future<void> _start() async {
  WidgetsFlutterBinding.ensureInitialized();

  // الإشعاراتُ (FCM) على أندرويد وحده — 🔄 1.3.0: والتطبيقُ نفسُه على ويندوز بلا إشعارات.
  if (!AppConfig.isDesktop) {
    await _initialiseFirebase();
    listenForForegroundPush();
  }

  // 🔄 1.3.0 — حاسوبٌ كان عليه برنامجُ الإدارة: مخزنُه وجلستُه يصيران الحسابَ الأوّل في التطبيق الواحد.
  if (AppConfig.isDesktop) {
    await migrateAdminDesktopStore();
  }

  // المخزن والتوكن ومعرّف الجهاز تُقرأ قبل أول إطار، فتفتح الشاشةُ الأولى على
  // حالةٍ محسومة بدل أن تومض بين «داخل» و«خارج».
  // 🔄 1.2.0 — والحسابُ العامل من الحسابات المحفوظة، ولكلٍّ مخزنُه؛ والخادمُ واحدٌ لها كلِّها.
  final endpoint = ServerEndpoint(fallbackBaseUrl: AppConfig.startUrl);
  await endpoint.load();
  final registryFile = PreferencesFile('accounts.json');
  final accounts = AccountSwitcher(
    registry: AccountRegistry(read: registryFile.read, write: registryFile.write),
    build: (namespace) => NuzulDependencies.create(namespace: namespace, endpoint: endpoint),
    forget: (namespace) async {
      await TokenStore.forget(namespace);
      await AppDatabase.deleteFile(AppDatabase.fileFor(namespace));
    },
  );
  await accounts.start();

  // ثم النافذة على ويندوز: تُضبط وتُظهَر قبل `runApp` مباشرةً، فلا يرى صاحبُها نافذةً بحجم المحرّك
  // الافتراضي تقفز إلى مقاسها المحفوظ.
  if (AppConfig.isDesktop) {
    await DesktopWindow.restoreAndShow();
  }

  runApp(
    NuzulAccountsApp(
      accounts: accounts,
      appearance: await _appearance(),
      updater: AppConfig.selfUpdates ? await _updater(endpoint, accounts) : null,
    ),
  );
}

/// التحديثُ من داخل التطبيق: APK على الهاتف، ومجلّدُ ويندوز مضغوطاً على الحاسوب يُستبدل به التطبيقُ
/// ويعود وحده. يسأل الخادمَ الآن، فيكون الجوابُ غالباً قد وصل حين تنسحب شاشةُ البدء — وإصدارٌ
/// إلزاميّ يظهر مكانَ التطبيق من أول نظرة.
Future<AppUpdater> _updater(ServerEndpoint endpoint, AccountSwitcher accounts) async {
  final file = PreferencesFile('updates.json');
  final updater = AppUpdater(
    target: AppConfig.updateTarget,
    baseUrl: () => endpoint.baseUrl,
    // معرّفُ التثبيت لا الحساب: التحديثُ يُعدّ لكلّ جهازٍ مرّةً مهما حمل من حسابات.
    deviceUuid: () => TokenStore().deviceUuid(),
    read: file.read,
    write: file.write,
    // قبل أن يُغلق ويندوز التطبيقَ ليستبدله: تتوقّف المزامنة ويُغلق مخزنُ الحساب العامل، فلا يُقطع
    // طلبٌ في منتصفه ولا كتابة.
    beforeRestart: () async => accounts.current.close(),
  );
  await updater.load();
  unawaited(updater.check());

  return updater;
}

/// مظهرُ صاحب الجهاز محفوظاً في ملفٍّ على الجهاز — يُقرأ قبل أول إطار فلا يومض الوضعُ.
Future<AppearanceController> _appearance() async {
  final file = PreferencesFile('appearance.json');
  final appearance = AppearanceController(read: file.read, write: file.write);
  await appearance.load();

  return appearance;
}

/// تهيئةُ Firebase — **ولا تُسقط التطبيق إن فشلت**.
///
/// الإشعارُ ميزةٌ فوق الوظيفة لا شرطٌ لها: جهازٌ بلا Google Play Services، أو
/// بناءٌ بلا `google-services.json` مسجَّلٍ لـ`com.timeofcode.nuzuln`، يعمل كاملاً بلا
/// إشعارات — [SessionController] لا يمرّر توكناً حينئذ
/// ([PHASE-7-STAGES.MD §0.2](../../../docs/phases/PHASE-7-STAGES.MD)).
Future<void> _initialiseFirebase() async {
  try {
    await Firebase.initializeApp(
      options: DefaultFirebaseOptions.currentPlatform,
    );
  } on Object catch (error, stack) {
    debugPrint('تعذّرت تهيئة Firebase — يعمل التطبيق بلا إشعارات: $error');
    debugPrintStack(stackTrace: stack);
  }
}
