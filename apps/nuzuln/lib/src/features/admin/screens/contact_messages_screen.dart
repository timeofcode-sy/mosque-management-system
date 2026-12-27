import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../../widgets/remote_list.dart';
import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/connected_action.dart';
import '../widgets/sync_bar.dart';

/// رسائلُ «تواصل معنا» من الموقع — لمن يُنشئ المعاهد، كطلبات التسجيل: تُقرأ وتُقيَّد حالتُها وتُحذف.
class ContactMessagesScreen extends StatefulWidget {
  const ContactMessagesScreen({super.key});

  @override
  State<ContactMessagesScreen> createState() => _ContactMessagesScreenState();
}

class _ContactMessagesScreenState extends State<ContactMessagesScreen> {
  ContactMessageStatus? _status;

  Future<void> _setStatus(BuildContext context, ContactMessage message, ContactMessageStatus status, VoidCallback reload) async {
    final ok = await runConnected(
      context,
      () => AppScope.of(context).admin.setContactMessageStatus(message.id, status),
      success: 'صارت الرسالة: ${status.label}.',
    );

    if (ok) {
      reload();
    }
  }

  Future<void> _delete(BuildContext context, ContactMessage message, VoidCallback reload) async {
    final confirmed = await confirmAction(
      context,
      title: 'حذف الرسالة',
      message: 'تُحذف رسالةُ «${message.name}» نهائياً.',
      confirmLabel: 'حذف',
      destructive: true,
    );

    if (!confirmed || !context.mounted) {
      return;
    }

    final ok = await runConnected(
      context,
      () => AppScope.of(context).admin.deleteContactMessage(message.id),
      success: 'حُذفت الرسالة.',
    );

    if (ok) {
      reload();
    }
  }

  @override
  Widget build(BuildContext context) {
    final admin = AppScope.of(context).admin;

    return Scaffold(
      appBar: AppBar(title: const Text('رسائل التواصل'), actions: const [PhoneSyncAction()]),
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
            child: Wrap(
              spacing: 8,
              children: [
                ChoiceChip(
                  label: const Text('الكل'),
                  selected: _status == null,
                  onSelected: (_) => setState(() => _status = null),
                ),
                for (final status in ContactMessageStatus.values)
                  ChoiceChip(
                    label: Text(status.label),
                    selected: _status == status,
                    onSelected: (_) => setState(() => _status = status),
                  ),
              ],
            ),
          ),
          Expanded(
            child: RemoteList<ContactMessage>(
              key: ValueKey(_status),
              load: (page) => admin.loadContactMessages(status: _status, page: page),
              emptyMessage: 'لا رسائل.',
              emptyIcon: NzIcons.envelope,
              itemBuilder: _card,
            ),
          ),
        ],
      ),
    );
  }

  Widget _card(BuildContext context, ContactMessage message, VoidCallback reload) {
    final theme = Theme.of(context);

    return Card(
      key: ValueKey('message-${message.id}'),
      margin: EdgeInsets.zero,
      child: Padding(
        padding: const EdgeInsetsDirectional.fromSTEB(16, 12, 8, 12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 6,
          children: [
            Row(
              children: [
                Expanded(child: Text(message.name, style: theme.textTheme.titleMedium)),
                StatusBadge(
                  message.status.label,
                  tone: switch (message.status) {
                    ContactMessageStatus.unread => StatusTone.warning,
                    ContactMessageStatus.read => StatusTone.info,
                    ContactMessageStatus.replied => StatusTone.success,
                  },
                ),
                RowActionsMenu(
                  actions: [
                    if ((message.email ?? '').isNotEmpty)
                      RowAction(
                        icon: NzIcons.send,
                        label: 'الرد بالبريد',
                        onPressed: () => openLink(context, 'mailto:${message.email}'),
                      ),
                    if ((message.phone ?? '').isNotEmpty)
                      RowAction(
                        icon: NzIcons.phone,
                        label: 'اتصال',
                        onPressed: () => openLink(context, 'tel:${message.phone}'),
                      ),
                    for (final status in ContactMessageStatus.values)
                      if (status != message.status)
                        RowAction(
                          icon: NzIcons.check,
                          label: 'اجعلها: ${status.label}',
                          onPressed: () => _setStatus(context, message, status, reload),
                        ),
                    RowAction(
                      icon: NzIcons.trash,
                      label: 'حذف',
                      destructive: true,
                      onPressed: () => _delete(context, message, reload),
                    ),
                  ],
                ),
              ],
            ),
            Text(message.subject, style: theme.textTheme.labelLarge),
            SelectableText(message.message),
            Text(
              [
                ?message.phone,
                ?message.email,
                if (message.createdAt != null) formatStamp(message.createdAt!),
                if (message.handler != null) 'تابعها ${message.handler}',
              ].join(' · '),
              style: theme.textTheme.bodySmall?.copyWith(color: context.nz.inkMuted),
            ),
          ],
        ),
      ),
    );
  }
}
