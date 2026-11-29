/// ✅ م.12.3 — رمزُ QR على بطاقة الطالب: `nuzuln://s/<students.uuid>` — نظيرُ `StudentQr` في الخادم.
///
/// يقرأ ما يمسحه الجوال أو يكتبه قارئُ الباركود (USB) في حقل البحث: الرمزَ كاملاً، أو uuid مجرّداً. ويعيد
/// `null` لما ليس رمزاً، فيُعامَل بحثاً بالاسم أو برقم المعرّف.
const String studentQrPrefix = 'nuzuln://s/';

final _uuidPattern = RegExp(
  r'^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$',
  caseSensitive: false,
);

String studentQrPayload(String studentUuid) => '$studentQrPrefix$studentUuid';

String? parseStudentQr(String raw) {
  var value = raw.trim();

  if (value.toLowerCase().startsWith(studentQrPrefix)) {
    value = value.substring(studentQrPrefix.length);
  }

  return _uuidPattern.hasMatch(value) ? value.toLowerCase() : null;
}

/// دقائقُ تأخّر الطالب عن الدرس الجماعي بعد فترة السماح — نظيرُ `LessonLate::minutes` في الخادم حرفياً.
///
/// `null` حين لا مرجع: درسٌ بلا وقت بداية، أو تسجيلٌ في يومٍ غير يوم الموعد.
int? lessonLateMinutes({
  required String? startTime,
  required DateTime sessionDate,
  required DateTime recordedAt,
  required int graceMinutes,
}) {
  final match = RegExp(r'^(\d{1,2}):(\d{2})$').firstMatch(startTime ?? '');

  if (match == null) {
    return null;
  }

  final local = recordedAt.toLocal();

  if (local.year != sessionDate.year ||
      local.month != sessionDate.month ||
      local.day != sessionDate.day) {
    return null;
  }

  final start = DateTime(
    sessionDate.year,
    sessionDate.month,
    sessionDate.day,
    int.parse(match.group(1)!),
    int.parse(match.group(2)!),
  );

  final minutes = local.difference(start).inMinutes - graceMinutes;

  return minutes < 0 ? 0 : minutes;
}
