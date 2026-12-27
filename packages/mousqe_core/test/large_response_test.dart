import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_core/mousqe_core.dart';

class _Tokens implements TokenStore {
  @override
  Future<String?> readToken() async => null;
  @override
  Future<void> saveToken(String value) async {}
  @override
  Future<void> clearToken() async {}
  @override
  Future<String> deviceUuid() async => 'device-1';
}

class _Page implements HttpClientAdapter {
  _Page(this.body);

  final Map<String, dynamic> body;

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async =>
      ResponseBody.fromString(jsonEncode(body), 200, headers: {
        Headers.contentTypeHeader: ['application/json'],
      });

  @override
  void close({bool force = false}) {}
}

void main() {
  test('a full pull page, decoded off the UI thread, arrives as it was sent', () async {
    final body = {
      'server_seq': 500,
      'changes': [
        for (var i = 0; i < 500; i++)
          {
            'table_name': 'students',
            'row_uuid': 'st-$i',
            'payload': {'first_name': 'عبد الرحمن', 'family_name': 'الحلبي', 'notes': null, 'id': i},
          },
      ],
    };
    final api = ApiClient.create(
      tokenStore: _Tokens(),
      baseUrl: 'http://test.invalid/api/v1',
      dio: Dio()..httpClientAdapter = _Page(body),
    );

    final response = await api.syncPull(0, 'teacher', 'device-1');

    expect(utf8.encode(jsonEncode(body)).length, greaterThan(32 * 1024));
    expect(response.data, isA<Map<String, dynamic>>());
    expect(response.data, body);
  });
}
