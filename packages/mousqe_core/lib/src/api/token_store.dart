import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:uuid/uuid.dart';

/// مخزن آمن للتوكن و`device_uuid` — [SYNC-PROTOCOL.md §8](../../../../docs/SYNC-PROTOCOL.md)
/// البند 10: التوكن في مخزن آمن، و`device_uuid` ثابت مدى عمر التثبيت.
///
/// 🔄 1.2.0 — **حساباتٌ متعدّدة على جهازٍ واحد**: لكلّ حسابٍ `namespace` يُلحق بالمفتاحين، فيحمل
/// توكنَه ومعرّفَ جهازه. والحسابُ الأوّل بلا `namespace` — مفتاحاه كما كانا قبل 1.2.0، فتثبيتٌ قائم
/// يُكمل على حسابه بلا دخولٍ جديد.
class TokenStore {
  TokenStore({FlutterSecureStorage? storage, String? namespace})
      : _storage = storage ?? const FlutterSecureStorage(),
        _namespace = namespace;

  static const _tokenKey = 'mousqe.token';
  static const _deviceUuidKey = 'mousqe.device_uuid';

  final FlutterSecureStorage _storage;

  /// حسابُ هذا المخزن على الجهاز — `null` للحساب الأوّل. خاصٌّ عمداً: بدائلُ الاختبار تنفّذ الواجهةَ العامّة وحدها.
  final String? _namespace;

  String get _token => _keyed(_tokenKey, _namespace);

  String get _device => _keyed(_deviceUuidKey, _namespace);

  static String _keyed(String key, String? namespace) => namespace == null ? key : '$key.$namespace';

  /// يمحو أثرَ حسابٍ أُزيل من الجهاز: توكنَه ومعرّفَ جهازه — ولا يمسّ الحسابَ الأوّل إلا بطلبه.
  static Future<void> forget(String? namespace, {FlutterSecureStorage? storage}) async {
    final store = storage ?? const FlutterSecureStorage();
    await store.delete(key: _keyed(_tokenKey, namespace));
    if (namespace != null) {
      await store.delete(key: _keyed(_deviceUuidKey, namespace));
    }
  }

  Future<String?> readToken() => _storage.read(key: _token);

  Future<void> saveToken(String token) => _storage.write(key: _token, value: token);

  Future<void> clearToken() => _storage.delete(key: _token);

  /// يُقرأ إن وُجد، وإلا يُنشأ ويُكتب فوراً — نفسه طوال عمر التثبيت، ولكلّ حسابٍ معرّفُه: فيظهر كلُّ
  /// حسابٍ في «الأجهزة المزامِنة» بمؤشّره، ولا يتقاسم أستاذان على هاتفٍ واحد صفَّ `sync_devices`.
  Future<String> deviceUuid() async {
    final existing = await _storage.read(key: _device);
    if (existing != null) {
      return existing;
    }

    final generated = const Uuid().v4();
    await _storage.write(key: _device, value: generated);
    return generated;
  }
}
