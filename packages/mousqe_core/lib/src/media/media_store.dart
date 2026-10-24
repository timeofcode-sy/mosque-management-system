import 'dart:async';
import 'dart:io';
import 'dart:typed_data';

import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';
import 'package:uuid/uuid.dart';

/// يحوّل مسارَ ملفٍّ مخزَّن على الخادم (`students/abc.jpg`) إلى رابطه — `ServerEndpoint.mediaUrl`.
typedef MediaUrlOf = String? Function(String? path);

/// الصورُ على الجهاز: ما التُقط ولم يُرفع بعد، ونسخةٌ من كل صورةٍ جُلبت من الخادم.
///
/// **لماذا مخزنٌ لا `Image.network`؟** الصورُ ملفّاتٌ على الخادم لا صفوفٌ في drift، فكانت تختفي
/// بانقطاع الشبكة — وبرنامجُ الإدارة يعمل أوف-لاين بكل ما سواها. فصار لكل مسارٍ ملفُّه هنا:
///
/// | المسار | من أين | ومتى يُحذف |
/// |---|---|---|
/// | `local:<uuid>.jpg` | صورةٌ التُقطت على الجهاز وتنتظر دورَها في الطابور | حين تُرفع (فتنتقل إلى النسخ) أو يُتخلّى عنها |
/// | `students/<name>.jpg` | نسخةُ ما على الخادم، تُجلب مرّةً عند أوّل عرض | لا يُحذف: اسمُ الملفّ لا يتكرّر لصورتين |
///
/// والنسخةُ لا تتقادم: الخادمُ يسمّي كلَّ صورةٍ باسمٍ جديد ([ReplaceStoredImage] على الخادم)،
/// فصورةٌ مستبدَلة مسارٌ آخر لا ملفٌّ تغيّر تحت مساره.
class MediaStore {
  MediaStore({
    required Future<Directory> Function() root,
    required MediaUrlOf urlOf,
    Duration timeout = const Duration(seconds: 10),
  })  : _root = root,
        _urlOf = urlOf,
        _timeout = timeout;

  /// المخزنُ في مجلّد بيانات التطبيق (`<support>/media`) — لا في «المستندات» التي يفتحها صاحبُ
  /// الجهاز على ويندوز، ولا في الذاكرة المؤقتة التي يمسحها النظامُ متى شاء.
  factory MediaStore.inSupportDirectory({required MediaUrlOf urlOf}) {
    Directory? root;

    return MediaStore(
      root: () async => root ??= Directory(p.join((await getApplicationSupportDirectory()).path, 'media')),
      urlOf: urlOf,
    );
  }

  final Future<Directory> Function() _root;
  final MediaUrlOf _urlOf;
  final Duration _timeout;

  /// بادئةُ ما على الجهاز وحده — لا يبدأ بها مسارٌ خادمي (`students/` · `teachers/` · `institutes/`).
  static const String localPrefix = 'local:';

  static const _uuid = Uuid();

  /// تنزيلٌ واحد لكل مسار: عشرون صورةً مصغّرة لطالبٍ واحد في كشفين لا تُنزّل عشرين مرّة.
  final Map<String, Future<Uint8List?>> _inFlight = {};

  /// مسارٌ فشل تنزيلُه — لا يُعاد طلبُه قبل مهلته، وإلا طرقت كلُّ إعادة بناءٍ أوف-لاين الشبكةَ.
  final Map<String, DateTime> _failedAt = {};

  static const Duration _retryAfter = Duration(seconds: 30);

  static bool isLocal(String? path) => path != null && path.startsWith(localPrefix);

  /// يكتب صورةً التُقطت على الجهاز ويعيد مسارَها المحلّي (`local:<uuid>.<extension>`).
  Future<String> stage(Uint8List bytes, {required String extension}) async {
    final name = '${_uuid.v4()}.$extension';
    final file = (await _fileOf('$localPrefix$name'))!;

    await file.parent.create(recursive: true);
    await file.writeAsBytes(bytes, flush: true);

    return '$localPrefix$name';
  }

