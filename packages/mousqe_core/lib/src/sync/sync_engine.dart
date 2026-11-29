import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/drift.dart';
import 'package:uuid/uuid.dart';

import '../api/api_client.dart';
import '../api/api_exception.dart';
import '../db/database.dart';
import '../media/media_operations.dart';
import '../media/media_store.dart';
import 'sync_payload_applier.dart';

/// محرّك المزامنة أوف-لاين — العشرة بنود من
/// [SYNC-PROTOCOL.md §8](../../../../docs/SYNC-PROTOCOL.md) حرفياً.
class SyncEngine {
  SyncEngine({
    required AppDatabase db,
    required ApiClient apiClient,
    required String app,
    required String deviceUuid,
    SyncPayloadApplier? applier,
    MediaStore? media,
  })  : _db = db,
        _apiClient = apiClient,
        _app = app,
        _deviceUuid = deviceUuid,
        _applier = applier ?? SyncPayloadApplier(db),
        _media = media;

  final AppDatabase _db;
  final ApiClient _apiClient;
  final String _app;
  final String _deviceUuid;
  final SyncPayloadApplier _applier;

  /// مخزنُ الصور — لبرنامج الإدارة وحده، فهو وحده يصفّ صوراً ([MediaOperations]).
  final MediaStore? _media;

  static const _uuid = Uuid();

  /// حدُّ الدفعة: طابورُ يومٍ كامل أوف-لاين لا يصير طلباً واحداً تقطعه مهلةُ الخادم.
  static const _batchSize = 200;

  /// آخرُ `sync_epoch` رآه الجهاز — يتغيّر بعد استعادة نسخةٍ قديمة على الخادم.
  static const _epochKey = 'sync_epoch';

  /// زمنُ آخر مطابقةٍ لجداول الكشف ([reconcile]).
  static const _reconciledKey = 'reconciled_at';

  /// كم تمضي بين مطابقتين: مرّةٌ في اليوم تكفي لإصلاح ما فات، ولا تثقل الشبكة.
  static const reconcileEvery = Duration(hours: 12);

  /// جداولُ الكشف التي تُطابَق — بترتيب الأب قبل الابن، كما في `SyncSnapshot::TABLES` على الخادم.
  static const reconciledTables = [
    'courses',
    'circles',
    'shifts',
    'shift_days',
    'course_circles',
    'teachers',
    'course_circle_teachers',
    'students',
    'enrollments',
    'guardian_student',
  ];

  /// بند 1 — الطابور: يثبّت `op_uuid` **قبل** أي محاولة إرسال، بلا إرسال فوري.
  ///
  /// الإدراج ضمن معاملة لأن الرقم التسلسلي يُقرأ ثم يُكتب: بلا المعاملة تأخذ
  /// عمليتان متتاليتان نفسَ الرقم، فيضيع الترتيب الذي يعتمد عليه الخادم.
  Future<String> enqueue(String type, Map<String, dynamic> payload) async {
    final opUuid = _uuid.v4();

    await _db.transaction(() async {
      final highest = _db.pendingOperations.sequence.max();
      final row = await (_db.selectOnly(_db.pendingOperations)..addColumns([highest])).getSingle();

      await _db.into(_db.pendingOperations).insert(PendingOperationsCompanion.insert(
            opUuid: opUuid,
            sequence: (row.read(highest) ?? 0) + 1,
            type: type,
            payload: jsonEncode(payload),
            createdAt: DateTime.now(),
          ));
    });

    return opUuid;
  }

