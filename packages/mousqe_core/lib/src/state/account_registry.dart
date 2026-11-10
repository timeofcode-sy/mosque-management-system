import 'dart:convert';

/// حسابٌ محفوظٌ على الجهاز — ما يلزم لعرضه في قائمة التبديل وفتحه بلا دخولٍ جديد.
///
/// التوكنُ ليس هنا: في المخزن الآمن تحت [namespace] ([TokenStore]). وهذا الملفُّ أسماءٌ تُعرض.
class SavedAccount {
  const SavedAccount({
    required this.id,
    required this.name,
    this.username,
    this.surface,
    this.institute,
    this.needsSignIn = false,
  });

  factory SavedAccount.fromJson(Map<String, dynamic> json) => SavedAccount(
        id: json['id'] as String,
        name: json['name'] as String? ?? '',
        username: json['username'] as String?,
        surface: json['surface'] as String?,
        institute: json['institute'] as String?,
        needsSignIn: json['needs_sign_in'] as bool? ?? false,
      );

  /// معرّفُ الحساب الأوّل: يبقى على مفاتيح ما قبل 1.2.0 وملفّها، فيُكمل تثبيتٌ قائمٌ على حسابه.
  static const String primaryId = 'primary';

  final String id;

  /// اسمُ صاحب الحساب كما يردّه `/bootstrap`.
  final String name;

  /// اسمُ الدخول — به يُعرف الحسابُ المضاف مرّتين. و`null` لحسابٍ دخل قبل 1.2.0.
  final String? username;

  /// السطحُ الذي فُتح عليه: `teacher` · `guardian` · `student`.
  final String? surface;

  /// اسمُ المعهد، يُعرض تحت الاسم.
  final String? institute;

  /// 🔄 1.3.0 — انتهت جلستُه (`401`) ومخزنُه وطابورُه باقيان: يُفتح على شاشة الدخول لا على واجهته.
  final bool needsSignIn;

  /// مفتاحُ مخزنه الآمن وملفّه: `null` للأوّل.
  String? get namespace => id == primaryId ? null : id;

  SavedAccount copyWith({String? name, String? username, String? surface, String? institute, bool? needsSignIn}) =>
      SavedAccount(
        id: id,
        name: name ?? this.name,
        username: username ?? this.username,
        surface: surface ?? this.surface,
        institute: institute ?? this.institute,
        needsSignIn: needsSignIn ?? this.needsSignIn,
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'name': name,
        'username': username,
        'surface': surface,
        'institute': institute,
        if (needsSignIn) 'needs_sign_in': true,
      };
}

/// قائمةُ الحسابات المحفوظة على الجهاز والحسابُ العامل منها — 🔄 1.2.0.
///
/// تُقرأ وتُكتب بدالّتين يمرّرهما التطبيق (ملفُّ تفضيلاتٍ على الجهاز)، فتُختبر بلا منصّة. وهي خارج
/// مخزن drift عمداً: لكلّ حسابٍ مخزنُه، والقائمةُ فوقها كلِّها.
class AccountRegistry {
  AccountRegistry({required Future<String?> Function() read, required Future<void> Function(String) write})
      : _read = read,
        _write = write;

  final Future<String?> Function() _read;
  final Future<void> Function(String) _write;

  final List<SavedAccount> _accounts = [];
  String? _activeId;

  /// الحساباتُ بترتيب آخر استعمال، الأحدثُ أوّلاً.
  List<SavedAccount> get accounts => List.unmodifiable(_accounts);

  /// الحسابُ الذي يفتح عليه التطبيق — والأوّلُ حين لا قائمة بعد (تثبيتٌ من قبل 1.2.0).
  String get activeId => _activeId ?? SavedAccount.primaryId;

  SavedAccount? byId(String id) => _accounts.where((account) => account.id == id).firstOrNull;

  /// الحسابُ نفسُه إن كان محفوظاً بغير هذا المعرّف — يُعرف باسم الدخول **وصفته** (🔄 1.3.0): أستاذٌ
  /// ومشرفٌ باسم دخولٍ واحد حسابان على الجهاز، لكلٍّ مخزنُه وطابورُه، ويُبدَّل بينهما بلا كلمة مرور.
  SavedAccount? duplicateOf(String id, String? username, [String? surface]) {
    if (username == null || username.isEmpty) {
      return null;
    }

    return _accounts
        .where((account) =>
            account.id != id &&
            account.username?.toLowerCase() == username.toLowerCase() &&
            (surface == null || account.surface == null || account.surface == surface))
        .firstOrNull;
  }

  /// صفاتُ اسم الدخول المحفوظة على الجهاز — فيُقترح عند إضافته ثانيةً ما لم يُحفظ منها.
  Set<String> surfacesOf(String username) => {
        for (final account in _accounts)
          if (account.username?.toLowerCase() == username.trim().toLowerCase() && account.surface != null)
            account.surface!,
      };

  Future<void> load() async {
    _accounts.clear();
    _activeId = null;

    try {
      final raw = await _read();
      if (raw == null || raw.isEmpty) {
        return;
      }

      final json = jsonDecode(raw) as Map<String, dynamic>;
      _activeId = json['active'] as String?;
      for (final row in json['accounts'] as List<dynamic>? ?? const []) {
        _accounts.add(SavedAccount.fromJson((row as Map).cast<String, dynamic>()));
      }
    } on Object {
      // ملفٌّ تالف لا يُسقط الإقلاع: يفتح التطبيقُ على الحساب الأوّل كما قبل 1.2.0.
      _accounts.clear();
      _activeId = null;
    }
  }

  /// يحفظ الحسابَ (جديداً أو محدَّثاً) في رأس القائمة ويجعله العامل.
  Future<void> activate(SavedAccount account) async {
    _accounts.removeWhere((existing) => existing.id == account.id);
    _accounts.insert(0, account);
    _activeId = account.id;
    await _save();
  }

  /// يحدّث حساباً محفوظاً في مكانه، بلا رفعٍ إلى الرأس ولا تغييرٍ للعامل.
  Future<void> update(SavedAccount account) async {
    final index = _accounts.indexWhere((existing) => existing.id == account.id);
    if (index < 0) {
      return;
    }
    _accounts[index] = account;
    await _save();
  }

  /// يجعل حساباً محفوظاً العاملَ ويرفعه إلى رأس القائمة.
  Future<void> select(String id) async {
    final account = byId(id);
    if (account != null) {
      await activate(account);
    } else {
      _activeId = id;
      await _save();
    }
  }

  /// يُزيل الحسابَ من القائمة، ويعيد العاملَ إلى أحدث ما بقي (أو إلى الأوّل حين لا يبقى شيء).
  Future<void> remove(String id) async {
    _accounts.removeWhere((account) => account.id == id);
    if (_activeId == id) {
      _activeId = _accounts.firstOrNull?.id;
    }
    await _save();
  }

  Future<void> _save() => _write(jsonEncode({
        'active': _activeId,
        'accounts': [for (final account in _accounts) account.toJson()],
      }));
}
