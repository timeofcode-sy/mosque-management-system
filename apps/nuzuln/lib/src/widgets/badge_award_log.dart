import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import 'remote_list.dart';

/// سجلُّ منح الأوسمة: من نال ماذا ومتى ومن منحه، وسحبُ الوسام بتأكيد — كصفحته في الموقع.
///
/// للإدارة أوسمةُ المعهد كلِّه، وللأستاذ أوسمةُ طلاب حلقاته: الخادمُ يحصرها. والأستاذُ لا يسحب إلا ما منحه.
class BadgeAwardLogScreen extends StatelessWidget {
  const BadgeAwardLogScreen({super.key, required this.library});

  final LibraryRepository library;

  Future<void> _revoke(BuildContext context, BadgeAward award, VoidCallback reload) async {
    final messenger = ScaffoldMessenger.of(context);
    final confirmed = await confirmAction(
      context,
      title: 'سحب الوسام',
      message: 'يُسحب وسام «${award.badge.name}» من ${award.student ?? 'الطالب'} ويختفي من أوسمته.',
      confirmLabel: 'سحب',
      destructive: true,
    );

    if (!confirmed) {
      return;
    }

    try {
      await library.revoke(award.uuid);
      messenger.showSnackBar(const SnackBar(content: Text('سُحب الوسام.')));
      reload();
    } on Object catch (error) {
      messenger.showSnackBar(
        SnackBar(content: Text(isOffline(error) ? 'سحبُ الوسام يحتاج اتصالاً.' : messageFor(error))),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('سجل الأوسمة')),
      body: RemoteList<BadgeAward>(
        load: (page) => library.awardLog(page: page),
        emptyMessage: 'لم يُمنح وسامٌ بعد.',
        emptyIcon: NzIcons.medal,
        itemBuilder: (context, award, reload) => Card(
          key: ValueKey('award-${award.uuid}'),
          margin: EdgeInsets.zero,
          child: ListTile(
            leading: BadgeMedal(icon: award.badge.icon, tier: award.badge.tier, size: 40),
            title: Text(award.student ?? '—'),
            subtitle: Text(
              [
                award.badge.name,
                ?award.awardedOn,
                award.automatic ? 'مُنح آلياً' : 'منحه ${award.awardedBy ?? 'المعهد'}',
                ?award.note,
              ].join(' · '),
            ),
            trailing: !award.revocable ? null : IconButton(
              tooltip: 'سحب الوسام',
              icon: const NzIcon(NzIcons.trash, size: 18, semanticLabel: 'سحب الوسام'),
              onPressed: () => _revoke(context, award, reload),
            ),
          ),
        ),
      ),
    );
  }
}