  /// بند 2 و5 — الدفع: يرسل كل المعلَّق، ويحذف من الطابور ما ورد في `applied`
  /// أو `skipped` فقط. استثناء الشبكة أثناء الاستجابة **لا يمسح شيئاً** —
  /// الباقي يُعاد إرساله في المحاولة التالية بنفس `op_uuid`.
  ///
  /// 🔄 م.6.2 — **المرفوضةُ تُعزَل ولا تُرسَل ثانيةً.** الخادم صار يردّ ما رفضه في
  /// `failed[]` بدل أن يُسقط الدفعة كلَّها (م.6.1)، وكان العميل يتجاهل الحقل
  /// فيعيد إرسالها كلَّ دورة بلا أن يعرف بها صاحبُ الجهاز. صارت تُوسَم برسالتها
  /// وتخرج من الإرسال، فلا هي كتابةٌ ضائعة ولا ضجيجٌ لن ينجح
  /// ([SYNC-PROTOCOL.md §3] البند 4).
  ///
  /// 🔄 **والصورُ بعد الدفعة** ([SYNC-PROTOCOL.md §3.4]): عملياتُ [MediaOperations] تبقى في الطابور
  /// بترتيبها ولا تدخل JSON الدفعة — يُرسَل كلٌّ منها في طلبه multipart بعدها، فتصل صورةُ طالبٍ
  /// سُجّل أوف-لاين بعد أن يُنشئه `student.save`. وانقطاعُ الشبكة في الدفعة يؤجّلها كلَّها.
  Future<void> push() async {
    final pending = await (_db.select(_db.pendingOperations)
          ..where((t) => t.failedReason.isNull())
          ..orderBy([(t) => OrderingTerm.asc(t.sequence)]))
        .get();

    final batch = [
      for (final row in pending)
        if (!MediaOperations.isMedia(row.type)) row,
    ];

    for (var start = 0; start < batch.length; start += _batchSize) {
      final end = (start + _batchSize).clamp(0, batch.length);

      if (!await _pushBatch(batch.sublist(start, end))) {
        return;
      }
    }

    await _pushMedia([
      for (final row in pending)
        if (MediaOperations.isMedia(row.type)) row.opUuid,
    ]);
  }

  /// يدفع [pending] دفعةً واحدة — و`false` لاستجابةٍ مفقودة أو عمليةٍ مؤجَّلة، فلا يُرسَل بعدها شيء.
  Future<bool> _pushBatch(List<PendingOperation> pending) async {
    final operations = [
      for (final row in pending)
        {
          'op_uuid': row.opUuid,
          'type': row.type,
          ...jsonDecode(row.payload) as Map<String, dynamic>,
        },
    ];

    final Map<String, dynamic> body;
    try {
      // device_uuid جزءٌ من الحمولة لا من الترويسة: به يميّز ResolveAttendanceConflicts
      // «كتابتي» من «كتابة غيري» (SYNC-PROTOCOL §5)، وبه يُختَم last_pushed_at.
      final response = await _apiClient.syncPush({
        'device_uuid': _deviceUuid,
        'operations': operations,
        // به يصحّح الخادمُ أزمنةَ جهازٍ ساعتُه منحرفة، وبالعدّادين يرى ما ينتظر هنا.
        'sent_at': DateTime.now().toUtc().toIso8601String(),
        'queue': await _queueHealth(),
      });
      body = response.data as Map<String, dynamic>;
    } on DioException catch (e) {
      if (e.error is ApiException) {
        rethrow;
      }
      // استجابةٌ مفقودة (انقطاع شبكة) — حالة مجهولة لا فشل، فلا حذف بلا تأكيد.
      return false;
    }

    final applied = (body['applied'] as List<dynamic>? ?? []).cast<String>();
    final skipped = (body['skipped'] as List<dynamic>? ?? []).cast<String>();
    final failed = (body['failed'] as List<dynamic>? ?? []).cast<Map<String, dynamic>>();
    final deferred = body['deferred'] as List<dynamic>? ?? const [];
    final confirmed = {...applied, ...skipped};

    await _db.transaction(() async {
      if (confirmed.isNotEmpty) {
        await (_db.delete(_db.pendingOperations)..where((t) => t.opUuid.isIn(confirmed))).go();
      }

      for (final row in failed) {
        final opUuid = row['op_uuid'] as String?;
        if (opUuid == null) {
          continue;
        }

        await (_db.update(_db.pendingOperations)..where((t) => t.opUuid.equals(opUuid))).write(
          PendingOperationsCompanion(
            failedReason: Value(row['message'] as String? ?? 'رفض الخادم هذه العملية.'),
            failedAt: Value(DateTime.now()),
          ),
        );
      }
    });

    // المؤجَّلةُ خطأٌ عابر عند الخادم: تبقى في الطابور بترتيبها، وتعود مع الدورة التالية.
    return deferred.isEmpty;
  }

  Future<Map<String, int>> _queueHealth() async {
    final waiting = await _db.pendingOperations.count(where: (t) => t.failedReason.isNull()).getSingle();
    final isolated = await _db.pendingOperations.count(where: (t) => t.failedReason.isNotNull()).getSingle();

    return {'pending': waiting, 'failed': isolated};
  }

