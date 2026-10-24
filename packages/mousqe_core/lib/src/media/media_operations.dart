import 'dart:convert';

import 'package:drift/drift.dart';

import '../db/database.dart';

/// صاحبُ الصورة — والعمودُ الذي تُكتب فيه على الخادم وفي drift.
enum MediaTarget {
  student('student', 'photo_path'),
  teacher('teacher', 'photo_path'),
  institute('institute', 'logo_path');

  const MediaTarget(this.key, this.column);

  /// قيمةُ `target` في حمولة العملية.
  final String key;

  /// العمودُ في ردّ الخادم (`data.photo_path` · `data.logo_path`).
  final String column;

  static MediaTarget? fromKey(String? key) {
    for (final target in values) {
      if (target.key == key) {
        return target;
      }
    }

    return null;
  }
}

/// عملياتُ الصور في الطابور — `pending_operations` نفسُه لا جدولٌ ثانٍ، فتحمل ما يحمله كلُّ ما
/// يُصفّ: ترتيبَها بعد `student.save` الذي أنشأ الطالب، وعدّادَ «بانتظار المزامنة»، وعزلَ المرفوضة
/// برسالتها، ومنعَ تبديل المعهد قبل أن تُرسَل ([SYNC-PROTOCOL.md §3.4]).
///
/// **ولا تدخل دفعةَ `sync/push`**: الملفُّ لا يُحمل في JSON، فيرسلها [SyncEngine] بعد الدفعة كلاً في
/// طلبه multipart. وحمولتُها:
///
/// | المفتاح | |
/// |---|---|
/// | `target` · `target_uuid` | صاحبُ الصورة ([MediaTarget]) |
/// | `upload_uuid` | اسمُ الملفّ على الخادم — إعادةُ الرفع بنفسه لا تُنشئ ملفّاً ثانياً |
/// | `file` | المسارُ المحلّي (`local:…`) في الرفع وحده |
/// | `server_path` | ما على الخادم قبل هذه العملية — إليه يعود العرضُ إن تُخلّي عنها |
abstract final class MediaOperations {
  static const String upload = 'media.upload';
  static const String remove = 'media.remove';

  static const List<String> types = [upload, remove];

  static bool isMedia(String type) => type == upload || type == remove;

  /// عملياتُ صورةِ صاحبٍ بعينه في الطابور، مرسَلةً ومعزولة — بترتيبها.
  static Future<List<PendingOperation>> pendingFor(AppDatabase db, MediaTarget target, String uuid) async {
    final rows = await (db.select(db.pendingOperations)
          ..where((t) => t.type.isIn(types) & t.payload.like('%${jsonEncode(uuid)}%'))
          ..orderBy([(t) => OrderingTerm.asc(t.sequence)]))
        .get();

    return [
      for (final row in rows)
        if (payloadOf(row) case {'target': final String key, 'target_uuid': final String rowUuid}
            when key == target.key && rowUuid == uuid)
          row,
    ];
  }

  static Map<String, dynamic> payloadOf(PendingOperation row) {
    try {
      final decoded = jsonDecode(row.payload);

      return decoded is Map<String, dynamic> ? decoded : const {};
    } on FormatException {
      return const {};
    }
  }

  /// يحفظ في حمولة [row] ما صار على الخادم — إليه يعود العرضُ إن تُخلّي عنها. يكتبه السحبُ
  /// ([SyncPayloadApplier]) حين يُبقي العمودَ المحلّي، والمحرّكُ حين تُقبل صورةٌ سبقتها.
  static Future<void> rememberServerPath(AppDatabase db, PendingOperation row, String? serverPath) async {
    final payload = {...payloadOf(row), 'server_path': serverPath};

    await (db.update(db.pendingOperations)..where((t) => t.opUuid.equals(row.opUuid)))
        .write(PendingOperationsCompanion(payload: Value(jsonEncode(payload))));
  }

  /// قيمةُ عمود الصورة في صفّ drift — `null` لصفٍّ بلا صورة أو صفٍّ لم يصل الجهازَ بعد.
  static Future<String?> readColumn(AppDatabase db, MediaTarget target, String uuid) async {
    return switch (target) {
      MediaTarget.student =>
        (await (db.select(db.students)..where((t) => t.uuid.equals(uuid))).getSingleOrNull())?.photoPath,
      MediaTarget.teacher =>
        (await (db.select(db.teachers)..where((t) => t.uuid.equals(uuid))).getSingleOrNull())?.photoPath,
      MediaTarget.institute =>
        (await (db.select(db.institutes)..where((t) => t.uuid.equals(uuid))).getSingleOrNull())?.logoPath,
    };
  }

  /// يكتب عمودَ الصورة في صفّ drift — ولا شيء لصفٍّ لم يصل بعد (طالبٌ سُجّل أوف-لاين).
  static Future<void> writeColumn(AppDatabase db, MediaTarget target, String uuid, String? value) async {
    switch (target) {
      case MediaTarget.student:
        await (db.update(db.students)..where((t) => t.uuid.equals(uuid)))
            .write(StudentsCompanion(photoPath: Value(value)));
      case MediaTarget.teacher:
        await (db.update(db.teachers)..where((t) => t.uuid.equals(uuid)))
            .write(TeachersCompanion(photoPath: Value(value)));
      case MediaTarget.institute:
        await (db.update(db.institutes)..where((t) => t.uuid.equals(uuid)))
            .write(InstitutesCompanion(logoPath: Value(value)));
    }
  }
}
