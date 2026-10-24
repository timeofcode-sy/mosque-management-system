import 'dart:ui' as ui;

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

/// يحوّل مسارَ ملفٍّ مخزَّن (`students/abc.jpg`) إلى رابطه على الخادم الحالي، أو `null` إن لم يكن مسارٌ.
typedef MediaUrlResolver = String? Function(String? path);

/// بايتاتُ صورةٍ بمسارها — من الجهاز أو من نسخةٍ محفوظة أو من الخادم (`MediaStore.read` في mousqe_core)،
/// و`null` لصورةٍ لا تُبلغ الآن.
typedef MediaBytesLoader = Future<Uint8List?> Function(String path);

/// يضع محوِّلَ روابط الصور فوق التطبيق كلِّه، فيصل كلُّ [StudentAvatar] إلى الخادم الذي يعمل عليه الجهاز
/// (الرئيسي أو المحلّي) بلا أن يحمل كلُّ ودجت عنوانَ الخادم.
///
/// و[load] — حين يُمرَّر — يجعل الصورَ تُقرأ من مخزن الجهاز قبل الشبكة: صورةٌ التُقطت ولم تُرفع
/// (`local:…`)، وصورةٌ رُئيت مرّةً فحُفظت، تظهران كلتاهما والشبكةُ مقطوعة. وبدونه تُجلب من الخادم كما كانت.
///
/// يُمرَّر `endpoint.mediaUrl` نفسُه لا دالّةٌ جديدة في كل بناء — فلا يُعاد بناءُ الأبناء إلا إن تبدّل الخادم.
class MediaScope extends InheritedWidget {
  const MediaScope({super.key, required this.resolve, this.load, required super.child});

  final MediaUrlResolver resolve;
  final MediaBytesLoader? load;

  static String? urlOf(BuildContext context, String? path) =>
      context.dependOnInheritedWidgetOfExactType<MediaScope>()?.resolve(path);

  /// صورةُ [path] جاهزةً لـ`Image` — من المخزن إن وُجد، وإلا من رابطها — و`null` لمسارٍ فارغ.
  static ImageProvider? imageOf(BuildContext context, String? path) {
    final trimmed = path?.trim() ?? '';

    if (trimmed.isEmpty) {
      return null;
    }

    final scope = context.dependOnInheritedWidgetOfExactType<MediaScope>();
    final load = scope?.load;

    if (load != null) {
      return MediaImage(trimmed, load);
    }

    final url = scope?.resolve(trimmed);

    return url == null ? null : NetworkImage(url);
  }

  @override
  bool updateShouldNotify(MediaScope oldWidget) => oldWidget.resolve != resolve || oldWidget.load != load;
}

/// صورةٌ بمسارها تُقرأ بـ[MediaBytesLoader] — فتعرض `Image` ما على الجهاز قبل ما على الخادم.
///
/// والمفتاحُ المسارُ وحده: الخادمُ يسمّي كلَّ صورةٍ جديدة باسمٍ جديد، فلا يعرض الكاشُ صورةً قديمة
/// تحت مسارٍ تغيّر ملفُّه. وصورةٌ لا تُبلغ ترمي، فيعرض `errorBuilder` الأيقونةَ الافتراضية، ولا
/// يحفظ كاشُ الصور الفشل — فتُعاد المحاولةُ عند البناء التالي.
@immutable
class MediaImage extends ImageProvider<MediaImage> {
  const MediaImage(this.path, this.loader);

  final String path;
  final MediaBytesLoader loader;

  @override
  Future<MediaImage> obtainKey(ImageConfiguration configuration) => SynchronousFuture<MediaImage>(this);

  @override
  ImageStreamCompleter loadImage(MediaImage key, ImageDecoderCallback decode) {
    return MultiFrameImageStreamCompleter(
      codec: _load(key, decode),
      scale: 1,
      debugLabel: key.path,
    );
  }

  Future<ui.Codec> _load(MediaImage key, ImageDecoderCallback decode) async {
    final bytes = await key.loader(key.path);

    if (bytes == null || bytes.isEmpty) {
      throw StateError('الصورة غير متاحة الآن: ${key.path}');
    }

    return decode(await ui.ImmutableBuffer.fromUint8List(bytes));
  }

  @override
  bool operator ==(Object other) =>
      other is MediaImage && other.path == path && other.loader == loader;

  @override
  int get hashCode => Object.hash(path, loader);

  @override
  String toString() => '${objectRuntimeType(this, 'MediaImage')}("$path")';
}

/// صورةُ طالبٍ (أو أستاذٍ بـ[icon] آخر) في السداسيّ الأخضر، والأيقونةُ الافتراضيّةُ حين لا صورةَ له أو يتعذّر تحميلُها.
class StudentAvatar extends StatelessWidget {
  const StudentAvatar({super.key, this.photoPath, this.size = 44, this.icon = NzIcons.students});

  final String? photoPath;
  final double size;
  final String icon;

  @override
  Widget build(BuildContext context) =>
      NzHexAvatar(size: size, icon: icon, image: MediaScope.imageOf(context, photoPath));
}