  /// يرسل عملياتِ الصور واحدةً واحدة بترتيبها — كلٌّ في طلبه.
  ///
  /// | الحال | الأثر |
  /// |---|---|
  /// | قبِلها الخادم | تُحذف من الطابور، ويُكتب مسارُها الخادميّ في صفّ drift، ويصير ملفُّها المحلّي نسختَه |
  /// | رفضها (404 · 422 · 403 · 5xx) | تُعزَل برسالتها كأيّ مرفوضة — طالبٌ لم يُنشئه `student.save` لأنه عُزل، أو صورةٌ لا تُقبل |
  /// | انقطعت الشبكة | يتوقّف ويُبقي الباقي لدورةٍ تالية — `upload_uuid` يجعل إعادةَ ما وصل بلا أثر |
  /// | دخولٌ منتهٍ أو حسابٌ مقفل | يُرمى كما في الدفعة، فيُخرج [SyncController] صاحبَه |
  Future<void> _pushMedia(List<String> opUuids) async {
    final media = _media;

    if (media == null) {
      return;
    }

    for (final opUuid in opUuids) {
      // تُقرأ ثانيةً لا تؤخذ من القائمة: الشاشةُ قد تستبدلها بقرارٍ أحدث أثناء رفع ما قبلها.
      final row = await (_db.select(_db.pendingOperations)
            ..where((t) => t.opUuid.equals(opUuid) & t.failedReason.isNull()))
          .getSingleOrNull();

      if (row == null) {
        continue;
      }

      final payload = MediaOperations.payloadOf(row);
      final target = MediaTarget.fromKey(payload['target'] as String?);
      final targetUuid = payload['target_uuid'] as String?;

      if (target == null || targetUuid == null) {
        await _isolate(opUuid, 'عمليةُ صورةٍ لا يُعرف صاحبُها.');
        continue;
      }

      final String? serverPath;
      try {
        serverPath = row.type == MediaOperations.upload
            ? await _upload(media, target, targetUuid, payload)
            : await _remove(target, targetUuid);
      } on _MissingMediaFile {
        await _isolate(opUuid, 'ملفُّ الصورة لم يعد على هذا الجهاز — اخترها ثانيةً.');
        continue;
      } on DioException catch (e) {
        final api = e.error;

        if (api is! ApiException) {
          return;
        }

        if (api is UnauthenticatedException || api is AccountLockedException) {
          rethrow;
        }

        await _isolate(opUuid, _mediaFailure(api));
        continue;
      }

      // رفعٌ قُبل بلا مسار — خادمٌ لا يعرف هذا العقد: لا يُكتب `null` فوق الصورة كأنها حُذفت.
      if (row.type == MediaOperations.upload && serverPath == null) {
        await _isolate(opUuid, 'لم يُعِد الخادمُ مسارَ الصورة — حدّث الخادم ثم أعد المحاولة.');
        continue;
      }

      await _settleMedia(media, row, target, targetUuid, payload, serverPath);
    }
  }

  Future<String?> _upload(MediaStore media, MediaTarget target, String uuid, Map<String, dynamic> payload) async {
    final file = payload['file'] as String?;
    final bytes = await media.read(file);

    if (bytes == null) {
      throw const _MissingMediaFile();
    }

    final png = file!.endsWith('.png');
    final image = MultipartFile.fromBytes(
      bytes,
      filename: png ? 'image.png' : 'image.jpg',
      contentType: DioMediaType('image', png ? 'png' : 'jpeg'),
    );
    final uploadUuid = payload['upload_uuid'] as String;

    final response = switch (target) {
      MediaTarget.student => await _apiClient.uploadStudentPhoto(uuid, image, uploadUuid),
      MediaTarget.teacher => await _apiClient.uploadTeacherPhoto(uuid, image, uploadUuid),
      MediaTarget.institute => await _apiClient.uploadInstituteLogo(image, uploadUuid),
    };

    final data = response.data is Map ? (response.data as Map)['data'] : null;

    return data is Map ? data[target.column] as String? : null;
  }

  Future<String?> _remove(MediaTarget target, String uuid) async {
    switch (target) {
      case MediaTarget.student:
        await _apiClient.deleteStudentPhoto(uuid);
      case MediaTarget.teacher:
        await _apiClient.deleteTeacherPhoto(uuid);
      case MediaTarget.institute:
        await _apiClient.deleteInstituteLogo();
    }

    return null;
  }

