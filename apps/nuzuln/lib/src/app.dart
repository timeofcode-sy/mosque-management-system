import 'push/foreground_push.dart';
import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import 'config.dart';
import 'di/accounts.dart';
import 'di/app_scope.dart';
import 'features/admin/di/app_scope.dart' as admin;
import 'features/admin/shell/desktop_shell.dart';
import 'features/admin/theme.dart';
import 'features/guardian/di/app_scope.dart' as guardian;
import 'features/guardian/screens/guardian_shell.dart';
import 'features/student/di/app_scope.dart' as student;
import 'features/student/screens/student_shell.dart';
import 'features/teacher/di/app_scope.dart' as teacher;
import 'features/teacher/screens/teacher_shell.dart';
import 'screens/login_screen.dart';

/// جذر التطبيق: يبدّل بين شاشة الدخول ورئيسيّةِ السطح الذي حسمه الدخول.
///
/// نطاقاتُ الأسطح الثلاثة تلفّ [MousqeApp] كلَّه لا الرئيسيّةَ وحدها: الشاشاتُ
/// المدفوعة إلى الملّاح تُبنى تحت `MaterialApp` لا تحت `home`، فلو لُفّت الرئيسيّةُ
/// وحدها لَما وجدت شاشةٌ مدفوعةٌ نطاقَها.
/// 🔄 1.2.0 — جذرُ الحسابات: [NuzulApp] للحساب العامل، يُبنى من جديد بمفتاحه عند كلّ تبديل فلا
/// تعبر حالةُ شاشةٍ من حسابٍ إلى حساب.
class NuzulAccountsApp extends StatelessWidget {
  const NuzulAccountsApp({super.key, required this.accounts, this.appearance, this.updater});

  final AccountSwitcher accounts;
  final AppearanceController? appearance;
  final AppUpdater? updater;

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: accounts,
      builder: (context, _) => AccountsScope(
        switcher: accounts,
        child: NuzulApp(
          key: ValueKey(accounts.currentId),
          dependencies: accounts.current,
          appearance: appearance,
          updater: updater,
          // تبديلُ الخادم يمسّ الحسابَ العامل وحده؛ ومع حساباتٍ أخرى محفوظة لخادمٍ آخر يُغلق بابُه.
          serverChoice: accounts.accounts.length <= 1,
        ),
      ),
    );
  }
}

class NuzulApp extends StatefulWidget {
  const NuzulApp({
    super.key,
    required this.dependencies,
    this.appearance,
    this.updater,
    this.serverChoice = true,
  });

  /// يُتاح تبديلُ الخادم من شاشة البدء — ما دام على الجهاز حسابٌ واحد على الأكثر.
  final bool serverChoice;

  final NuzulDependencies dependencies;

  /// الوضعُ وحجمُ الخط كما اختارهما صاحبُ الجهاز — `null` في الاختبارات.
  final AppearanceController? appearance;

  /// التحديثُ من داخل التطبيق — `null` في الاختبارات.
  final AppUpdater? updater;

  @override
  State<NuzulApp> createState() => _NuzulAppState();
}

class _NuzulAppState extends State<NuzulApp> {
  final _navigator = GlobalKey<NavigatorState>();

  SessionController get _session => widget.dependencies.session;

  @override
  void initState() {
    super.initState();
    _session.addListener(_onSessionChanged);
    _session.restore();
  }

  @override
  void dispose() {
    _session.removeListener(_onSessionChanged);
    super.dispose();
  }

