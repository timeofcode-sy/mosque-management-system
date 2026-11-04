import 'package:dio/dio.dart' show DioMediaType, MultipartFile;

import '../api/api_client.dart';
import '../media/image_preparation.dart';
import '../models/badges.dart';
import '../models/library.dart';

/// بابُ المكتبة والشارات في برنامج الإدارة — م.10.4. **REST مباشر** كالإعلانات:
/// الإعارةُ والإرجاعُ عند مكتب المكتبة متّصلان بطبعهما، ولا يُصفّان أوف-لاين.
///
/// والشاشةُ تعرض «يحتاج اتصالاً» إن تعذّرت الشبكة، ولا تعرض بياناً قديماً قد يُعير
/// كتاباً أُعير من جهازٍ آخر.
class LibraryRepository {
  LibraryRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  Future<LibraryOverview> overview() async =>
      LibraryOverview.fromJson(_data(await _api.libraryOverview()));

  Future<List<LibraryBook>> books({String? query, String? shelf, String? status, int page = 1}) async {
    final response = await _api.libraryBooks(_blank(query), shelf, status, page);

    return [for (final row in _list(response.data)) LibraryBook.fromJson(row)];
  }

  /// يحفظ الكتاب ثم غلافَه إن اختير — كتابٌ جديد لا معرّفَ له قبل حفظه.
  Future<LibraryBook> saveBook({
    String? uuid,
    required String code,
    required String title,
    String? author,
    required String shelfUuid,
    int? pages,
    int copies = 1,
    bool loanable = true,
    String? notes,
    PreparedImage? cover,
    bool removeCover = false,
  }) async {
    final body = <String, dynamic>{
      'code': code,
      'title': title,
      'author': _blank(author),
      'shelf_uuid': shelfUuid,
      'pages': pages,
      'copies': copies,
      'loanable': loanable,
      'notes': _blank(notes),
    };

    final response = uuid == null ? await _api.storeLibraryBook(body) : await _api.updateLibraryBook(uuid, body);
    var book = LibraryBook.fromJson(_data(response));

    if (cover != null) {
      final png = cover.extension == 'png';
      final uploaded = await _api.uploadLibraryCover(
        book.uuid,
        MultipartFile.fromBytes(
          cover.bytes,
          filename: png ? 'cover.png' : 'cover.jpg',
          contentType: DioMediaType('image', png ? 'png' : 'jpeg'),
        ),
      );
      book = book.copyWith(coverPath: _data(uploaded)['cover_path'] as String?);
    } else if (removeCover) {
      await _api.deleteLibraryCover(book.uuid);
      book = book.copyWith(coverPath: null);
    }

    return book;
  }

  Future<void> deleteBook(String uuid) => _api.deleteLibraryBook(uuid);

  /// الإعاراتُ الجارية (المتأخرةُ أولاً)، أو المُرجَعة بـ[returned].
  Future<List<LibraryLoan>> loans({bool returned = false, String? query, String? studentUuid}) async {
    final response = await _api.libraryLoans(returned ? 'returned' : 'open', _blank(query), studentUuid);

    return [for (final row in _list(response.data)) LibraryLoan.fromJson(row)];
  }

  Future<LibraryLoan> lend({required String bookUuid, required String studentUuid, int? days}) async =>
      LibraryLoan.fromJson(_data(await _api.lendLibraryBook({
        'book_uuid': bookUuid,
        'student_uuid': studentUuid,
        'days': ?days,
      })));

  /// يرجع الإعارةَ بمستوى إنجازها — والنقاطُ يحسبها الخادم ويجمّدها.
  Future<LibraryLoan> returnLoan(String uuid, {required String level, bool? onTime, String? notes}) async =>
      LibraryLoan.fromJson(_data(await _api.returnLibraryLoan(uuid, {
        'level': level,
        'on_time': ?onTime,
        'notes': _blank(notes),
      })));

  Future<Leaderboard> leaderboard({String period = 'month'}) async =>
      Leaderboard.fromJson(_data(await _api.libraryLeaderboard(period)));

  Future<ReaderProfile> reader(String studentUuid) async =>
      ReaderProfile.fromJson(_data(await _api.libraryReader(studentUuid)));

  // ---------------------------------------------------------------- الشارات

  /// كتالوجُ الشارات — ومنه اليدويةُ التي يُمنح منها من ملف الطالب.
  Future<List<BadgeInfo>> badges() async =>
      [for (final row in _list((await _api.adminBadges()).data)) BadgeInfo.fromJson(row)];

  Future<BadgeCabinet> cabinetOf(String studentUuid) async =>
      BadgeCabinet.fromJson(_data(await _api.adminStudentBadges(studentUuid)));

  Future<HonourWall> honourWall() async => HonourWall.fromJson(_data(await _api.adminHonourWall()));

  Future<BadgeAward> award({required String studentUuid, required String badgeUuid, String? note}) async =>
      BadgeAward.fromJson(_data(await _api.awardStudentBadge(studentUuid, {
        'badge_uuid': badgeUuid,
        'note': _blank(note),
      })));

  Future<void> revoke(String awardUuid) => _api.revokeStudentBadge(awardUuid);

  static Map<String, dynamic> _data(dynamic response) {
    final body = response is Map ? response : (response as dynamic).data;
    final data = body is Map ? body['data'] : null;

    return data is Map ? data.cast<String, dynamic>() : const {};
  }

  static List<Map<String, dynamic>> _list(dynamic body) {
    final data = body is Map ? body['data'] : null;

    return [
      if (data is List)
        for (final row in data)
          if (row is Map) row.cast<String, dynamic>(),
    ];
  }

  static String? _blank(String? value) => value == null || value.trim().isEmpty ? null : value.trim();
}
