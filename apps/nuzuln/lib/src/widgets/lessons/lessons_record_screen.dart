import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

/// ✅ م.12.7 — سجلُّ الطالب في الدروس الجماعية: يراه الطالبُ عن نفسه ووليُّ الأمر عن ابنه (`/student/me/lessons`
/// و`/guardian/children/{uuid}/lessons`)، ويبقى آخرُه معروضاً بلا شبكة.
class LessonsRecordScreen extends StatelessWidget {
  const LessonsRecordScreen({super.key, required this.load, this.ownerName});

  final Future<Loaded<StudentLessonsRecord>> Function() load;

  /// اسمُ الابن لوليّ الأمر، و`null` للطالب نفسه.
  final String? ownerName;

  static const _labels = {'present': 'حاضر', 'late': 'متأخر', 'excused': 'معذور', 'absent': 'غائب'};

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(ownerName == null ? 'دروسي الجماعية' : 'الدروس الجماعية · $ownerName')),
      body: SnapshotView<StudentLessonsRecord>(
        load: load,
        errorMessageBuilder: messageFor,
        isEmpty: (record) => record.records.isEmpty,
        emptyMessage: 'لم يُسجَّل حضورٌ في درسٍ جماعيٍّ بعد.',
        builder: (context, record) => ListView(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
          children: [
            Row(
              children: [
                for (final status in _labels.keys)
                  Expanded(
                    child: Card(
                      margin: const EdgeInsets.symmetric(horizontal: 2),
                      child: Padding(
                        padding: const EdgeInsets.symmetric(vertical: 10),
                        child: Column(
                          children: [
                            Text('${record.summary[status] ?? 0}', style: Theme.of(context).textTheme.titleLarge),
                            Text(_labels[status]!, style: Theme.of(context).textTheme.bodySmall),
                          ],
                        ),
                      ),
                    ),
                  ),
              ],
            ),
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 12),
              child: Text(
                'نقاطُ الدروس: ${_number(record.points)}',
                style: Theme.of(context).textTheme.titleMedium,
              ),
            ),
            for (final entry in record.records)
              Card(
                margin: const EdgeInsets.only(bottom: 8),
                child: ListTile(
                  leading: NzIcon(NzIcons.mosque, color: context.nz.primary),
                  title: Text(entry.lesson),
                  subtitle: Text([formatLongDate(entry.date), ?entry.category, ?entry.presenter].join(' · ')),
                  trailing: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      AttendanceStatusBadge(
                        status: BadgeStatus.fromValue(entry.status),
                        text: entry.status == 'late' && entry.lateMinutes != null ? 'متأخر ${entry.lateMinutes} د' : null,
                      ),
                      if (entry.points != 0) Text('+${_number(entry.points)}', style: Theme.of(context).textTheme.bodySmall),
                    ],
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  static String _number(double value) => value == value.roundToDouble() ? '${value.toInt()}' : value.toStringAsFixed(1);
}