  /// دورةُ المزامنة للأستاذ وللإدارة (🔄 1.3.0) وحدهما: وليُّ الأمر والطالب خارجَ `sync/pull` كلِّه،
  /// يقرآن عند فتح كل شاشة ([CHECKPOINT-PHASE-7.1.MD §2](../../../../docs/checkpoints/CHECKPOINT-PHASE-7.1.MD)).
  /// والعاملةُ دورةُ صفة الحساب وحدها.
  void _onSessionChanged() {
    final deps = widget.dependencies;
    final ready = _session.stage == SessionStage.ready;

    // 🔄 1.3.0 — جلسةٌ انتهت (خروجٌ أو `401` أو قفل) وفوق الرئيسية ورقةٌ أو حوارٌ أو شاشةٌ من سطحها: يُغلق
    // كلُّه، فلا تبقى ورقةُ المزامنة مثلاً فوق شاشة الدخول.
    if (!ready) {
      _navigator.currentState?.popUntil((route) => route.isFirst);
    }

    if (ready && _session.app == Surface.teacher) {
      deps.teacher.sync.start();
    } else {
      deps.teacher.sync.stop();
    }

    if (ready && _session.app == Surface.admin) {
      deps.admin.sync.start();

      // قائمةُ المعاهد تُجلب مرّةً عند الجهوز لا في كل بناء: بها وحدها يُعرف هل يظهر المبدّل أصلاً،
      // وهي طلبُ شبكةٍ لا يصحّ أن يتكرّر مع كل إطار.
      if (deps.admin.institutes.options.isEmpty) {
        deps.admin.institutes.load();
      }
    } else {
      deps.admin.sync.stop();
      deps.admin.institutes.clear();
    }

    setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    final deps = widget.dependencies;
    // ثيمُ الإدارة (الزرُّ العائم وهامشُ الحوار على الهاتف) لصفتها وحدها، عند `MousqeApp` لا حول هيكلها:
    // الحواراتُ والشاشاتُ المدفوعة تُبنى تحت `MaterialApp`.
    final ThemeData Function(ThemeData) themed = _session.app == Surface.admin ? adaptTheme : (theme) => theme;

    final app = MousqeApp(
      navigatorKey: _navigator,
      scaffoldMessengerKey: appMessenger,
      title: AppConfig.launcherName,
      theme: themed(MousqeTheme.light()),
      darkTheme: themed(MousqeTheme.dark()),
      appearance: widget.appearance,
      home: SplashGate(
        ready: _session.stage != SessionStage.starting,
        caption: AppConfig.label,
        onServerChoice: AppConfig.serverChoice && widget.serverChoice
            ? (context) => showServerChoiceDialog(context, _serverChoice)
            : null,
        // التحديثُ يحرس الدخولَ أيضاً: إصدارٌ إلزاميّ لا ينتظر حساباً.
        child: UpdateGate(
          child: switch (_session.stage) {
            // تحت شاشة البدء لا يُبنى شيء: تغطّيه حتى تُحسم الجلسة.
            SessionStage.starting => const SizedBox.shrink(),
            SessionStage.signedOut => const LoginScreen(),
            SessionStage.ready => _home(_session.app),
          },
        ),
      ),
    );
    final updater = widget.updater;
    final institute = _session.snapshot?.institute;
    // هاتفُ المعهد وبريدُه في «حول التطبيق» — من لقطة الجلسة؛ وقبل الدخول لا معهد.
    final contacted = InstituteContactScope(
      contact: institute == null
          ? null
          : InstituteContact(name: institute.name, phone: institute.phone, email: institute.email),
      // صورُ الطلاب تُخدَم من أصل الخادم الذي يعمل عليه الجهاز، فيُحلّ رابطُها من العنوان الحالي —
      // وتُقرأ من نسختها على الجهاز أولاً، فتظهر بلا شبكة.
      child: MediaScope(resolve: deps.endpoint.mediaUrl, load: deps.media.read, child: app),
    );

    return NuzulScope(
      dependencies: deps,
      child: teacher.AppScope(
        dependencies: deps.teacher,
        child: guardian.AppScope(
          dependencies: deps.guardian,
          child: student.AppScope(
            dependencies: deps.student,
            child: admin.AppScope(
              dependencies: deps.admin,
              child: updater == null
                  ? contacted
                  : AppUpdateScope(
                      updater: updater,
                      appName: AppConfig.launcherName,
                      child: contacted,
                    ),
            ),
          ),
        ),
      ),
    );
  }

  /// `KeyedSubtree` بالسطح: خروجُ الأب ودخولُ الابن على الهاتف نفسه لا يُبقي
  /// حالةَ شاشةٍ من سطحٍ إلى سطح.
  Widget _home(String? surface) => KeyedSubtree(
        key: ValueKey(surface),
        child: switch (surface) {
          // هيكلُ الإدارة نفسُه على الحاسوب والهاتف: قائمةٌ جانبية، ودون 600px شريطٌ سفلي و«المزيد».
          Surface.admin => const DesktopShell(),
          Surface.teacher => const TeacherShell(),
          Surface.guardian => const GuardianShell(),
          Surface.student => const StudentShell(),
          // الجلسةُ لا تبلغ `ready` بلا سطح؛ فرعٌ للمحلّل لا للمستخدم.
          _ => const LoginScreen(),
        },
      );

  /// ثلاثُ نقراتٍ على شعار شاشة البدء: الخادمُ الرئيسي أو خادمٌ محلّي.
  ServerChoice get _serverChoice {
    final endpoint = widget.dependencies.endpoint;

    return ServerChoice(
      primaryHost: ServerEndpoint.primaryHost,
      usesPrimary: endpoint.usesPrimary,
      localAddress: endpoint.localAddress,
      warning: _session.stage == SessionStage.ready
          ? 'تبديلُ الخادم يُخرجك من حسابك ويمسح بياناتِ هذا الجهاز المحلية.'
          : null,
      validateLocal: ServerEndpoint.validateLocal,
      check: (primary, local) => endpoint.probe(primary: primary, local: local),
      apply: (primary, local) => endpoint.choose(
        primary: primary,
        local: local,
        session: _session,
      ),
    );
  }
}
