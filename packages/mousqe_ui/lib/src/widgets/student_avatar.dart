import 'package:flutter/widgets.dart';
import 'package:nuzul_ui/nuzul_ui.dart';

/// يحوّل مسارَ ملفٍّ مخزَّن (`students/abc.jpg`) إلى رابطه على الخادم الحالي، أو `null` إن لم يكن مسارٌ.
typedef MediaUrlResolver = String? Function(String? path);

/// يضع محوِّلَ روابط الصور فوق التطبيق كلِّه، فيصل كلُّ [StudentAvatar] إلى الخادم الذي يعمل عليه الجهاز
/// (الرئيسي أو المحلّي) بلا أن يحمل كلُّ ودجت عنوانَ الخادم.
///
/// يُمرَّر `endpoint.mediaUrl` نفسُه لا دالّةٌ جديدة في كل بناء — فلا يُعاد بناءُ الأبناء إلا إن تبدّل الخادم.
class MediaScope extends InheritedWidget {
  const MediaScope({super.key, required this.resolve, required super.child});

  final MediaUrlResolver resolve;

  static String? urlOf(BuildContext context, String? path) =>
      context.dependOnInheritedWidgetOfExactType<MediaScope>()?.resolve(path);

  @override
  bool updateShouldNotify(MediaScope oldWidget) => oldWidget.resolve != resolve;
}

/// صورةُ طالبٍ في السداسيّ الأخضر، والأيقونةُ الافتراضيّةُ حين لا صورةَ له أو يتعذّر تحميلُها.
class StudentAvatar extends StatelessWidget {
  const StudentAvatar({super.key, this.photoPath, this.size = 44});

  final String? photoPath;
  final double size;

  @override
  Widget build(BuildContext context) =>
      NzHexAvatar(size: size, imageUrl: MediaScope.urlOf(context, photoPath));
}
