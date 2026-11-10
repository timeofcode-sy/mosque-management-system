import 'dart:io';

import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_installer/mousqe_installer.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';

import '../config.dart';
import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/sync_bar.dart';

/// النسخ الاحتياطية — تصديرُ قاعدة **الخادم** كاملةً، للمبرمج وحده (`system.debug`)،
/// كشاشتها في لوحة الويب.
///
/// حلّت محلَّ النسخ المحلّي لملفّ drift (م.6.6): مخزنُ الجهاز مرآةٌ لِما على الخادم،
/// ومصدرُ الحقيقة هو قاعدةُ الخادم — فهي ما يُنسخ.
///
/// «صدِّر نسخةً الآن» طلبان: الخادمُ يكتب الأرشيفَ (القاعدة ورفوعات المعاهد) ويعيد اسمَه،
/// ثم يُنزَّل إلى الجهاز — مجلّدُ التنزيلات على ويندوز، وقائمةُ المشاركة على أندرويد.
/// والقائمةُ تحته أرشيفاتُ مجلَّد النسخ على الخادم، ومعها النسخُ الليلية.
class ServerBackupsScreen extends StatefulWidget {
  const ServerBackupsScreen({super.key});

  @override
  State<ServerBackupsScreen> createState() => _ServerBackupsScreenState();
}

class _ServerBackupsScreenState extends State<ServerBackupsScreen> {
  Future<List<ServerBackup>>? _future;

