import 'dart:math';

import 'package:drift/drift.dart';
import 'package:flutter/widgets.dart';
import 'package:mousqe_core/mousqe_core.dart';

import 'app_scope.dart';

/// يبني اعتمادياتِ حسابٍ بعينه — `null` للحساب الأوّل ([SavedAccount.namespace]).
typedef DependenciesBuilder = Future<NuzulDependencies> Function(String? namespace);

/// يمحو ما تركه حسابٌ أُزيل على الجهاز: توكنَه ومعرّفَ جهازه وملفَّ مخزنه.
typedef AccountForgetter = Future<void> Function(String? namespace);

/// الحساباتُ المحفوظة على الهاتف والتبديلُ بينها بلا خروج — 🔄 1.2.0.
///
/// **لكلّ حسابٍ اعتمادياتُه كاملة**: مخزنُ drift في ملفّه، وتوكنُه ومعرّفُ جهازه تحت مفتاحه، وجلستُه
/// ومزامنتُه. فالتبديلُ إغلاقُ هذه وفتحُ تلك — لا مسحٌ ولا دخولٌ جديد: طابورُ أستاذٍ لم يُزامَن يبقى في
/// ملفّه حتى يعود إليه، ولقطاتُ وليّ الأمر تبقى لتُفتح بلا شبكة.
///
/// والحسابُ يُحفظ في القائمة حين تبلغ جلستُه `ready`، ويُزال منها حين يخرج صاحبُه أو يُقفل الحساب
/// فيُمحى أثرُه من الجهاز. 🔄 1.3.0 — أمّا انتهاءُ الجلسة (`401`) فيُبقيه ومخزنَه وطابورَه، معلَّماً
/// [SavedAccount.needsSignIn]، حتى يدخل صاحبُه ثانيةً أو يُزيله بيده ([removeCurrent]).
class AccountSwitcher extends ChangeNotifier {
  AccountSwitcher({
    required this.registry,
    required DependenciesBuilder build,
    required AccountForgetter forget,
  })  : _build = build,
        _forget = forget;

  final AccountRegistry registry;
  final DependenciesBuilder _build;
  final AccountForgetter _forget;

  late NuzulDependencies _current;
  late String _currentId;
  String? _returnTo;
  bool _busy = false;

  NuzulDependencies get current => _current;

  String get currentId => _currentId;

  /// الحساباتُ المحفوظة، الأحدثُ استعمالاً أوّلاً.
  List<SavedAccount> get accounts => registry.accounts;

  /// المحفوظةُ سوى العامل — ما يُعرض للتبديل إليه.
  List<SavedAccount> get others => [
        for (final account in registry.accounts)
          if (account.id != _currentId) account,
      ];

  /// شاشةُ الدخول مفتوحةٌ لإضافة حسابٍ والحسابُ السابق محفوظ — فيُعرض «رجوع».
  bool get adding => _returnTo != null;

  /// يفتح على الحساب العامل كما حُفظ، أو على الأوّل في تثبيتٍ من قبل 1.2.0.
  Future<void> start() async {
    await registry.load();
    await _open(registry.activeId);
  }

  /// يبدّل إلى حسابٍ محفوظ: يُغلق مخزنَ هذا ويفتح مخزنَ ذاك على حاله.
  Future<void> switchTo(String id) async {
    if (id == _currentId || _busy) {
      return;
    }

    _busy = true;
    try {
      _returnTo = null;
      await registry.select(id);
      await _replace(id);
    } finally {
      _busy = false;
    }
  }

  /// يفتح شاشةَ الدخول لحسابٍ جديد، ويبقى الحالي محفوظاً يُرجع إليه بـ[cancelAdding].
  Future<void> addAccount() async {
    if (_busy) {
      return;
    }

    _busy = true;
    try {
      final returnTo = registry.byId(_currentId) == null ? null : _currentId;
      await _replace(_newId());
      _returnTo = returnTo;
      notifyListeners();
    } finally {
      _busy = false;
    }
  }

  /// الحسابُ العامل محفوظٌ وانتهت جلستُه — شاشةُ الدخول تعرض اسمَه وزرَّ إزالته.
  SavedAccount? get expired {
    final saved = registry.byId(_currentId);

    return saved != null && saved.needsSignIn ? saved : null;
  }

  /// عملياتُ الحساب العامل التي لم تصل الخادم — تُذكر قبل إزالته لأنها تُمحى معه.
  Future<int> pendingOperations() => _current.teacher.db.pendingOperations.count().getSingle();

