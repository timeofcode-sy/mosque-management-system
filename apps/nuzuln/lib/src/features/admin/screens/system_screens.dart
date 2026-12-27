import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../../widgets/remote_list.dart';
import '../di/app_scope.dart';
import '../widgets/connected_action.dart';
import '../widgets/sync_bar.dart';
import 'library/library_common.dart';

/// أدواتُ المبرمج (`system.debug`) كشاشاتها في الموقع: الأجهزةُ وسجلُّ التغييرات وإصداراتُ التطبيقات.
class DevicesScreen extends StatelessWidget {
  const DevicesScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final admin = AppScope.of(context).admin;

    return Scaffold(
      appBar: AppBar(title: const Text('الأجهزة'), actions: const [PhoneSyncAction()]),
      body: RemoteList<SyncedDevice>(
        load: (page) => admin.loadDevices(page: page),
        emptyMessage: 'لا أجهزة بعد.',
        emptyIcon: NzIcons.phone,
        itemBuilder: (context, device, _) => Card(
          margin: EdgeInsets.zero,
          child: ListTile(
            leading: NzIcon(device.platform == 'windows' ? NzIcons.desktop : NzIcons.phone),
            title: Text(device.user ?? 'بلا صاحب'),
            subtitle: Text(
              [
                [device.app, ?device.model, ?device.osVersion].join(' · '),
                if (device.appVersion != null)
                  'الإصدار ${device.appVersion}${device.appBuild == null ? '' : ' (${device.appBuild})'}',
                device.lastPulledAt == null ? 'لم يزامن بعد' : 'آخر مزامنة ${formatStamp(device.lastPulledAt!)}',
                if (device.pendingOps > 0 || device.failedOps > 0)
                  'معلّقة ${device.pendingOps} · مرفوضة ${device.failedOps}',
              ].join('\n'),
            ),
          ),
        ),
      ),
    );
  }
}

class ChangeLogScreen extends StatefulWidget {
  const ChangeLogScreen({super.key});

  @override
  State<ChangeLogScreen> createState() => _ChangeLogScreenState();
}

class _ChangeLogScreenState extends State<ChangeLogScreen> {
  static const _operations = {null: 'الكل', 'create': 'إضافة', 'update': 'تعديل', 'delete': 'حذف'};

  String? _operation;

  @override
  Widget build(BuildContext context) {
    final admin = AppScope.of(context).admin;

    return Scaffold(
      appBar: AppBar(title: const Text('سجل التغييرات'), actions: const [PhoneSyncAction()]),
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
            child: Wrap(
              spacing: 8,
              children: [
                for (final MapEntry(:key, :value) in _operations.entries)
                  ChoiceChip(
                    label: Text(value),
                    selected: _operation == key,
                    onSelected: (_) => setState(() => _operation = key),
                  ),
              ],
            ),
          ),
          Expanded(
            child: RemoteList<ChangeLogEntry>(
              key: ValueKey('log-$_operation'),
              load: (page) => admin.loadChangeLog(operation: _operation, page: page),
              emptyMessage: 'لا تغييرات.',
              itemBuilder: (context, entry, _) => Card(
                margin: EdgeInsets.zero,
                child: ListTile(
                  title: Text('${entry.what}: ${entry.subject}'),
                  subtitle: Text(
                    [
                      entry.actor ?? 'النظام',
                      entry.origin,
                      ?entry.institute,
                      if (entry.createdAt != null) formatStamp(entry.createdAt!),
                    ].join(' · '),
                  ),
                  trailing: StatusBadge(
                    entry.operationLabel,
                    tone: switch (entry.operation) {
                      'create' => StatusTone.success,
                      'delete' => StatusTone.danger,
                      _ => StatusTone.info,
                    },
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// إصداراتُ التطبيقات: ما نُشر وما لم يُنشر، ونشرُه أو سحبُه بتأكيد. ورفعُ الملفّ من الموقع.
class AppReleasesScreen extends StatelessWidget {
  const AppReleasesScreen({super.key});

  Future<void> _toggle(BuildContext context, PublishedRelease release, VoidCallback reload) async {
    final publish = release.publishedAt == null;
    final confirmed = await confirmAction(
      context,
      title: publish ? 'نشر الإصدار' : 'سحب الإصدار',
      message: publish
          ? 'يُعرض ${release.version} على أجهزة «${release.target}» عند فتح التطبيق'
              '${release.isMandatory ? '، وهو إلزاميّ فلا تعمل النسخ الأقدم حتى تُحدَّث' : ''}.'
          : 'لا يعود ${release.version} يُعرض على الأجهزة التي لم تُحدَّث.',
      confirmLabel: publish ? 'نشر' : 'سحب',
      destructive: !publish,
    );

    if (!confirmed || !context.mounted) {
      return;
    }

    final ok = await runConnected(
      context,
      () => AppScope.of(context).admin.publishAppRelease(release.uuid, published: publish),
      success: publish ? 'نُشر الإصدار.' : 'سُحب الإصدار.',
    );

    if (ok) {
      reload();
    }
  }

  @override
  Widget build(BuildContext context) {
    final admin = AppScope.of(context).admin;

    return Scaffold(
      appBar: AppBar(title: const Text('إصدارات التطبيقات'), actions: const [PhoneSyncAction()]),
      body: LibraryOnline<List<PublishedRelease>>(
        load: admin.loadAppReleases,
        builder: (context, releases, reload) => ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
          children: [
            const Padding(padding: EdgeInsets.only(bottom: 12), child: Text('رفعُ ملفّ إصدارٍ جديد يكون من الموقع.')),
            if (releases.isEmpty) const EmptyState(message: 'لا إصدارات بعد.', icon: NzIcons.download),
            for (final release in releases)
              Card(
                margin: const EdgeInsets.only(bottom: 8),
                child: SwitchListTile(
                  key: ValueKey('release-${release.uuid}'),
                  value: release.publishedAt != null,
                  onChanged: (_) => _toggle(context, release, reload),
                  title: Text('${release.target} ${release.version} (${release.build})'),
                  subtitle: Text(
                    [
                      release.publishedAt == null ? 'غير منشور' : 'نُشر ${formatStamp(release.publishedAt!)}',
                      if (release.isMandatory) 'إلزاميّ',
                      if ((release.title ?? '').isNotEmpty) release.title!,
                      if ((release.notes ?? '').isNotEmpty) release.notes!,
                    ].join('\n'),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
