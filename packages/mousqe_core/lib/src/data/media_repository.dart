import 'package:drift/drift.dart';
import 'package:uuid/uuid.dart';

import '../db/database.dart';
import '../media/image_preparation.dart';
import '../media/media_operations.dart';
import '../media/media_store.dart';
import '../sync/sync_engine.dart';

/// صورُ الطلاب والأساتذة وشعارُ المعهد من برنامج الإدارة — **أوف-لاين** كاستمارة الطالب.
///
/// الصورةُ تُصغَّر وتُكتب على الجهاز، وتُصفّ في الطابور، و**تظهر فوراً** لأن عمودَها في drift
/// يحمل مسارَها المحلّي (`local:…`) إلى أن تُرفع. والسحبُ لا يمحوها قبل ذلك: [SyncPayloadApplier]
/// يُبقي العمودَ ما دامت لصاحبه عمليةُ صورةٍ في الطابور، ويحفظ ما وصل من الخادم في حمولتها
/// (`server_path`) ليعود إليه العرضُ إن تُخلّي عنها.
///
/// وقرارٌ ثانٍ على الصورة نفسِها **يحلّ محلّ الأول لا يُصفّ بعده**: صورةٌ ثم أخرى ثم حذفٌ أوف-لاين
/// عمليةُ حذفٍ واحدة، لا رفعتان تذهبان إلى الخادم ليُحذفا.
class MediaRepository {
  MediaRepository({required AppDatabase db, required SyncEngine syncEngine, required MediaStore store})
      : _db = db,
        _syncEngine = syncEngine,
        _store = store;

  final AppDatabase _db;
  final SyncEngine _syncEngine;
  final MediaStore _store;

  static const _uuid = Uuid();

  MediaStore get store => _store;

  /// يضع [image] صورةً لـ[uuid] — جاهزةً من [prepareImage]، فالشاشةُ تجهّزها لحظةَ اختيارها
  /// لتعرضها كما ستُرفع وترفضَ ما لا يُقرأ قبل أن يُصفّ.
  Future<void> setImage(MediaTarget target, String uuid, PreparedImage image) async {
    final local = await _store.stage(image.bytes, extension: image.extension);

    await _replace(target, uuid, MediaOperations.upload, local, {
      'upload_uuid': _uuid.v4(),
      'file': local,
    });
  }

  /// يرفع صورةَ [uuid] — ولا عمليةَ لصاحبٍ بلا صورةٍ أصلاً ولا عمليةَ له في الطابور.
  Future<void> removeImage(MediaTarget target, String uuid) async {
    final current = await MediaOperations.readColumn(_db, target, uuid);
    final queued = await MediaOperations.pendingFor(_db, target, uuid);

    if (current == null && queued.isEmpty) {
      return;
    }

    await _replace(target, uuid, MediaOperations.remove, null, const {});
  }

  /// الصورةُ كما تُعرض الآن — مسارٌ خادميّ أو محلّي (`local:…`)، أو `null`.
  Future<String?> currentImage(MediaTarget target, String uuid) =>
      MediaOperations.readColumn(_db, target, uuid);

  /// هل لصورة [uuid] عمليةٌ لم يؤكّدها الخادم؟ — تعرض الشاشةُ بها «بانتظار المزامنة».
  Stream<bool> watchPending(MediaTarget target, String uuid) async* {
    yield (await MediaOperations.pendingFor(_db, target, uuid)).isNotEmpty;

    await for (final _ in _db.tableUpdates(TableUpdateQuery.onTable(_db.pendingOperations))) {
      yield (await MediaOperations.pendingFor(_db, target, uuid)).isNotEmpty;
    }
  }

  /// الصورةُ كما تُعرض، متدفّقةً — من صفّ drift، فيرى صاحبُ الجهاز ما اختاره قبل أن يُرفع.
  ///
  /// و[fallback] لصفٍّ لم يصل الجهازَ بعد: شعارُ المعهد في لقطة `/bootstrap` قبل أوّل سحب.
  Stream<String?> watchImage(MediaTarget target, String uuid, {String? fallback}) {
    return switch (target) {
      MediaTarget.student => (_db.select(_db.students)..where((t) => t.uuid.equals(uuid)))
          .watchSingleOrNull()
          .map((row) => row == null ? fallback : row.photoPath),
      MediaTarget.teacher => (_db.select(_db.teachers)..where((t) => t.uuid.equals(uuid)))
          .watchSingleOrNull()
          .map((row) => row == null ? fallback : row.photoPath),
      MediaTarget.institute => (_db.select(_db.institutes)..where((t) => t.uuid.equals(uuid)))
          .watchSingleOrNull()
          .map((row) => row == null ? fallback : row.logoPath),
    };
  }

  Future<void> _replace(
    MediaTarget target,
    String uuid,
    String type,
    String? shown,
    Map<String, Object?> extra,
  ) async {
    final superseded = <String?>[];

    await _db.transaction(() async {
      final queued = await MediaOperations.pendingFor(_db, target, uuid);

      // ما على الخادم: من أقدم عمليةٍ تُستبدل إن وُجدت — فالعمودُ يحمل منذها مساراً محلّياً.
      final serverPath = queued.isEmpty
          ? await MediaOperations.readColumn(_db, target, uuid)
          : MediaOperations.payloadOf(queued.first)['server_path'] as String?;

      for (final row in queued) {
        superseded.add(MediaOperations.payloadOf(row)['file'] as String?);
      }

      if (queued.isNotEmpty) {
        await (_db.delete(_db.pendingOperations)
              ..where((t) => t.opUuid.isIn([for (final row in queued) row.opUuid])))
            .go();
      }

      await _syncEngine.enqueue(type, {
        'target': target.key,
        'target_uuid': uuid,
        'server_path': serverPath,
        ...extra,
      });

      await MediaOperations.writeColumn(_db, target, uuid, shown);
    });

    for (final file in superseded) {
      await _store.discard(file);
    }
  }
}
