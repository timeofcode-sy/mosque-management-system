import 'dart:async';

import 'package:drift/drift.dart';

import 'database.dart';

/// قراءةٌ حيّة: تُقرأ [read] عند الاستماع، ثم كلّما تغيّر المخزن.
///
/// شاشاتُنا تقرأ من خمسة جداول أو ستة لا يتتبّعها `select` واحد، فالتغييرُ إشارةٌ والقراءةُ كاملةٌ بعده. وكان ذلك
/// `await for` يقرأ مرّةً **لكل** إشارة: سحبٌ من مئة صفحة يصفّ مئة قراءةٍ كاملة لكل شاشةٍ مفتوحة، تجري واحدةً بعد
/// أخرى على خيط الواجهة وتبقى تجري بعد انتهاء السحب — وهو ما يُجمّد الهاتفَ الضعيف. فصار:
///
/// 1. **ما وصل أثناء قراءةٍ يُجمَع في واحدةٍ بعدها**: الأخيرةُ ترى كلَّ ما قبلها، فلا طابورَ من قراءاتٍ فات أوانُها.
/// 2. **القراءةُ الثقيلة تستريح بعدها** ([_restFactor] أضعاف زمنها، حتى [_maxRest])، فيبقى الخيطُ للّمس والرسم.
///    والخفيفةُ لا تنتظر: ما يكتبه صاحبُ الجهاز يظهر فوراً.
/// 3. **ختمُ «آخر مزامنة» لا يوقظ أحداً**: دورةٌ كلَّ دقيقتين لم تأتِ بجديد كانت تعيد قراءة الشاشات كلِّها.
Stream<T> watchStore<T>(AppDatabase db, Future<T> Function() read) {
  late final StreamController<T> controller;
  StreamSubscription<Set<TableUpdate>>? changes;
  Timer? rest;
  var reading = false;
  var stale = false;

  Future<void> refresh() async {
    if (reading || rest != null || controller.isPaused) {
      stale = true;
      return;
    }

    reading = true;
    stale = false;
    final elapsed = Stopwatch()..start();

    try {
      final value = await read();

      if (controller.hasListener) {
        controller.add(value);
      }
    } on Object catch (error, trace) {
      if (controller.hasListener) {
        controller.addError(error, trace);
      }
    } finally {
      reading = false;
    }

    if (!controller.hasListener) {
      return;
    }

    if (elapsed.elapsed > _heavyRead) {
      final pause = elapsed.elapsed * _restFactor;

      rest = Timer(pause > _maxRest ? _maxRest : pause, () {
        rest = null;

        if (stale) {
          unawaited(refresh());
        }
      });
    } else if (stale) {
      unawaited(refresh());
    }
  }

  controller = StreamController<T>(
    onListen: () {
      // الاستماعُ قبل القراءة الأولى: تغييرٌ يقع أثناءها كان يفوت الشاشةَ حتى التغيير الذي يليه.
      changes = db.tableUpdates().listen((updates) {
        if (updates.any((update) => update.table != db.syncState.actualTableName)) {
          unawaited(refresh());
        }
      });
      unawaited(refresh());
    },
    onResume: () {
      if (stale) {
        unawaited(refresh());
      }
    },
    onCancel: () {
      rest?.cancel();
      rest = null;

      return changes?.cancel();
    },
  );

  return controller.stream;
}

/// ما تجاوزه من القراءات ثقيلٌ يستحقّ راحةً بعده.
const _heavyRead = Duration(milliseconds: 60);

const _restFactor = 4;

/// أقصى ما تتأخّر شاشةٌ عن آخر تغيير.
const _maxRest = Duration(seconds: 3);
