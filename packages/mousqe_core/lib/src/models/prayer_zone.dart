/// منطقةُ المواقيت كما تصل في `/bootstrap` (`institute.prayer_zone`) — نظيرُ `config/prayer.php`.
///
/// **بلا freezed عمداً** كـ[PointsSettings]: حمولةٌ صغيرة بخريطةٍ متداخلة، والافتراضيُّ [damascus] هو
/// نفسُ قيم الخادم، فخادمٌ أقدم لا يبعث الحقلَ يبقى الجهازُ يحسب بها لا بأصفار.
class PrayerZone {
  const PrayerZone({
    required this.latitude,
    required this.longitude,
    required this.utcOffset,
    required this.fajrAngle,
    required this.ishaAngle,
    this.asrFactor = 1,
    this.adjustments = const {},
  });

  /// دمشق وريفها — معايَرةٌ على مواقيت وزارة الأوقاف (111 يوماً، ضمن دقيقة؛ والعصرُ ضمن دقيقتين).
  static const damascus = PrayerZone(
    latitude: 33.5138,
    longitude: 36.2765,
    utcOffset: 3,
    fajrAngle: 17.8,
    ishaAngle: 16.7,
    adjustments: {
      'fajr': -1.2,
      'sunrise': -0.6,
      'dhuhr': 0.5,
      'asr': 0.4,
      'maghrib': 2.4,
      'isha': 2.0,
    },
  );

  final double latitude;
  final double longitude;

  /// ساعاتٌ عن UTC — ثابتةٌ بلا توقيتٍ صيفي.
  final double utcOffset;
  final double fajrAngle;
  final double ishaAngle;
  final double asrFactor;

  /// إزاحةُ كل وقتٍ بالدقائق (احتياطُ الوزارة).
  final Map<String, double> adjustments;

  factory PrayerZone.fromJson(Map<String, dynamic> json) {
    const fallback = PrayerZone.damascus;

    double read(dynamic value, double orElse) => value is num ? value.toDouble() : orElse;

    final adjustments = (json['adjustments'] as Map?)?.cast<String, dynamic>();

    return PrayerZone(
      latitude: read(json['latitude'], fallback.latitude),
      longitude: read(json['longitude'], fallback.longitude),
      utcOffset: read(json['utc_offset'], fallback.utcOffset),
      fajrAngle: read(json['fajr_angle'], fallback.fajrAngle),
      ishaAngle: read(json['isha_angle'], fallback.ishaAngle),
      asrFactor: read(json['asr_factor'], fallback.asrFactor),
      adjustments: adjustments == null
          ? fallback.adjustments
          : {for (final entry in adjustments.entries) entry.key: read(entry.value, 0)},
    );
  }

  Map<String, dynamic> toJson() => {
        'latitude': latitude,
        'longitude': longitude,
        'utc_offset': utcOffset,
        'fajr_angle': fajrAngle,
        'isha_angle': ishaAngle,
        'asr_factor': asrFactor,
        'adjustments': adjustments,
      };
}