  /// يُزيل الحسابَ العامل من الجهاز بيد صاحبه — حسابٌ انتهت جلستُه ونُسيت كلمةُ مروره مثلاً — فيُمحى
  /// مخزنُه وتوكنُه، ويُفتح أحدثُ ما بقي أو دخولٌ جديد.
  Future<void> removeCurrent() async {
    if (_busy) {
      return;
    }

    _busy = true;
    try {
      _returnTo = null;
      await registry.remove(_currentId);
      final next = registry.accounts.firstOrNull;
      if (next != null) {
        await registry.select(next.id);
        await _replace(next.id);
      } else {
        await _replace(_newId());
      }
    } finally {
      _busy = false;
    }
  }

  /// العدولُ عن إضافة حساب: رجوعٌ إلى ما كان عاملاً قبلها.
  Future<void> cancelAdding() async {
    final back = _returnTo ?? registry.accounts.firstOrNull?.id;
    if (back != null) {
      await switchTo(back);
    }
  }

  Future<void> _replace(String id) async {
    final previous = _current;
    final previousId = _currentId;
    previous.session.removeListener(_onSession);
    previous.stopSync();

    await _open(id);

    // المخزنُ السابق يُغلق بعد أن تُهدم شاشاتُه — إطارٌ واحد، فلا يقرأ مُستمعٌ من مخزنٍ مغلق.
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      await previous.close();
      if (registry.byId(previousId) == null) {
        await _forget(_namespaceOf(previousId));
      }
    });
    WidgetsBinding.instance.scheduleFrame();
  }

  Future<void> _open(String id) async {
    _currentId = id;
    _current = await _build(_namespaceOf(id));
    _current.session.addListener(_onSession);
    notifyListeners();
  }

  void _onSession() {
    final session = _current.session;

    switch (session.stage) {
      case SessionStage.ready:
        _remember(session);
      case SessionStage.signedOut:
        _leave(session);
      case SessionStage.starting:
        break;
    }
  }

  Future<void> _remember(SessionController session) async {
    final id = _currentId;
    final duplicate = registry.duplicateOf(id, session.username, session.app);

    // الحسابُ نفسُه بالصفة نفسها أُضيف مرّةً ثانية: يُفتح المحفوظُ ويُترك الجديد — فلا يكون له مخزنان.
    // وبصفةٍ أخرى (أستاذٌ ومشرف) حسابٌ ثانٍ يُحفظ بجانبه.
    if (duplicate != null && registry.byId(id) == null) {
      await session.signOut();
      await switchTo(duplicate.id);
      return;
    }

    final snapshot = session.snapshot;
    final saved = registry.byId(id);
    final account = (saved ?? SavedAccount(id: id, name: '')).copyWith(
      name: snapshot?.userName,
      username: session.username,
      surface: session.app,
      institute: snapshot?.institute.name,
      needsSignIn: false,
    );

    if (saved == null ||
        saved.name != account.name ||
        saved.surface != account.surface ||
        saved.institute != account.institute ||
        saved.username != account.username ||
        saved.needsSignIn ||
        registry.activeId != id) {
      _returnTo = null;
      await registry.activate(account);
      notifyListeners();
    }
  }

  Future<void> _leave(SessionController session) async {
    final id = _currentId;
    final saved = registry.byId(id);
    if (saved == null) {
      return;
    }

    // جلسةٌ انتهت (`401`) أو حسابٌ أقلع بلا توكن: يبقى محفوظاً ومخزنُه وطابورُه، فيدخل صاحبُه
    // ثانيةً وتُكمل كتاباتُه طريقَها. الإزالةُ للخروج المتعمَّد والقفل وحدهما.
    final exit = session.lastExit;
    if (exit != SessionExit.signedOut && exit != SessionExit.locked) {
      if (!saved.needsSignIn) {
        await registry.update(saved.copyWith(needsSignIn: true));
      }
      notifyListeners();
      return;
    }

    await registry.remove(id);

    // خروجٌ بيد صاحبه وعلى الجهاز حسابٌ آخر: يُفتح الأحدث. والحسابُ الذي أُقفل يبقى على شاشة الدخول
    // برسالته، وتحتها الحساباتُ الباقية.
    final next = registry.accounts.firstOrNull;
    if (session.notice == null && next != null) {
      await switchTo(next.id);
    } else {
      notifyListeners();
    }
  }

  static String? _namespaceOf(String id) => id == SavedAccount.primaryId ? null : id;

  static String _newId() {
    final random = Random.secure();

    return List.generate(10, (_) => 'abcdefghijklmnopqrstuvwxyz0123456789'[random.nextInt(36)]).join();
  }
}

/// يوصل [AccountSwitcher] إلى الشاشات — «المزيد» وشاشةُ الدخول. وغيابُه (الاختبارات) يُخفي التبديل.
class AccountsScope extends InheritedNotifier<AccountSwitcher> {
  const AccountsScope({super.key, required AccountSwitcher switcher, required super.child}) : super(notifier: switcher);

  static AccountSwitcher? maybeOf(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<AccountsScope>()?.notifier;
}
