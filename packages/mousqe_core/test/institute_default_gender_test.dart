import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_core/mousqe_core.dart';

/// 🔄 1.6.5 — جنسُ استمارة الطالب الجديد كما اختاره المعهد.
void main() {
  Map<String, dynamic> bootstrap([Map<String, dynamic> extra = const {}]) => {
    'uuid': 'ins-1',
    'name': 'معهد النور',
    'theme': {'primary': '#0f5132', 'secondary': '#c9a227', 'surface': '#f7f4ec'},
    'attendance': {'late_grace_minutes': 0},
    ...extra,
  };

  test('reads students.default_gender from the bootstrap', () {
    final institute = Institute.fromJson(
      bootstrap({
        'students': {'default_gender': 'female'},
      }),
    );

    expect(institute.defaultGender, 'female');
  });

  test('an older server that sends nothing defaults to male', () {
    expect(Institute.fromJson(bootstrap()).defaultGender, 'male');
  });

  test('an unknown value falls back to male', () {
    final institute = Institute.fromJson(
      bootstrap({
        'students': {'default_gender': 'other'},
      }),
    );

    expect(institute.defaultGender, 'male');
  });

  test('reaches the snapshot the device keeps between launches', () {
    final snapshot = BootstrapSnapshot.decode(
      jsonEncode({
        'user': {'name': 'مدير'},
        'institute': bootstrap({
          'students': {'default_gender': 'female'},
        }),
      }),
    );

    expect(snapshot?.institute.defaultGender, 'female');
  });
}
