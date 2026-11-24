import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../config.dart';
import '../di/accounts.dart';
import '../di/app_scope.dart';
import 'accounts_sheet.dart';

/// الدخولُ الواحد للأسطح الثلاثة — والاستمارةُ نفسُها في `mousqe_ui` ([LoginForm]).
///
/// السطحُ لا يُستنتج من بادئة اسم المستخدم: الخادمُ يردّ أدوارَ الحساب مع
/// التوكن، و[SessionController] يحسمه منها. وحسابٌ يحمل أكثرَ من دورٍ يُسأل هنا.
class LoginScreen extends StatelessWidget {
  const LoginScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final session = NuzulScope.of(context).session;
    final accounts = AccountsScope.maybeOf(context);
    // 🔄 1.2.0 — حساباتٌ محفوظة على الجهاز: «رجوع» لمن فتح الدخولَ ليضيف حساباً، وقائمتُها لمن
    // وصل هنا بعد خروجٍ أو إقفال فيعود إلى أحدها بلا كلمة مرور.
    final saved = accounts?.others ?? const <SavedAccount>[];
    // 🔄 1.3.0 — حسابٌ محفوظ انتهت جلستُه: اسمُه معبّأ، وطابورُه باقٍ حتى يدخل أو يُزيله بيده.
    final expired = accounts?.expired;

    return Scaffold(
      appBar: accounts != null && accounts.adding
          ? AppBar(
              title: const Text('إضافة حساب'),
              leading: BackButton(onPressed: accounts.cancelAdding),
            )
          : null,
      body: SafeArea(
        child: LoginForm(
          title: AppConfig.label,
          subtitle: expired == null
              ? 'سجّل الدخول باسم المستخدم الذي زوّدك به المعهد'
              : 'ادخل ثانيةً إلى ${expired.name.isEmpty ? 'حسابك' : expired.name} — ما لم يُرسل بعد باقٍ على الجهاز',
          initialUsername: expired?.username,
          notice: session.notice,
          errorMessageBuilder: _messageFor,
          onSubmit: (username, password) => session.signIn(
            username: username,
            password: password,
            chooseSurface: (candidates) => _chooseSurface(
              context,
              candidates,
              saved: accounts?.registry.surfacesOf(username) ?? const {},
            ),
          ),
        ),
      ),
      bottomNavigationBar: SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (accounts != null && expired != null)
              TextButton(
                onPressed: () => _confirmRemove(context, accounts),
                child: const Text('إزالة هذا الحساب من الجهاز'),
              ),
            // ✅ م.11.7 — «أنشئ معهدك مجاناً» على الخادم الرئيسي وحده: التسجيلُ في الموقع بحمايته كاملة (Turnstile)،
            // ثم يعود المديرُ فيدخل هنا باسمه وكلمته. وخادمُ المعهد المحلّي لا تسجيلَ فيه.
            if (NuzulScope.of(context).endpoint.usesPrimary && expired == null)
              TextButton.icon(
                key: const ValueKey('create-institute'),
                onPressed: () => launchUrl(
                  Uri.parse('https://${ServerEndpoint.primaryHost}/start'),
                  mode: LaunchMode.externalApplication,
                ),
                icon: const NzIcon(NzIcons.mosque, size: 18),
                label: const Text('ليس لمعهدك حسابٌ بعد؟ أنشئه مجاناً'),
              ),
            if (accounts != null && !accounts.adding && saved.isNotEmpty)
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: NzSpace.s4),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text('أو تابِع بحسابٍ محفوظ على هذا الجهاز', style: NzType.caption.copyWith(color: context.nz.inkMuted)),
                    for (final account in saved.take(3))
                      AccountTile(account: account, onTap: () => accounts.switchTo(account.id)),
                  ],
                ),
              ),
            const AboutLinks(app: AppConfig.about),
          ],
        ),
      ),
    );
  }

  /// الإزالةُ تمحو مخزنَ الحساب، فيُذكر قبلها ما لم يصل الخادمَ منه.
  static Future<void> _confirmRemove(BuildContext context, AccountSwitcher accounts) async {
    final pending = await accounts.pendingOperations();
    if (!context.mounted) {
      return;
    }

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('إزالة الحساب من الجهاز'),
        content: Text(
          pending == 0
              ? 'يُمحى الحسابُ وبياناتُه من هذا الجهاز، ويمكنك إضافتُه لاحقاً بكلمة المرور.'
              : 'على الجهاز $pending عملية لهذا الحساب لم تصل الخادم، وتضيع بإزالته. '
                  'ادخل بكلمة المرور لإرسالها، أو أزِله إن كنت متأكداً.',
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(dialog).pop(false), child: const Text('إلغاء')),
          TextButton(onPressed: () => Navigator.of(dialog).pop(true), child: const Text('إزالة')),
        ],
      ),
    );

    if (confirmed ?? false) {
      await accounts.removeCurrent();
    }
  }

  static String _messageFor(Object failure) => switch (failure) {
        AccountNotForThisApp(:final message) => message,
        SurfaceChoiceCancelled(:final message) => message,
        _ => fieldMessageFor(failure),
      };

  /// 🔄 1.3.0 — اسمُ دخولٍ محفوظٌ بصفةٍ يُضاف ثانيةً: ما لم يُحفظ من صفاته أوّلاً، والمحفوظةُ معلَّمة.
  static Future<String?> _chooseSurface(
    BuildContext context,
    List<String> candidates, {
    Set<String> saved = const {},
  }) {
    final ordered = [
      ...candidates.where((surface) => !saved.contains(surface)),
      ...candidates.where(saved.contains),
    ];

    return showDialog<String>(
      context: context,
      builder: (context) => SimpleDialog(
        title: const Text('الدخول بصفة'),
        children: [
          for (final surface in ordered)
            SimpleDialogOption(
              onPressed: () => Navigator.of(context).pop(surface),
              child: Text(
                saved.contains(surface) ? '${Surface.label(surface)} — محفوظ على الجهاز' : Surface.label(surface),
              ),
            ),
        ],
      ),
    );
  }
}
