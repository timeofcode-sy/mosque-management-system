import 'package:freezed_annotation/freezed_annotation.dart';

part 'library.freezed.dart';
part 'library.g.dart';

/// تصنيفٌ (رفّ) كما يصل مع الكتاب: اسمُه ولونُ غلافه المولَّد — م.10.4.
@freezed
abstract class LibraryShelfRef with _$LibraryShelfRef {
  const factory LibraryShelfRef({
    required String uuid,
    required String name,
    String? color,
    num? basePoints,
    @Default(false) bool isReference,
    int? booksCount,
  }) = _LibraryShelfRef;

  factory LibraryShelfRef.fromJson(Map<String, dynamic> json) => _$LibraryShelfRefFromJson(json);
}

/// كتابٌ من الفهرس — `LibraryBookResource`. والغلافُ مسارٌ يحلّه [MediaScope] رابطاً.
@freezed
abstract class LibraryBook with _$LibraryBook {
  const factory LibraryBook({
    required String uuid,
    required String code,
    required String title,
    String? author,
    @Default(0) int pages,
    @Default(1) int copies,
    @Default(true) bool loanable,
    int? ageMin,
    int? ageMax,
    String? notes,
    String? coverPath,
    LibraryShelfRef? shelf,
    int? available,
  }) = _LibraryBook;

  factory LibraryBook.fromJson(Map<String, dynamic> json) => _$LibraryBookFromJson(json);
}

/// إعارةٌ: مفتوحةٌ بموعدها وأيامها الباقية، أو مُرجَعةٌ بمستواها ونقاطها.
@freezed
abstract class LibraryLoan with _$LibraryLoan {
  const LibraryLoan._();

  const factory LibraryLoan({
    required String uuid,
    LibraryBook? book,
    String? studentUuid,
    String? student,
    String? loanedOn,
    String? dueOn,
    int? daysLeft,
    @Default(false) bool overdue,
    String? returnedOn,
    String? level,
    String? levelLabel,
    @Default(false) bool onTime,
    @Default(0) num points,
    Map<String, dynamic>? pointsBreakdown,
    String? notes,
  }) = _LibraryLoan;

  factory LibraryLoan.fromJson(Map<String, dynamic> json) => _$LibraryLoanFromJson(json);

  bool get isOpen => returnedOn == null;
}

/// المستوى القرائي: مبتدئ ← مثابر ← متميّز ← متقن، وتقدّمُه إلى التالي.
@freezed
abstract class ReaderLevel with _$ReaderLevel {
  const factory ReaderLevel({
    @Default(0) int index,
    @Default('قارئ مبتدئ') String name,
    int? nextAt,
    @Default(0) int floor,
    @Default(0) int progress,
  }) = _ReaderLevel;

  factory ReaderLevel.fromJson(Map<String, dynamic> json) => _$ReaderLevelFromJson(json);
}

/// تحدّي قراءةٍ جارٍ وتقدّمُ الطالب فيه.
@freezed
abstract class ReadingChallenge with _$ReadingChallenge {
  const ReadingChallenge._();

  const factory ReadingChallenge({
    required String uuid,
    required String title,
    String? description,
    String? startsOn,
    String? endsOn,
    @Default(0) int daysLeft,
    String? shelf,
    @Default(1) int targetBooks,
    int? targetPages,
    @Default(0) int booksDone,
    @Default(0) int pagesDone,
    @Default(0) num rewardPoints,
    @Default(false) bool completed,
  }) = _ReadingChallenge;

  factory ReadingChallenge.fromJson(Map<String, dynamic> json) => _$ReadingChallengeFromJson(json);

  double get fraction => targetBooks == 0 ? 1 : (booksDone / targetBooks).clamp(0, 1).toDouble();
}

@freezed
abstract class LeaderboardEntry with _$LeaderboardEntry {
  const factory LeaderboardEntry({
    required int rank,
    String? studentUuid,
    String? name,
    String? photoPath,
    @Default(0) num points,
    @Default(0) int books,
    @Default(false) bool isMe,
  }) = _LeaderboardEntry;

  factory LeaderboardEntry.fromJson(Map<String, dynamic> json) => _$LeaderboardEntryFromJson(json);
}

