/// طلبُ تسجيل مسجدٍ وصل من «سجّل مسجدك» في الموقع — كما يعيده `GET /admin/registrations`.
///
/// التسمياتُ العربية (المحافظة · الطلاب · الحالة) من الخادم لا من نسخةٍ في Dart: قوائمُها
/// تعدادات PHP، ونسخُها هنا يجعلها تفترق عند أوّل تعديل.
class MosqueRegistration {
  const MosqueRegistration({
    required this.id,
    required this.mosqueName,
    required this.managerName,
    required this.whatsapp,
    required this.whatsappUrl,
    required this.governorate,
    required this.area,
    required this.audience,
    required this.status,
    required this.statusLabel,
    this.notes,
    this.reviewer,
    this.reviewedAt,
    this.createdAt,
  });

  factory MosqueRegistration.fromJson(Map<String, dynamic> json) => MosqueRegistration(
        id: (json['id'] as num).toInt(),
        mosqueName: json['mosque_name'] as String? ?? '',
        managerName: json['manager_name'] as String? ?? '',
        whatsapp: json['whatsapp'] as String? ?? '',
        whatsappUrl: json['whatsapp_url'] as String? ?? '',
        governorate: json['governorate_label'] as String? ?? json['governorate'] as String? ?? '',
        area: json['area'] as String? ?? '',
        audience: json['audience_label'] as String? ?? json['audience'] as String? ?? '',
        status: RegistrationStatus.from(json['status'] as String?),
        statusLabel: json['status_label'] as String? ?? '',
        notes: json['notes'] as String?,
        reviewer: json['reviewer'] as String?,
        reviewedAt: DateTime.tryParse(json['reviewed_at'] as String? ?? '')?.toLocal(),
        createdAt: DateTime.tryParse(json['created_at'] as String? ?? '')?.toLocal(),
      );

  final int id;
  final String mosqueName;
  final String managerName;
  final String whatsapp;

  /// `https://wa.me/963…` — الرقمُ دولياً، كما يبنيه الخادم.
  final String whatsappUrl;

  /// تسميةُ المحافظة («ريف دمشق»).
  final String governorate;
  final String area;

  /// تسميةُ الطلاب المستهدفين («ذكور» · «إناث»).
  final String audience;
  final RegistrationStatus status;
  final String statusLabel;
  final String? notes;
  final String? reviewer;
  final DateTime? reviewedAt;
  final DateTime? createdAt;
}

/// أين وصل الطلب — نظيرُ `App\Enums\RegistrationStatus`.
enum RegistrationStatus {
  pending('جديد'),
  contacted('تمّ التواصل'),
  accepted('مقبول'),
  declined('معتذَر عنه');

  const RegistrationStatus(this.label);

  final String label;

  static RegistrationStatus from(String? value) =>
      values.firstWhere((status) => status.name == value, orElse: () => pending);
}

/// أرشيفُ نسخةٍ على الخادم: القاعدةُ كاملةً ورفوعاتُ المعاهد — `GET /admin/backups`.
class ServerBackup {
  const ServerBackup({required this.name, required this.bytes, this.createdAt});

  factory ServerBackup.fromJson(Map<String, dynamic> json) => ServerBackup(
        name: json['name'] as String,
        bytes: (json['bytes'] as num?)?.toInt() ?? 0,
        createdAt: DateTime.tryParse(json['created_at'] as String? ?? '')?.toLocal(),
      );

  /// `mousqe-2026-10-26_030000.zip`.
  final String name;
  final int bytes;
  final DateTime? createdAt;
}