  /// صورةٌ قبِلها الخادم — ويُحسب حسابُ قرارٍ أحدث صُفّ أثناء رفعها: صفُّ drift يبقى على ما اختاره
  /// صاحبُ الجهاز آخراً، وتحمل العمليةُ الأحدث هذا المسارَ ليعود إليه العرضُ إن تُخلّي عنها.
  Future<void> _settleMedia(
    MediaStore media,
    PendingOperation row,
    MediaTarget target,
    String uuid,
    Map<String, dynamic> payload,
    String? serverPath,
  ) async {
    final local = payload['file'] as String?;

    if (local != null && serverPath != null) {
      await media.adopt(local, serverPath);
    }

    await _db.transaction(() async {
      await (_db.delete(_db.pendingOperations)..where((t) => t.opUuid.equals(row.opUuid))).go();

      final newer = await MediaOperations.pendingFor(_db, target, uuid);

      if (newer.isEmpty) {
        await MediaOperations.writeColumn(_db, target, uuid, serverPath);
        return;
      }

      await MediaOperations.rememberServerPath(_db, newer.first, serverPath);
    });
  }

  Future<void> _isolate(String opUuid, String reason) {
    return (_db.update(_db.pendingOperations)..where((t) => t.opUuid.equals(opUuid))).write(
      PendingOperationsCompanion(failedReason: Value(reason), failedAt: Value(DateTime.now())),
    );
  }

  /// رسالةُ الرفض كما يقرؤها صاحبُ الجهاز — وأوّلُ خطأ تحقّقٍ أوضحُ من «The given data was invalid».
  static String _mediaFailure(ApiException api) {
    if (api is ValidationException) {
      for (final messages in api.errors.values) {
        if (messages.isNotEmpty) {
          return messages.first;
        }
      }
    }

    if (api is ForbiddenException && api.message == 'Not found') {
      return 'لم يُعثر على صاحب الصورة على الخادم — لعلّ تسجيلَه لم يُقبل بعد.';
    }

    return api.message;
  }

  /// العملياتُ المعزولة — يقرؤها شريطُ المزامنة ليعرضها لصاحب الجهاز، متدفّقةً.
  Stream<List<PendingOperation>> watchFailedOperations() {
    return (_db.select(_db.pendingOperations)
          ..where((t) => t.failedReason.isNotNull())
          ..orderBy([(t) => OrderingTerm.asc(t.sequence)]))
        .watch();
  }

  /// إعادةُ محاولةٍ **بقرار صاحب الجهاز** — يرفع العزلَ فتعود العملية إلى الدفع
  /// بنفس `op_uuid`، وموضعُها في الطابور محفوظٌ بـ`sequence` فلا تسبق ما بُني
  /// عليها. تُستعمل بعد أن يُصلَح سببُ الرفض من سطحٍ آخر (حلقةٌ أُنشئت، دورٌ أُسند).
  Future<void> retryFailed([String? opUuid]) async {
    final query = _db.update(_db.pendingOperations)
      ..where((t) => opUuid == null ? t.failedReason.isNotNull() : t.opUuid.equals(opUuid));

    await query.write(const PendingOperationsCompanion(
      failedReason: Value(null),
      failedAt: Value(null),
    ));
  }

  /// التخلّي عن عمليةٍ معزولة — **الطريق الوحيد لحذفها**، وهو قرارٌ بشري صريح.
  ///
  /// وعمليةُ صورةٍ يُتخلّى عنها تُعيد العرضَ إلى ما على الخادم (`server_path`) وتحذف ملفَّها
  /// المحلّي — وإلا بقي الجهازُ يعرض صورةً لن تصل أحداً.
  Future<void> discardFailed(String opUuid) async {
    final row = await (_db.select(_db.pendingOperations)
          ..where((t) => t.opUuid.equals(opUuid) & t.failedReason.isNotNull()))
        .getSingleOrNull();

    if (row == null) {
      return;
    }

    final payload = MediaOperations.payloadOf(row);

    await _db.transaction(() async {
      await (_db.delete(_db.pendingOperations)..where((t) => t.opUuid.equals(opUuid))).go();

      final target = MediaTarget.fromKey(payload['target'] as String?);
      final uuid = payload['target_uuid'] as String?;

      if (!MediaOperations.isMedia(row.type) || target == null || uuid == null) {
        return;
      }

      if ((await MediaOperations.pendingFor(_db, target, uuid)).isEmpty) {
        await MediaOperations.writeColumn(_db, target, uuid, payload['server_path'] as String?);
      }
    });

    if (MediaOperations.isMedia(row.type)) {
      await _media?.discard(payload['file'] as String?);
    }
  }

