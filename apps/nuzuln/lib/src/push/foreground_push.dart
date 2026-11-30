import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/material.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

/// ✅ 2026-11-30 — الإشعارُ الذي يصل والتطبيقُ مفتوح.
///
/// أندرويد يعرض إشعاراتِ FCM في شريط الإشعارات والتطبيقُ مغلقٌ أو في الخلفية، ويصمت عنها والتطبيقُ أمام صاحبه:
/// فتضيع رسالةُ الغياب أو الإعلان وهو ينظر إلى الشاشة. فتُعرض هنا شريطاً أسفل الشاشة بعنوانها ونصّها، من رسول
/// الرسائل الجذر ([appMessenger]) لا من شاشةٍ بعينها — تصل أيّاً كانت الشاشةُ المفتوحة.
final GlobalKey<ScaffoldMessengerState> appMessenger = GlobalKey<ScaffoldMessengerState>();

/// يبدأ الاستماع بعد تهيئة Firebase. وفشلُه لا يُسقط التطبيق: الإشعارُ ميزةٌ فوق الوظيفة.
void listenForForegroundPush() {
  try {
    FirebaseMessaging.onMessage.listen(showForegroundPush);
  } on Object catch (error) {
    debugPrint('تعذّر الاستماع للإشعارات والتطبيق مفتوح: $error');
  }
}

/// يعرض الإشعارَ شريطاً — وما لا عنوانَ له ولا نصّ (رسالةُ بياناتٍ صامتة) لا يُعرض.
void showForegroundPush(RemoteMessage message) {
  final title = message.notification?.title?.trim() ?? '';
  final body = message.notification?.body?.trim() ?? '';

  if (title.isEmpty && body.isEmpty) {
    return;
  }

  appMessenger.currentState
    ?..hideCurrentSnackBar()
    ..showSnackBar(
      SnackBar(
        key: const ValueKey('foreground-push'),
        duration: const Duration(seconds: 6),
        behavior: SnackBarBehavior.floating,
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 2,
          children: [
            if (title.isNotEmpty) Text(title, style: NzType.label.copyWith(fontWeight: FontWeight.w700, color: Colors.white)),
            if (body.isNotEmpty) Text(body, maxLines: 3, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white)),
          ],
        ),
      ),
    );
}
