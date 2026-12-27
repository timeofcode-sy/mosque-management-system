/// ما كان في اللوحة وحدها وصار للتطبيق — مقارنةُ المعاهد، وتفقّدُ الأساتذة، ورسائلُ التواصل، وأدواتُ المبرمج.
/// كلُّها قراءاتٌ متّصلة بلا مخزن، والتسمياتُ العربية من الخادم.
library;

int _int(Object? value) => (value as num?)?.toInt() ?? 0;

DateTime? _date(Object? value) => DateTime.tryParse(value as String? ?? '')?.toLocal();

/// صفحةٌ من قائمةٍ طويلة: ما فيها، وهل بعدها صفحة.
class RemotePage<T> {
  const RemotePage(this.items, {this.hasMore = false});

  final List<T> items;
  final bool hasMore;

  static RemotePage<T> fromBody<T>(dynamic body, T Function(Map<String, dynamic>) parse) {
    final data = body is Map ? body['data'] : null;
    final meta = body is Map && body['meta'] is Map ? body['meta'] as Map : const {};

    return RemotePage(
      [
        if (data is List)
          for (final row in data)
            if (row is Map) parse(Map<String, dynamic>.from(row)),
      ],
      hasMore: meta['has_more'] == true || _int(meta['current_page']) < _int(meta['last_page']),
    );
  }
}

/// معهدٌ في لوحة المقارنة — `GET /admin/institutes-overview`.
class InstituteComparison {
  InstituteComparison.fromJson(Map<String, dynamic> json)
      : name = json['name'] as String? ?? '',
        isActive = json['is_active'] == true,
        students = _int(json['students']),
        circles = _int(json['circles']),
        teachers = _int(json['teachers']),
        sessions = _int(json['sessions']),
        rate = (json['rate'] as num?)?.toDouble() ?? 0,
        points = (json['points'] as num?)?.toDouble() ?? 0;

  final String name;
  final bool isActive;
  final int students;
  final int circles;
  final int teachers;
  final int sessions;
  final double rate;
  final double points;
}

/// أستاذٌ في متابعة التفقّد — `GET /admin/teacher-attendance`.
class TeacherAttendanceSummary {
  TeacherAttendanceSummary.fromJson(Map<String, dynamic> json)
      : uuid = json['uuid'] as String? ?? '',
        name = json['name'] as String? ?? '',
        circles = [for (final circle in json['circles'] as List? ?? const []) '$circle'],
        sessions = _int(json['sessions']),
        present = _int(json['present']),
        late = _int(json['late']),
        absent = _int(json['absent']),
        excused = _int(json['excused']),
        unrecorded = _int(json['unrecorded']),
        lateMinutes = _int(json['late_minutes']),
        rate = (json['rate'] as num?)?.toDouble();

  final String uuid;
  final String name;
  final List<String> circles;
  final int sessions;
  final int present;
  final int late;
  final int absent;
  final int excused;

  /// جلساتٌ لم يُسجَّل فيها حضورُه — تُقال ولا تُعدّ غياباً.
  final int unrecorded;
  final int lateMinutes;
  final double? rate;
}

class TeacherAttendanceDay {
  TeacherAttendanceDay.fromJson(Map<String, dynamic> json)
      : date = json['date'] as String? ?? '',
        circle = json['circle'] as String? ?? '',
        status = json['status'] as String?,
        statusLabel = json['status_label'] as String? ?? '',
        lateMinutes = _int(json['late_minutes']),
        note = json['note'] as String?;

  final String date;
  final String circle;
  final String? status;
  final String statusLabel;
  final int lateMinutes;
  final String? note;
}

enum ContactMessageStatus {
  unread('new', 'جديدة'),
  read('read', 'مقروءة'),
  replied('replied', 'تمّ الرد');

  const ContactMessageStatus(this.value, this.label);

  final String value;
  final String label;

  static ContactMessageStatus from(String? value) =>
      values.firstWhere((status) => status.value == value, orElse: () => unread);
}

/// رسالةٌ من «تواصل معنا» في الموقع — `GET /admin/contact-messages`.
class ContactMessage {
  ContactMessage.fromJson(Map<String, dynamic> json)
      : id = _int(json['id']),
        name = json['name'] as String? ?? '',
        phone = json['phone'] as String?,
        email = json['email'] as String?,
        subject = json['subject_label'] as String? ?? '',
        message = json['message'] as String? ?? '',
        status = ContactMessageStatus.from(json['status'] as String?),
        handler = json['handler'] as String?,
        createdAt = _date(json['created_at']);

  final int id;
  final String name;
  final String? phone;
  final String? email;
  final String subject;
  final String message;
  final ContactMessageStatus status;
  final String? handler;
  final DateTime? createdAt;
}

/// جهازٌ يزامن — `GET /admin/system/devices`.
class SyncedDevice {
  SyncedDevice.fromJson(Map<String, dynamic> json)
      : uuid = json['uuid'] as String? ?? '',
        user = json['user'] as String?,
        app = json['app'] as String? ?? '',
        platform = json['platform'] as String?,
        model = json['model'] as String?,
        osVersion = json['os_version'] as String?,
        appVersion = json['app_version'] as String?,
        appBuild = json['app_build']?.toString(),
        pendingOps = _int(json['pending_ops']),
        failedOps = _int(json['failed_ops']),
        lastPulledAt = _date(json['last_pulled_at']);

  final String uuid;
  final String? user;
  final String app;
  final String? platform;
  final String? model;
  final String? osVersion;
  final String? appVersion;
  final String? appBuild;
  final int pendingOps;
  final int failedOps;
  final DateTime? lastPulledAt;
}

/// قيدٌ في سجلّ التغييرات — `GET /admin/system/change-log`.
class ChangeLogEntry {
  ChangeLogEntry.fromJson(Map<String, dynamic> json)
      : id = _int(json['id']),
        what = json['what'] as String? ?? '',
        subject = json['subject'] as String? ?? '',
        institute = json['institute'] as String?,
        origin = json['origin'] as String? ?? '',
        operation = json['operation'] as String? ?? '',
        operationLabel = json['operation_label'] as String? ?? '',
        actor = json['actor'] as String?,
        createdAt = _date(json['created_at']);

  final int id;
  final String what;
  final String subject;
  final String? institute;
  final String origin;
  final String operation;
  final String operationLabel;
  final String? actor;
  final DateTime? createdAt;
}

/// إصدارٌ منشورٌ للتطبيقات — `GET /admin/system/app-releases`.
class PublishedRelease {
  PublishedRelease.fromJson(Map<String, dynamic> json)
      : uuid = json['uuid'] as String? ?? '',
        target = json['target_label'] as String? ?? '',
        version = json['version'] as String? ?? '',
        build = _int(json['build_number']),
        title = json['title'] as String?,
        notes = json['notes'] as String?,
        isMandatory = json['is_mandatory'] == true,
        publishedAt = _date(json['published_at']);

  final String uuid;
  final String target;
  final String version;
  final int build;
  final String? title;
  final String? notes;
  final bool isMandatory;
  final DateTime? publishedAt;
}

/// حسابُ صاحب الجلسة كما يعيده `GET /auth/me`.
class OwnAccount {
  OwnAccount.fromJson(Map<String, dynamic> json)
      : firstName = json['first_name'] as String? ?? '',
        lastName = json['last_name'] as String? ?? '',
        username = json['username'] as String?,
        email = json['email'] as String?;

  final String firstName;
  final String lastName;
  final String? username;
  final String? email;
}