  /// بند 3 و6 — السحب: يكرّر `sync/pull` حتى تعود `changes` فارغة، ويطبّق كل
  /// صفحة بترتيب `server_seq` تصاعدياً **قبل** طلب الصفحة التالية.
  Future<void> pull() async {
    var since = await _lastPulledSeq();

    while (true) {
      final response = await _apiClient.syncPull(since, _app, _deviceUuid);
      final body = response.data as Map<String, dynamic>;
      final changes = (body['changes'] as List<dynamic>? ?? []).cast<Map<String, dynamic>>();

      if (await _rebuildIfServerWentBack(body)) {
        since = 0;
        continue;
      }

      if (changes.isEmpty) {
        break;
      }

      final seq = body['server_seq'] as int? ?? since;

      // معاملةٌ لكل صفحة، والمؤشّرُ فيها: كتابةٌ واحدة على القرص بدل خمسمئة، وانقطاعٌ في منتصف
      // الصفحة لا يترك نصفَها مطبَّقاً والمؤشّرَ خلفه.
      await _db.transaction(() async {
        for (final change in changes) {
          await _applier.apply(
            tableName: change['table_name'] as String,
            operation: change['operation'] as String,
            rowUuid: change['row_uuid'] as String,
            payload: change['payload'] as Map<String, dynamic>?,
          );
        }

        await _saveLastPulledSeq(seq);
      });

      since = seq;
    }

    await _stampLastPulledAt();
  }

  /// الخادمُ رجع إلى نسخةٍ أقدم ممّا رآه الجهاز: مؤشّرُه أبعدُ من العدّاد (`resync`)، أو رُفع `sync_epoch`.
  ///
  /// يُعاد بناءُ المخزن من أوّله، **والطابورُ والمسودّاتُ باقيان**: هي كتاباتٌ لم تصل الخادمَ بعد.
  Future<bool> _rebuildIfServerWentBack(Map<String, dynamic> body) async {
    final epoch = body['sync_epoch'] as int?;

    if (epoch == null) {
      return false;
    }

    final seen = await _db.readAppState(_epochKey);
    final rebuild = body['resync'] == true || (seen != null && seen != '$epoch');

    if (rebuild) {
      await _db.clearSynced();
    }

    if (seen != '$epoch') {
      await _db.writeAppState(_epochKey, '$epoch');
    }

    return rebuild;
  }

  /// دورةٌ كاملة: دفعُ ما تراكم ثم سحبُ ما فات — بهذا الترتيب، فما دفعناه يعود
  /// إلينا في نفس السحب مُطبَّقاً كما حسمه الخادم.
  Future<void> sync() async {
    await push();
    await pull();
    await reconcile();
  }

  /// 🔄 1.5.0 — يطابق جداولَ الكشف بصورتها على الخادم (`sync/snapshot`): يكتب كلَّ صفٍّ فيها كما يكتبه
  /// السحب، ويحذف ما عنده ممّا ليس فيها.
  ///
  /// السحبُ تيّارُ تغييرات، وما فات الجهازَ منه لا يعود. فبقي على أجهزةٍ طالبٌ حُذف، وتسجيلٌ أُغلق بنقلٍ
  /// ما زال مفتوحاً: الطالبُ في كشف حلقته القديمة، والعدّادُ يقول غير ذلك. وهذه الجداول يكتبها الخادم
  /// وحده، فلا يُحذف بها شيءٌ كتبه الجهاز ولم يصل بعد.
  ///
  /// تجري بعد السحب، مرّةً كلَّ [reconcileEvery] ما لم يُطلب [force]. وفشلُها لا يُسقط المزامنة: تُعاد في
  /// الدورة التالية.
  Future<void> reconcile({bool force = false}) async {
    if (!force && !await _reconcileDue()) {
      return;
    }

    final snapshots = <String, List<Map<String, dynamic>>>{};

    try {
      for (final table in reconciledTables) {
        final response = await _apiClient.syncSnapshot(table);
        final body = response.data as Map<String, dynamic>;
        snapshots[table] = (body['rows'] as List<dynamic>? ?? []).cast<Map<String, dynamic>>();
      }
    } on DioException {
      return;
    } on ApiException {
      return;
    }

    await _db.transaction(() async {
      // الأبناءُ أوّلاً في الحذف، والآباءُ أوّلاً في الكتابة.
      for (final table in reconciledTables.reversed) {
        await _applier.retainOnly(table, {
          for (final row in snapshots[table]!) row['uuid'] as String,
        });
      }

      for (final table in reconciledTables) {
        for (final row in snapshots[table]!) {
          await _applier.apply(
            tableName: table,
            operation: 'update',
            rowUuid: row['uuid'] as String,
            payload: row,
          );
        }
      }
    });

    await _db.writeAppState(_reconciledKey, DateTime.now().toUtc().toIso8601String());
  }

