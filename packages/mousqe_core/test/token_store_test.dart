import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_core/mousqe_core.dart';

/// 🔄 1.3.0 — كان المخزنُ الآمن بلا اختبار، وعليه يقوم تعدّدُ الحسابات وترحيلُ ويندوز: الحسابُ الأوّل على
/// مفاتيح ما قبل 1.2.0 (`mousqe.token` · `mousqe.device_uuid`)، ولكلّ حسابٍ بعده مفتاحاه.
void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  test('the first account keeps the keys installs before 1.2.0 used', () async {
    FlutterSecureStorage.setMockInitialValues({'mousqe.token': '7|old', 'mousqe.device_uuid': 'dev-old'});

    final store = TokenStore();

    expect(await store.readToken(), '7|old');
    expect(await store.deviceUuid(), 'dev-old');
  });

  test('each added account has its own token and device id', () async {
    final first = TokenStore();
    final second = TokenStore(namespace: 'k2');

    await first.saveToken('1|a');
    await second.saveToken('2|b');

    expect(await first.readToken(), '1|a');
    expect(await second.readToken(), '2|b');
    expect(await first.deviceUuid(), isNot(await second.deviceUuid()));
    // ثابتٌ مدى عمر التثبيت.
    expect(await second.deviceUuid(), await second.deviceUuid());
  });

  test('forgetting an added account wipes both its keys, and the first keeps its device id', () async {
    final first = TokenStore();
    final second = TokenStore(namespace: 'k2');
    await first.saveToken('1|a');
    final firstDevice = await first.deviceUuid();
    await second.saveToken('2|b');
    final secondDevice = await second.deviceUuid();

    await TokenStore.forget('k2');
    await TokenStore.forget(null);

    expect(await second.readToken(), isNull);
    expect(await second.deviceUuid(), isNot(secondDevice));
    expect(await first.readToken(), isNull);
    // معرّفُ الجهاز الأوّل يبقى: مؤشّرُ مزامنته على الخادم وإحصاءُ التحديثات به.
    expect(await first.deviceUuid(), firstDevice);
  });
}
