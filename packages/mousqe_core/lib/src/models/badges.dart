import 'package:freezed_annotation/freezed_annotation.dart';

part 'badges.freezed.dart';
part 'badges.g.dart';

/// شارةٌ من كتالوج المعهد — `BadgeResource` الخادمي (م.10.1).
///
/// والأرقامُ `num` لا `double`: `json_encode(10.0) === '10'` فيصل العددُ الصحيح صحيحاً.
@freezed
abstract class BadgeInfo with _$BadgeInfo {
  const BadgeInfo._();

  const factory BadgeInfo({
    required String uuid,
    String? key,
    required String name,
    String? description,

    /// 1.2.1 — كيف تُنال، جملةٌ يكتبها الخادم من قواعدها.
    String? how,

    /// 1.2.1 — كم طالباً في المعهد نالها؛ `null` حين لا يُحسب.
    int? holders,
    @Default('medal') String icon,
    @Default('bronze') String tier,
    @Default('general') String category,
    String? categoryLabel,
    @Default('manual') String kind,
    String? kindLabel,
    String? metric,
    String? metricLabel,
    String? unit,
    num? threshold,
    String? period,
    String? periodLabel,
    String? scope,
    @Default(1) int topN,
    num? minValue,
    int? minSessions,
    @Default(false) bool teacherCanAward,
    @Default(true) bool isActive,
    @Default(0) int sortOrder,
  }) = _BadgeInfo;

  factory BadgeInfo.fromJson(Map<String, dynamic> json) => _$BadgeInfoFromJson(json);

  bool get isManual => kind == 'manual';
}

/// وسامٌ نالَه طالب — `StudentBadgeResource`. مجمَّدٌ كما مُنح.
@freezed
abstract class BadgeAward with _$BadgeAward {
  const BadgeAward._();

  const factory BadgeAward({
    required String uuid,
    String? studentUuid,
    String? student,
    required BadgeInfo badge,
    String? periodStart,
    String? periodEnd,
    String? scope,
    int? rank,
    num? value,
    String? note,
    String? awardedOn,
    @Default(true) bool automatic,
    String? awardedBy,

    /// أيسحبه صاحبُ الجلسة؟ — يقوله الخادم.
    @Default(false) bool revocable,
  }) = _BadgeAward;

  factory BadgeAward.fromJson(Map<String, dynamic> json) => _$BadgeAwardFromJson(json);

  /// «42 سطراً» · «المرتبة 1» — سطرُ القيمة تحت اسم الوسام، أو `null` لما لا قيمةَ له.
  String? get valueLabel {
    if (value == null || badge.unit == null) {
      return null;
    }

    final number = value! == value!.roundToDouble() ? '${value!.round()}' : '$value';

    return badge.unit == '%' ? '$number%' : '$number ${badge.unit}';
  }
}

/// الطريقُ إلى شارة عتبةٍ لم تُنل بعد: أين هو منها.
@freezed
abstract class BadgeProgress with _$BadgeProgress {
  const factory BadgeProgress({
    required BadgeInfo badge,
    @Default(0) num current,
    @Default(0) num threshold,
    @Default(0) num remaining,
    @Default(0) int percent,
  }) = _BadgeProgress;

  factory BadgeProgress.fromJson(Map<String, dynamic> json) => _$BadgeProgressFromJson(json);
}

/// سطرٌ في جدار الشرف: من نال أيَّ وسامٍ في آخر أسبوعٍ أُغلق — بالاسم (قرار المالك).
@freezed
abstract class HonourWallEntry with _$HonourWallEntry {
  const factory HonourWallEntry({
    required String awardUuid,
    String? badgeUuid,
    required String badge,
    @Default('medal') String icon,
    @Default('bronze') String tier,
    String? studentUuid,
    String? student,
    String? photoPath,
    String? scope,
    int? rank,
    num? value,
    String? unit,
  }) = _HonourWallEntry;

  factory HonourWallEntry.fromJson(Map<String, dynamic> json) => _$HonourWallEntryFromJson(json);
}

@freezed
abstract class HonourWall with _$HonourWall {
  const factory HonourWall({
    String? period,
    String? from,
    String? to,
    @Default([]) List<HonourWallEntry> entries,
  }) = _HonourWall;

  factory HonourWall.fromJson(Map<String, dynamic> json) => _$HonourWallFromJson(json);
}

/// خزانةُ أوسمة طالب — `GET /student/me/badges` و`/guardian/children/{uuid}/badges`.
@freezed
abstract class BadgeCabinet with _$BadgeCabinet {
  const BadgeCabinet._();

  const factory BadgeCabinet({
    @Default([]) List<BadgeAward> earned,
    @Default([]) List<BadgeProgress> next,
    @Default({}) Map<String, int> counts,
    @Default(HonourWall()) HonourWall honourWall,
  }) = _BadgeCabinet;

  factory BadgeCabinet.fromJson(Map<String, dynamic> json) => _$BadgeCabinetFromJson(_tolerant(json));

  /// الأوسمةُ مجمَّعةً بالشارة (الأحدثُ أولاً)، مع عدد مرّات نيلها — «×3 الأكثر أدباً».
  List<({BadgeAward latest, int count})> get grouped {
    final groups = <String, List<BadgeAward>>{};

    for (final award in earned) {
      groups.putIfAbsent(award.badge.uuid, () => []).add(award);
    }

    return [for (final awards in groups.values) (latest: awards.first, count: awards.length)];
  }

  /// PHP يُخرج الخريطةَ الفارغة مصفوفةً `[]`، فتُقرأ كائناً فارغاً بدلها.
  static Map<String, dynamic> _tolerant(Map<String, dynamic> json) => {
        ...json,
        'counts': json['counts'] is Map ? json['counts'] : const <String, int>{},
        'honour_wall': json['honour_wall'] is Map ? json['honour_wall'] : const <String, dynamic>{},
      };
}
