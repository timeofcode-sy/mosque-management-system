import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/sync_button.dart';

/// سجل الجلسات — مقروءاً من drift، ومرشَّحاً **بحلقات الأستاذ**.
///
/// الترشيح صريح لا مفترَض: `sync/pull` يجلب معهداً كاملاً، فالجهاز يخزّن جلسات
/// حلقاتٍ ليست له ([SYNC-PROTOCOL.md §8](../../../../../../../docs/SYNC-PROTOCOL.md) البند 7).
class SessionsLogScreen extends StatelessWidget {
  const SessionsLogScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);
    final teacherUuid = deps.session.teacherUuid;

    return Scaffold(
      appBar: AppBar(
        title: const Text('سجل الجلسات'),
        actions: const [AppSyncButton()],
      ),
      body: Column(
        children: [
          Expanded(
            child: teacherUuid == null
                ? const EmptyState(
                    message: 'لا بيانات أستاذ على هذا الجهاز بعد.',
                  )
                : StreamBuilder<List<SessionLogEntry>>(
                    stream: deps.repository.watchSessionLog(teacherUuid),
                    builder: (context, snapshot) {
                      if (!snapshot.hasData) {
                        return const Center(child: CircularProgressIndicator());
                      }

                      final entries = snapshot.data!;

                      if (entries.isEmpty) {
                        return const EmptyState(
                          message: 'لم تُفتح جلساتٌ في حلقاتك بعد.',
                          icon: NzIcons.calendar,
                        );
                      }

                      return PagedView<SessionLogEntry>(
                        items: entries,
                        pageSize: 20,
                        builder: (context, page) => ListView.separated(
                          padding: const EdgeInsets.all(12),
                          itemCount: page.length,
                          separatorBuilder: (_, _) =>
                              const SizedBox(height: 8),
                          itemBuilder: (context, index) =>
                              _SessionCard(entry: page[index]),
                        ),
                      );
                    },
                  ),
          ),
        ],
      ),
    );
  }
}

class _SessionCard extends StatelessWidget {
  const _SessionCard({required this.entry});

  final SessionLogEntry entry;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    entry.circleName,
                    style: theme.textTheme.titleSmall,
                  ),
                ),
                Text(DateFormat('yyyy-MM-dd').format(entry.date)),
              ],
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 6,
              runSpacing: 6,
              children: [
                _Chip(label: _statusLabel(entry.status)),
                AttendanceCounts(
                  present: entry.present,
                  absent: entry.absent,
                  late: entry.late,
                  excused: entry.excused,
                  total: entry.total,
                  hideEmpty: true,
                  dense: true,
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  static String _statusLabel(String status) => switch (status) {
    'completed' => 'مكتملة',
    'locked' => 'مقفلة',
    _ => 'مسودّة',
  };
}

class _Chip extends StatelessWidget {
  const _Chip({required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    return StatusBadge(label, tone: StatusTone.bronze);
  }
}