/// لوحةُ مستوى حلقاتٍ واحد — أوّلُ N فيه بالاسم.
@freezed
abstract class LeaderboardLevel with _$LeaderboardLevel {
  const factory LeaderboardLevel({
    required String level,
    @Default(5) int top,
    @Default(0) int readers,
    @Default([]) List<LeaderboardEntry> entries,
  }) = _LeaderboardLevel;

  factory LeaderboardLevel.fromJson(Map<String, dynamic> json) => _$LeaderboardLevelFromJson(json);
}

/// رتبةُ القارئ نفسه في مستواه — تظهر وإن كان خارج الأوائل.
@freezed
abstract class LeaderboardMe with _$LeaderboardMe {
  const factory LeaderboardMe({
    String? level,
    int? rank,
    @Default(0) int of,
    @Default(0) num points,
    @Default(0) int books,
  }) = _LeaderboardMe;

  factory LeaderboardMe.fromJson(Map<String, dynamic> json) => _$LeaderboardMeFromJson(json);
}

@freezed
abstract class Leaderboard with _$Leaderboard {
  const factory Leaderboard({
    @Default('month') String period,
    String? from,
    String? to,
    @Default(true) bool names,
    @Default([]) List<LeaderboardLevel> levels,
    LeaderboardMe? me,
  }) = _Leaderboard;

  factory Leaderboard.fromJson(Map<String, dynamic> json) => _$LeaderboardFromJson(json);
}

/// الملفُّ القرائي — «مكتبتي» للطالب و«القراءة» لوليّ أمره.
@freezed
abstract class ReaderProfile with _$ReaderProfile {
  const factory ReaderProfile({
    @Default(0) num points,
    @Default(ReaderLevel()) ReaderLevel readerLevel,
    @Default(0) int booksRead,
    @Default(0) int pagesRead,
    @Default([]) List<LibraryLoan> current,
    @Default([]) List<LibraryLoan> shelf,
    @Default([]) List<ReadingChallenge> challenges,
    Leaderboard? leaderboard,
  }) = _ReaderProfile;

  factory ReaderProfile.fromJson(Map<String, dynamic> json) => _$ReaderProfileFromJson(json);
}

/// أرقامُ رأس باب المكتبة في برنامج الإدارة.
@freezed
abstract class LibraryCounts with _$LibraryCounts {
  const factory LibraryCounts({
    @Default(0) int loanable,
    @Default(0) int reference,
    @Default(0) int active,
    @Default(0) int overdue,
    @Default(0) int readers,
  }) = _LibraryCounts;

  factory LibraryCounts.fromJson(Map<String, dynamic> json) => _$LibraryCountsFromJson(json);
}

/// `GET /admin/library`: أمفعّلةٌ هي، وأرقامُها، وتصنيفاتُها.
@freezed
abstract class LibraryOverview with _$LibraryOverview {
  const LibraryOverview._();

  const factory LibraryOverview({
    @Default(false) bool enabled,
    LibraryCounts? counts,
    @Default([]) List<LibraryShelfRef> shelves,
    @Default({}) Map<String, dynamic> settings,
  }) = _LibraryOverview;

  factory LibraryOverview.fromJson(Map<String, dynamic> json) => _$LibraryOverviewFromJson(json);

  /// معاملُ كلّ مستوى إنجاز كما ضبطه المعهد — يُعرض على بلاطات الإرجاع (1.2.1).
  num multiplierOf(String level) {
    final points = (settings['points'] as Map?)?.cast<String, dynamic>() ?? const {};
    final multipliers = (points['level_multiplier'] as Map?)?.cast<String, dynamic>() ?? const {};

    return multipliers[level] as num? ?? const {'returned': 0, 'read': 1, 'summary': 2, 'activity': 3.5}[level] ?? 0;
  }
}

/// مستوياتُ الإنجاز عند الإرجاع — قيمُ `ReadingLevel` الخادمية بتسمياتها.
const Map<String, String> readingLevels = {
  'returned': 'إرجاع دون تقييم',
  'read': 'قراءة وفهم',
  'summary': 'تلخيص',
  'activity': 'مسرحية أو نشاط',
};
