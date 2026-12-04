import 'package:freezed_annotation/freezed_annotation.dart';

import 'attendance_settings.dart';
import 'institute_theme.dart';
import 'points_settings.dart';
import 'prayer_zone.dart';

part 'institute.freezed.dart';
part 'institute.g.dart';

/// نظيرُ `Circle::LEVELS` على الخادم — لخادمٍ أقدم لا يبعث `circle_levels`.
const defaultCircleLevels = ['تمهيدي', 'ابتدائي', 'إعدادي', 'ثانوي', 'جامعي', 'كبار'];

/// خيارا الجنس في استمارة الطالب — لا ثالثَ لهما، نظيرُ `Gender` على الخادم.
const genderLabels = {'male': 'ذكر', 'female': 'أنثى'};

/// من `students.default_gender` في `/bootstrap`، أو من المفتاح المسطَّح في لقطةٍ حُفظت على الجهاز.
Object? _readDefaultGender(Map<dynamic, dynamic> json, String key) {
  final value = (json['students'] as Map?)?['default_gender'] ?? json[key];

  return genderLabels.containsKey(value) ? value : null;
}

/// `institute` في `GET /bootstrap` — [API.md §3.4](../../../../docs/API.md).
@freezed
abstract class Institute with _$Institute {
  const factory Institute({
    required String uuid,
    required String name,
    String? logoPath,

    /// هاتفُ المعهد وبريدُه، إن أُضيفا في بياناته — للتواصل من «حول التطبيق».
    String? phone,
    String? email,
    required InstituteTheme theme,
    required AttendanceSettings attendance,

    /// 🔄 م.6.6 — ثوابتُ حساب النقاط. **بافتراضيّ** لا `required`: خادمٌ أقدم لا
    /// يبعث الحقل، وتقريرُ النقاط يبقى يُطبع بقيم `PointsSettings::DEFAULTS`
    /// نفسِها بدل أن تسقط اللقطةُ كلُّها ويفقد التطبيقُ ثيمَه معها.
    @Default(PointsSettings()) PointsSettings points,

    /// منطقةُ المواقيت — منها يحسب الجهازُ بلا شبكة بدايةَ الدوام المربوط بالصلاة (ودقائقَ التأخير).
    /// وخادمٌ أقدم لا يبعثها فتبقى دمشق، وهي المنطقةُ الوحيدة حتى الآن.
    @Default(PrayerZone.damascus) PrayerZone prayerZone,

    /// 🔄 1.1.0 — مستوياتُ الحلقة كما في اللوحة (`Circle::LEVELS`)، قائمةً منسدلة لا نصّاً حرّاً. وخادمٌ أقدم لا
    /// يبعثها فتبقى القائمةُ نفسُها.
    @Default(defaultCircleLevels) List<String> circleLevels,

    /// 🔄 1.6.5 — جنسُ استمارة الطالب الجديد كما اختاره المعهد (`institute.students.default_gender`).
    /// وخادمٌ أقدم لا يبعثه فيبقى «ذكر»، كما في اللوحة.
    @JsonKey(readValue: _readDefaultGender) @Default('male') String defaultGender,
  }) = _Institute;

  factory Institute.fromJson(Map<String, dynamic> json) =>
      _$InstituteFromJson(json);
}
