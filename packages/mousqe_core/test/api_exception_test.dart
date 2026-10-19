import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_core/mousqe_core.dart';

void main() {
  test('an ended session speaks Arabic, not Laravel\'s «Unauthenticated.»', () {
    const error = UnauthenticatedException();

    expect(error.message, isNot(contains('Unauthenticated')));
    expect(error.message, contains('سجّل الدخول'));
  });
}
