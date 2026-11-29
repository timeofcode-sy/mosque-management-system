import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import 'lesson_attendance_screen.dart';

/// ✅ م.12.4 — دروسُ يومٍ (اليومَ افتراضاً) ببطاقاتها: الوقتُ والجمهور، و«سُجّل X من Y»، وبابُ التسجيل. يقرأ من المخزن
/// المحلي فيعمل بلا شبكة — للإدارة في لسان «اليوم»، وللأستاذ المأذون له من «المزيد».
class LessonsDayView extends StatefulWidget {
  const LessonsDayView({super.key, required this.repository, required this.graceMinutes});

  final LessonRepository repository;
  final int graceMinutes;

  @override
  State<LessonsDayView> createState() => _LessonsDayViewState();
}

class _LessonsDayViewState extends State<LessonsDayView> {
  DateTime _date = DateTime.now();
  late Stream<List<LessonDayView>> _day = widget.repository.watchDay(_date);

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _date,
      firstDate: DateTime(2024),
      lastDate: DateTime.now().add(const Duration(days: 365)),
    );

    if (picked != null) {
      setState(() {
        _date = picked;
        _day = widget.repository.watchDay(picked);
      });
    }
  }

  void _open(LessonDayView item) {
    Navigator.of(context).push(MaterialPageRoute<void>(
      builder: (_) => LessonAttendanceScreen(
        repository: widget.repository,
        lesson: item.lesson,
        date: item.date,
        graceMinutes: widget.graceMinutes,
      ),
    ));
  }

  @override
  Widget build(BuildContext context) {
    final today = DateUtils.isSameDay(_date, DateTime.now());

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
          child: Row(
            children: [
              Expanded(
                child: Text(
                  today ? 'دروس اليوم' : 'دروس ${formatLongDate(_date)}',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
              ),
              TextButton.icon(
                key: const ValueKey('lessons-date'),
                onPressed: _pickDate,
                icon: const NzIcon(NzIcons.calendar, size: 18),
                label: Text(formatLongDate(_date, withWeekday: false)),
              ),
            ],
          ),
        ),
        Expanded(
          child: StreamBuilder<List<LessonDayView>>(
            stream: _day,
            builder: (context, snapshot) {
              final items = snapshot.data;

              if (items == null) {
                return const Center(child: CircularProgressIndicator());
              }

              if (items.isEmpty) {
                return Center(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Text(
                      'لا دروسَ جماعيةً في هذا اليوم.',
                      textAlign: TextAlign.center,
                      style: TextStyle(color: context.nz.inkMuted),
                    ),
                  ),
                );
              }

              return ListView(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
                children: [for (final item in items) _LessonCard(item: item, onOpen: () => _open(item))],
              );
            },
          ),
        ),
      ],
    );
  }
}

class _LessonCard extends StatelessWidget {
  const _LessonCard({required this.item, required this.onOpen});

  final LessonDayView item;
  final VoidCallback onOpen;

  @override
  Widget build(BuildContext context) {
    final lesson = item.lesson;
    final c = context.nz;
    final status = switch (item.status) {
      'completed' => 'منتهٍ',
      'locked' => 'مقفل',
      'draft' => 'جارٍ',
      _ => null,
    };

    return Card(
      key: ValueKey('lesson-day-${lesson.uuid}'),
      margin: const EdgeInsets.only(bottom: 10),
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: onOpen,
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  NzIcon(NzIcons.mosque, size: 22, color: c.primary),
                  const SizedBox(width: 8),
                  Expanded(child: Text(lesson.title, style: Theme.of(context).textTheme.titleMedium)),
                  ?status == null ? null : NzTag(status, bronze: item.status == 'completed'),
                ],
              ),
              const SizedBox(height: 6),
              Text(
                [
                  ?lesson.categoryName,
                  if (lesson.startTime != null) '${lesson.startTime}${lesson.endTime == null ? '' : ' – ${lesson.endTime}'}',
                  ?lesson.presenterName,
                  ?lesson.location,
                ].join(' · '),
                style: TextStyle(color: c.inkMuted),
              ),
              Text(lesson.audienceLabel, style: TextStyle(color: c.inkMuted)),
              const SizedBox(height: 10),
              Row(
                children: [
                  Expanded(
                    child: Text(
                      'سُجّل ${item.recorded} من ${item.audience} · حضر ${item.present}',
                      style: const TextStyle(fontWeight: FontWeight.w600),
                    ),
                  ),
                  FilledButton.tonalIcon(
                    onPressed: onOpen,
                    icon: const NzIcon(NzIcons.qrCode, size: 18),
                    label: const Text('تسجيل الحضور'),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