  /// بايتاتُ الصورة: المحلّيةُ من ملفّها، والخادميةُ من نسختها وإلا من الخادم (ثم تُنسخ) — و`null`
  /// لمسارٍ فارغ، أو صورةٍ لا تُبلغ (لا شبكة ولا نسخة)، فتعرض الشاشةُ أيقونتَها الافتراضية.
  Future<Uint8List?> read(String? path) async {
    final trimmed = path?.trim() ?? '';

    if (trimmed.isEmpty) {
      return null;
    }

    final file = await _fileOf(trimmed);

    if (file != null && await file.exists()) {
      return file.readAsBytes();
    }

    if (isLocal(trimmed) || file == null) {
      return null;
    }

    final failed = _failedAt[trimmed];
    if (failed != null && DateTime.now().difference(failed) < _retryAfter) {
      return null;
    }

    return _inFlight[trimmed] ??= _download(trimmed, file).whenComplete(() => _inFlight.remove(trimmed));
  }

  /// صورةٌ رُفعت: ملفُّها المحلّي يصير نسخةَ مسارها الخادمي، فلا تُنزَّل ثانيةً لتُعرض.
  Future<void> adopt(String localPath, String serverPath) async {
    final local = await _fileOf(localPath);
    final cached = await _fileOf(serverPath);

    if (local == null || cached == null || !await local.exists()) {
      return;
    }

    await cached.parent.create(recursive: true);

    try {
      await local.rename(cached.path);
    } on FileSystemException {
      // مجلّدان على قرصين (نادر) — نسخٌ ثم حذف.
      await local.copy(cached.path);
      await local.delete();
    }
  }

  /// يحذف صورةً محلّيةً تُخلّي عنها — والخادميةُ لا تُمسّ.
  Future<void> discard(String? path) async {
    if (!isLocal(path)) {
      return;
    }

    final file = await _fileOf(path!);

    if (file != null && await file.exists()) {
      await file.delete();
    }
  }

  Future<Uint8List?> _download(String path, File target) async {
    final url = _urlOf(path);

    if (url == null) {
      return null;
    }

    final client = HttpClient()..connectionTimeout = _timeout;

    try {
      final request = await client.getUrl(Uri.parse(url)).timeout(_timeout);
      final response = await request.close().timeout(_timeout);

      if (response.statusCode != HttpStatus.ok) {
        _failedAt[path] = DateTime.now();
        return null;
      }

      final builder = BytesBuilder(copy: false);

      await for (final chunk in response.timeout(_timeout)) {
        builder.add(chunk);
      }

      final bytes = builder.takeBytes();

      // صفحةُ خطأ HTML بحالة 200 لا تُخزَّن صورةً.
      if (!isImage(bytes)) {
        _failedAt[path] = DateTime.now();
        return null;
      }

      await target.parent.create(recursive: true);
      await target.writeAsBytes(bytes, flush: true);
      _failedAt.remove(path);

      return bytes;
    } on Exception {
      // انقطاعُ شبكة، أو مهلة، أو عنوانٌ معطوب — كلُّها «لا صورة الآن».
      _failedAt[path] = DateTime.now();
      return null;
    } finally {
      client.close(force: true);
    }
  }

  /// ملفُّ المسار تحت جذر المخزن — و`null` لمسارٍ يحاول الخروج منه (`..`) أو رابطٍ كامل.
  Future<File?> _fileOf(String path) async {
    final root = await _root();

    if (isLocal(path)) {
      final name = path.substring(localPrefix.length);

      return _safe(name) ? File(p.join(root.path, 'outbox', name)) : null;
    }

    if (path.contains('://') || !_safe(path)) {
      return null;
    }

    return File(p.joinAll([root.path, 'cache', ...path.split('/').where((part) => part.isNotEmpty)]));
  }

  static bool _safe(String path) =>
      path.isNotEmpty && !path.split(RegExp(r'[/\\]')).any((part) => part == '..');

  /// JPEG أو PNG أو WebP أو GIF — بتوقيع الملفّ لا بامتداده.
  static bool isImage(Uint8List bytes) {
    if (bytes.length < 12) {
      return false;
    }

    final jpeg = bytes[0] == 0xFF && bytes[1] == 0xD8;
    final png = bytes[0] == 0x89 && bytes[1] == 0x50 && bytes[2] == 0x4E && bytes[3] == 0x47;
    final gif = bytes[0] == 0x47 && bytes[1] == 0x49 && bytes[2] == 0x46;
    final webp = bytes[0] == 0x52 && bytes[1] == 0x49 && bytes[2] == 0x46 && bytes[3] == 0x46 &&
        bytes[8] == 0x57 && bytes[9] == 0x45 && bytes[10] == 0x42 && bytes[11] == 0x50;

    return jpeg || png || gif || webp;
  }
}