  Future<bool> _reconcileDue() async {
    final last = DateTime.tryParse(await _db.readAppState(_reconciledKey) ?? '');

    return last == null || DateTime.now().toUtc().difference(last) >= reconcileEvery;
  }

  /// عددُ العمليات المنتظرة الإرسال، متدفّقاً — يغذّي مؤشّر المزامنة في الشاشات.
  ///
  /// 🔄 م.6.2: **بلا المعزولة.** «٣ عمليات بانتظار المزامنة» رقمٌ ينتظر صاحبُه أن
  /// يبلغ صفراً؛ ولو حُسبت فيه المعزولةُ لَبقي عالقاً بلا سبب ظاهر — وهي لها
  /// عدّادُها ورسالتُها ([watchFailedOperations]).
  Stream<int> watchPendingCount() {
    final total = _db.pendingOperations.opUuid.count();
    final query = _db.selectOnly(_db.pendingOperations)
      ..addColumns([total])
      ..where(_db.pendingOperations.failedReason.isNull());

    return query.watchSingle().map((row) => row.read(total) ?? 0);
  }

  /// زمنُ آخر سحبٍ ناجح لهذا الجهاز، متدفّقاً.
  Stream<DateTime?> watchLastPulledAt() {
    return (_db.select(_db.syncState)..where((t) => t.deviceUuid.equals(_deviceUuid)))
        .watchSingleOrNull()
        .map((row) => row?.lastPulledAt);
  }

  /// بند 4 — يُقرأ ويُكتب محلياً فقط، لا اعتماد على مؤشّر الخادم.
  Future<int> _lastPulledSeq() async {
    final row = await (_db.select(_db.syncState)
          ..where((t) => t.deviceUuid.equals(_deviceUuid)))
        .getSingleOrNull();

    return row?.lastPulledSeq ?? 0;
  }

  Future<void> _saveLastPulledSeq(int seq) async {
    await _db.into(_db.syncState).insertOnConflictUpdate(SyncStateCompanion.insert(
          deviceUuid: _deviceUuid,
          lastPulledSeq: Value(seq),
        ));
  }

  /// يُختَم بعد **اكتمال** السحب (الصفحة الفارغة) لا بعد كل صفحة: «آخر سحب ناجح»
  /// وعدٌ بأن الجهاز رأى كل ما عند الخادم، لا بأنه رأى بعضه.
  Future<void> _stampLastPulledAt() async {
    final now = Value(DateTime.now());

    // إدراجٌ لا تحديث: جهازٌ لم يجد شيئاً ليسحبه لم يكتب صفَّ sync_state أصلاً،
    // فالتحديث وحده يترك «آخر سحب» فارغاً إلى الأبد على معهدٍ هادئ.
    await _db.into(_db.syncState).insert(
          SyncStateCompanion.insert(deviceUuid: _deviceUuid, lastPulledAt: now),
          onConflict: DoUpdate((_) => SyncStateCompanion(lastPulledAt: now)),
        );
  }

  /// بند 10 — قفل الحساب: يمسح المخزن المحلي كاملاً ويصفّر `sync_state`.
  Future<void> handleAccountLocked() => _db.clearAll();
}

/// ملفُّ صورةٍ مصفوفةٍ اختفى من الجهاز — مجلّدٌ مُسح يدوياً. لا يصلحه التكرار، فتُعزل.
class _MissingMediaFile implements Exception {
  const _MissingMediaFile();
}