  /// ما يجري الآن: `null` ⇒ لا شيء، وإلا وصفُه للزرّ.
  String? _busy;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _reload());
  }

  void _reload() {
    final deps = AppScope.of(context);

    setState(() {
      _future = deps.admin.loadServerBackups()..ignore();
    });
  }

  Future<void> _pull() {
    _reload();

    return _future!.then((_) {}, onError: (_) {});
  }

  Future<void> _export() async {
    final deps = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final errorColor = Theme.of(context).colorScheme.error;

    setState(() => _busy = 'جارٍ التصدير على الخادم…');

    try {
      final backup = await deps.admin.createServerBackup();

      if (mounted) {
        setState(() => _busy = 'جارٍ التنزيل…');
      }

      await _save(messenger, backup.name);
    } on Object catch (error) {
      messenger.showSnackBar(
        SnackBar(
          content: Text(isOffline(error) ? 'التصديرُ يحتاج اتصالاً.' : messageFor(error)),
          backgroundColor: errorColor,
        ),
      );
    } finally {
      if (mounted) {
        setState(() => _busy = null);
        _reload();
      }
    }
  }

  Future<void> _download(String name) async {
    final messenger = ScaffoldMessenger.of(context);
    final errorColor = Theme.of(context).colorScheme.error;

    setState(() => _busy = 'جارٍ التنزيل…');

    try {
      await _save(messenger, name);
    } on Object catch (error) {
      messenger.showSnackBar(
        SnackBar(
          content: Text(isOffline(error) ? 'التنزيلُ يحتاج اتصالاً.' : messageFor(error)),
          backgroundColor: errorColor,
        ),
      );
    } finally {
      if (mounted) {
        setState(() => _busy = null);
      }
    }
  }

  /// يُنزّل الأرشيف ويحفظه: في مجلّد التنزيلات على ويندوز، وبقائمة المشاركة على أندرويد —
  /// كصورة التقرير (`ReportImage.export`).
  Future<void> _save(ScaffoldMessengerState messenger, String name) async {
    final deps = AppScope.of(context);
    final bytes = await deps.admin.downloadServerBackup(name);

    if (FileSharer.supported) {
      final folder = Directory(p.join((await getTemporaryDirectory()).path, 'shared'));
      await folder.create(recursive: true);
      final file = File(p.join(folder.path, name));
      await file.writeAsBytes(bytes, flush: true);

      await const FileSharer().share(
        file.path,
        mimeType: 'application/zip',
        title: 'حفظ نسخة قاعدة البيانات',
      );

      return;
    }

    final folder = await getDownloadsDirectory() ?? await getApplicationDocumentsDirectory();
    final file = File(p.join(folder.path, name));
    await file.writeAsBytes(bytes, flush: true);

    messenger.showSnackBar(
      SnackBar(
        content: Text('حُفظت النسخة: ${file.path}'),
        action: Platform.isWindows
            ? SnackBarAction(
                label: 'إظهار',
                onPressed: () => Process.run('explorer.exe', ['/select,', file.path]),
              )
            : null,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final busy = _busy;

    return Scaffold(
      appBar: AppBar(
        title: const Text('النسخ الاحتياطية'),
        actions: [
          const PhoneSyncAction(),
          if (!AdminConfig.isPhone)
            IconButton(
              tooltip: 'تحديث',
              icon: const NzIcon(NzIcons.review),
              onPressed: _reload,
            ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _pull,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.fromLTRB(context.gutter(), 16, context.gutter(), 32),
          children: [
            Card(
              margin: EdgeInsets.zero,
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: 12,
                  children: [
                    Text('تصدير قاعدة البيانات الآن', style: theme.textTheme.titleMedium),
                    Text(
                      'أرشيف ZIP فيه قاعدة بيانات الخادم كاملةً ورفوعات المعاهد، يُكتب على الخادم '
                      'ثم يُنزَّل إلى هذا الجهاز. احفظه في مكانٍ آمن: فيه بيانات كل المعاهد.',
                      style: theme.textTheme.bodyMedium,
                    ),
                    FilledButton.icon(
                      key: const ValueKey('export-server-backup'),
                      onPressed: busy == null ? _export : null,
                      icon: busy == null
                          ? const NzIcon(NzIcons.download, size: 18)
                          : const SizedBox(
                              width: 16,
                              height: 16,
                              child: CircularProgressIndicator(strokeWidth: 2),
                            ),
                      label: Text(busy ?? 'صدِّر نسخةً الآن'),
                    ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 16),
            Text('النسخ على الخادم', style: theme.textTheme.titleMedium),
            const SizedBox(height: 8),
            FutureBuilder<List<ServerBackup>>(
              future: _future,
              builder: (context, snapshot) {
                if (snapshot.hasError) {
                  return EmptyState(
                    message: isOffline(snapshot.error!)
                        ? 'قائمةُ النسخ تحتاج اتصالاً.'
                        : messageFor(snapshot.error!),
                    icon: NzIcons.offline,
                    onRetry: _reload,
                  );
                }

                if (!snapshot.hasData) {
                  return const Padding(
                    padding: EdgeInsets.all(24),
                    child: Center(child: CircularProgressIndicator()),
                  );
                }

                final backups = snapshot.data!;

                if (backups.isEmpty) {
                  return const EmptyState(
                    message: 'لا توجد نسخ على الخادم بعد.',
                    icon: NzIcons.server,
                  );
                }

                return Column(
                  spacing: 8,
                  children: [
                    for (final backup in backups)
                      Card(
                        margin: EdgeInsets.zero,
                        child: ListTile(
                          leading: const NzIcon(NzIcons.archive),
                          title: Text(backup.name, textDirection: TextDirection.ltr, textAlign: TextAlign.start),
                          subtitle: Text(
                            [
                              _size(backup.bytes),
                              if (backup.createdAt != null) formatStamp(backup.createdAt!),
                            ].join(' · '),
                          ),
                          trailing: IconButton(
                            tooltip: 'تنزيل',
                            icon: const NzIcon(NzIcons.download),
                            onPressed: busy == null ? () => _download(backup.name) : null,
                          ),
                        ),
                      ),
                  ],
                );
              },
            ),
          ],
        ),
      ),
    );
  }

  static String _size(int bytes) {
    if (bytes < 1024) {
      return '$bytes بايت';
    }

    if (bytes < 1024 * 1024) {
      return '${(bytes / 1024).toStringAsFixed(0)} كيلوبايت';
    }

    return '${(bytes / 1024 / 1024).toStringAsFixed(1)} ميغابايت';
  }
}
