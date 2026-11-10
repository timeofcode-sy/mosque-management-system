import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../config.dart';
import '../di/accounts.dart';

/// صفةُ الحساب بالعربية — تحت اسمه في القائمة.
String surfaceLabel(String? surface) => surface == null ? '' : Surface.label(surface);

/// بندُ «تبديل الحساب» في «المزيد» — `null` حين لا [AccountsScope] (الاختبارات).
VoidCallback? accountsAction(BuildContext context) {
  final accounts = AccountsScope.maybeOf(context);

  return accounts == null ? null : () => showAccountsSheet(context, accounts);
}

/// الحساباتُ المحفوظة سوى العامل.
int otherAccountsOf(BuildContext context) => AccountsScope.maybeOf(context)?.others.length ?? 0;

/// قائمةُ الحسابات المحفوظة على الجهاز — 🔄 1.2.0: لمسةٌ تبدّل بلا خروج، و«إضافة حساب» يفتح الدخول.
Future<void> showAccountsSheet(BuildContext context, AccountSwitcher accounts) {
  // ورقةٌ على الهاتف، وحوارٌ وسطَ النافذة على الحاسوب (🔄 1.3.0).
  return showAdaptiveSheet<void>(
    context: context,
    useRootNavigator: true,
    builder: (sheet) {
      final c = sheet.nz;

      return SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(NzSpace.s4, 0, NzSpace.s4, NzSpace.s4),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text('الحسابات على هذا الجهاز', style: NzType.title.copyWith(color: c.ink)),
              const SizedBox(height: NzSpace.s2),
              for (final account in accounts.accounts)
                AccountTile(
                  account: account,
                  active: account.id == accounts.currentId,
                  onTap: account.id == accounts.currentId
                      ? () => Navigator.of(sheet).pop()
                      : () {
                          Navigator.of(sheet).pop();
                          accounts.switchTo(account.id);
                        },
                ),
              const Divider(height: NzSpace.s5),
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: CircleAvatar(
                  backgroundColor: c.surfaceSunken,
                  foregroundColor: c.ink,
                  child: const NzIcon(NzIcons.userPlus, size: 22),
                ),
                title: const Text('إضافة حساب'),
                subtitle: Text(
                  'يبقى هذا الحساب محفوظاً، وتعود إليه من هنا بلا كلمة مرور',
                  style: NzType.caption.copyWith(color: c.inkMuted),
                ),
                onTap: () {
                  Navigator.of(sheet).pop();
                  accounts.addAccount();
                },
              ),
            ],
          ),
        ),
      );
    },
  );
}

/// صفُّ حسابٍ محفوظ: الاسمُ، وتحته المعهدُ والصفة، وعلامةُ العامل.
class AccountTile extends StatelessWidget {
  const AccountTile({super.key, required this.account, required this.onTap, this.active = false});

  final SavedAccount account;
  final bool active;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final details = [
      if (account.institute case final String institute when institute.isNotEmpty) institute,
      if (surfaceLabel(account.surface) case final String role when role.isNotEmpty) role,
      if (account.needsSignIn) 'يحتاج دخولاً',
    ].join(' · ');

    return ListTile(
      contentPadding: EdgeInsets.zero,
      leading: CircleAvatar(
        backgroundColor: active ? c.bronzeSoft : c.surfaceSunken,
        foregroundColor: active ? c.bronzeInk : c.ink,
        child: const NzIcon(NzIcons.user, size: 22),
      ),
      title: Text(account.name.isEmpty ? (account.username ?? 'حساب') : account.name),
      subtitle: details.isEmpty ? null : Text(details, style: NzType.caption.copyWith(color: c.inkMuted)),
      trailing: active ? NzIcon(NzIcons.check, size: 20, color: c.success, semanticLabel: 'الحساب الحالي') : null,
      onTap: onTap,
    );
  }
}
