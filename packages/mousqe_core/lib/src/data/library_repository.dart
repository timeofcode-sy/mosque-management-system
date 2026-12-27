import 'dart:typed_data';

import 'package:dio/dio.dart' show DioMediaType, MultipartFile;

import '../api/api_client.dart';
import '../media/image_preparation.dart';
import '../models/badges.dart';
import '../models/library.dart';
import '../models/oversight.dart';

/// صفحةٌ من قائمةٍ طويلة، وهل بعدها صفحة.
typedef LibraryPage<T> = ({List<T> items, bool hasMore});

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

  Future<LibraryHub> hub() async => LibraryHub.fromJson(_data(await _api.libraryHub()));

  /// قرّاءٌ باسمهم أو رقمهم — حرفان فأكثر، وما دونهما قائمةٌ فارغة من الخادم.
  Future<List<LibraryReaderRef>> searchReaders(String query) async {
    final response = await _api.libraryStudents(query.trim());

    return [for (final row in _list(response.data)) LibraryReaderRef.fromJson(row)];
  }

  /// [library] مفاتيحُ `LibrarySettings` و[badges] مفاتيحُ `BadgeSettings` — لمدير المعهد.
  Future<LibraryOverview> saveSettings({required Map<String, dynamic> library, Map<String, dynamic>? badges}) async =>
      LibraryOverview.fromJson(_data(await _api.updateLibrarySettings({
        'library': library,
        'badges': ?badges,
      })));

  Future<void> saveShelf({
    String? uuid,
    required String name,
    required num basePoints,
    String? color,
    bool isReference = false,
  }) async {
    final body = <String, dynamic>{'name': name, 'base_points': basePoints, 'color': color, 'is_reference': isReference};

    await (uuid == null ? _api.storeLibraryShelf(body) : _api.updateLibraryShelf(uuid, body));
  }

  Future<void> deleteShelf(String uuid) => _api.deleteLibraryShelf(uuid);

  Future<List<LibraryBook>> books({String? query, String? shelf, String? status, int page = 1}) async =>
      (await booksPage(query: query, shelf: shelf, status: status, page: page)).items;

  /// [loanable] يقصر القائمةَ على ما يُعار، و[latest] يرتّبها بالأحدث (شبكةُ الأغلفة في مكتب الإعارة).
  Future<LibraryPage<LibraryBook>> booksPage({
    String? query,
    String? shelf,
    String? status,
    int page = 1,
    bool loanable = false,
    bool latest = false,
    int? perPage,
  }) async {
    final response = await _api.libraryBooks(_blank(query), shelf, status, page, loanable ? 1 : null, latest ? 'latest' : null, perPage);

    return (items: [for (final row in _list(response.data)) LibraryBook.fromJson(row)], hasMore: _hasMore(response.data));
  }

  /// يستورد ملفاً ويقول ما أُضيف — والملفُّ المرفوض يأتي بـ422 برسالته.
  Future<LibraryImportResult> importFile(Uint8List bytes, String filename) async =>
      LibraryImportResult.fromJson(_data(await _api.importLibrary(MultipartFile.fromBytes(bytes, filename: filename))));

  /// الفهرسُ كاملاً CSV.
  Future<Uint8List> exportCatalogue() async => Uint8List.fromList((await _api.exportLibrary()).data);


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
    int? ageMin,
    int? ageMax,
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
      'age_min': ageMin,
      'age_max': ageMax,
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
  Future<List<LibraryLoan>> loans({bool returned = false, String? query, String? studentUuid}) async =>
      (await loansPage(returned: returned, query: query, studentUuid: studentUuid)).items;

  Future<LibraryPage<LibraryLoan>> loansPage({bool returned = false, String? query, String? studentUuid, int page = 1}) async {
    final response = await _api.libraryLoans(returned ? 'returned' : 'open', _blank(query), studentUuid, page);

    return (items: [for (final row in _list(response.data)) LibraryLoan.fromJson(row)], hasMore: _hasMore(response.data));
  }

  Future<ReturnPreview> loanPreview(String uuid) async => ReturnPreview.fromJson(_data(await _api.libraryLoanPreview(uuid)));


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

  /// يصحّح تقييمَ إعارةٍ مُرجَعة، ويعيد الخادمُ حسابَ نقاطها وحدها.
  Future<LibraryLoan> correctLoan(String uuid, {required String level, bool? onTime, String? notes}) async =>
      LibraryLoan.fromJson(_data(await _api.correctLibraryLoan(uuid, {
        'level': level,
        'on_time': ?onTime,
        'notes': _blank(notes),
      })));

  Future<void> cancelLoan(String uuid) => _api.deleteLibraryLoan(uuid);

  Future<List<LibraryChallenge>> challenges() async =>
      [for (final row in _list((await _api.libraryChallenges()).data)) LibraryChallenge.fromJson(row)];

  Future<void> saveChallenge({
    String? uuid,
    required String title,
    String? description,
    required String startsOn,
    required String endsOn,
    required int targetBooks,
    int? targetPages,
    String? shelfUuid,
    String? circleLevel,
    required num rewardPoints,
  }) async {
    final body = <String, dynamic>{
      'title': title,
      'description': _blank(description),
      'starts_on': startsOn,
      'ends_on': endsOn,
      'target_books': targetBooks,
      'target_pages': targetPages,
      'shelf_uuid': shelfUuid,
      'circle_level': circleLevel,
      'reward_points': rewardPoints,
    };

    await (uuid == null ? _api.storeLibraryChallenge(body) : _api.updateLibraryChallenge(uuid, body));
  }

  Future<void> deleteChallenge(String uuid) => _api.deleteLibraryChallenge(uuid);

  Future<Leaderboard> leaderboard({String period = 'month'}) async =>
      Leaderboard.fromJson(_data(await _api.libraryLeaderboard(period)));

  Future<ReaderProfile> reader(String studentUuid) async =>
      ReaderProfile.fromJson(_data(await _api.libraryReader(studentUuid)));

  // ---------------------------------------------------------------- الشارات

  /// كتالوجُ الشارات — ومنه اليدويةُ التي يُمنح منها من ملف الطالب.
  Future<List<BadgeInfo>> badges() async =>
      [for (final row in _list((await _api.adminBadges()).data)) BadgeInfo.fromJson(row)];

  /// يحفظ شارةً بحقول `BadgeForm` في الخادم: جديدةً، أو تعديلاً لصاحبة [uuid].
  Future<BadgeInfo> saveBadge(Map<String, dynamic> fields, {String? uuid}) async => BadgeInfo.fromJson(
        _data(await (uuid == null ? _api.createBadge(fields) : _api.updateBadge(uuid, fields))),
      );

  /// تُحذف من الكتالوج وتبقى أوسمتُها عند أصحابها.
  Future<void> deleteBadge(String uuid) => _api.deleteBadge(uuid);

  /// آخرُ مئةٍ نالوا هذه الشارة.
  Future<List<BadgeAward>> awardsOf(String badgeUuid) async =>
      [for (final row in _list((await _api.badgeAwards(badgeUuid, 100)).data)) BadgeAward.fromJson(row)];

  /// سجلُّ المنح في المعهد كلِّه، الأحدثُ أولاً.
  Future<RemotePage<BadgeAward>> awardLog({int page = 1}) async =>
      RemotePage.fromBody((await _api.badgeAwardLog(page, 30)).data, BadgeAward.fromJson);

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

  static bool _hasMore(dynamic body) {
    final meta = body is Map ? body['meta'] : null;

    if (meta is! Map) {
      return false;
    }

    return (meta['current_page'] as num? ?? 1) < (meta['last_page'] as num? ?? 1);
  }

  static String? _blank(String? value) => value == null || value.trim().isEmpty ? null : value.trim();
}
