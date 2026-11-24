import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_core/mousqe_core.dart';

/// ✅ م.11.7 — ردُّ `403` يُصنَّف بـ`code` أوّلاً: إيقافُ المعهد لا يمسح الجهاز، وقفلُ الحساب وحده يمسحه.
void main() {
  group('forbiddenFrom', () {
    test('an institute code is never a locked account, whatever the reason says', () {
      final failure = forbiddenFrom(code: 'institute_suspended', message: 'أُوقف هذا المعهد: المعهد مقفل للصيانة.');

      expect(failure, isA<InstituteBlockedException>());
      expect(failure, isNot(isA<AccountLockedException>()));
      expect((failure as InstituteBlockedException).code, 'institute_suspended');
      expect(failure.message, contains('للصيانة'));
    });

    test('the sign-in refusal carries its own institute code', () {
      expect(forbiddenFrom(code: 'institute_blocked', message: 'أُوقف هذا المعهد.'), isA<InstituteBlockedException>());
    });

    test('an explicit account_locked code locks the account', () {
      expect(forbiddenFrom(code: 'account_locked', message: 'هذا الحساب مقفل.'), isA<AccountLockedException>());
    });

    test('an older server without a code still locks by its message', () {
      expect(forbiddenFrom(message: 'هذا الحساب مقفل.'), isA<AccountLockedException>());
    });

    test('anything else is a plain refusal', () {
      final failure = forbiddenFrom(message: 'لا تملك هذه الصلاحية.');

      expect(failure, isA<ForbiddenException>());
      expect(failure, isNot(isA<InstituteBlockedException>()));
      expect(failure, isNot(isA<AccountLockedException>()));
    });

    test('an institute refusal still reads as forbidden where nothing knows about it', () {
      expect(forbiddenFrom(code: 'institute_archived', message: 'هذا المعهد مؤرشف.'), isA<ForbiddenException>());
    });
  });

  group('InstitutePlan', () {
    test('reads the plan as the server sends it', () {
      final plan = InstitutePlan.fromJson({
        'uuid': 'u-1',
        'name': 'مسجد الرحمن',
        'status': 'suspended',
        'status_label': 'موقوف',
        'suspended_reason': 'مراجعة',
        'source': 'self_signup',
        'limits': [
          {'key': 'students', 'label': 'الطلاب', 'limit': 1000, 'usage': 42},
          {'key': 'teachers', 'label': 'الأساتذة', 'limit': null, 'usage': 3},
        ],
        'features': [
          {'key': 'library', 'label': 'المكتبة', 'enabled': false},
        ],
        'events': [
          {'event': 'status_changed', 'data': {'from': 'active', 'to': 'suspended', 'reason': 'مراجعة'}, 'actor': 'فريق نزلاً', 'created_at': '2026-11-24T10:00:00+03:00'},
        ],
      });

      expect(plan.isOperational, isFalse);
      expect(plan.signedUpByItself, isTrue);
      expect(plan.limits.first.usage, 42);
      expect(plan.limits.last.limit, isNull);
      expect(plan.features.single.enabled, isFalse);
      expect(plan.events.single.description, 'أُوقف المعهد: مراجعة');
    });
  });
}
