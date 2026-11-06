import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';

/// منحُ نقاطٍ يدوية وتصحيحُها — `points.award`
/// ([API.md §6](../../../../../docs/API.md)).
///
/// والتصحيح إعادةُ إرسالٍ بنفس `uuid` لا منحةٌ ثانية، كما في حوار التسميع.
///
/// 🔄 1.2.2 — القيمةُ تُختار من [PointsPicker]. والحدُّ اليوميّ على الأستاذ وحده، فلا يظهر هنا لسواه.
Future<void> showPointsDialog({
  required BuildContext context,
  required SessionView session,
  required RosterEntry entry,
  PointEntry? award,
}) {
  return showDialog<void>(
    context: context,
    builder: (_) => _PointsDialog(session: session, entry: entry, award: award),
  );
}

class _PointsDialog extends StatefulWidget {
  const _PointsDialog({required this.session, required this.entry, this.award});

  final SessionView session;
  final RosterEntry entry;
  final PointEntry? award;

  @override
  State<_PointsDialog> createState() => _PointsDialogState();
}

class _PointsDialogState extends State<_PointsDialog> {
  late final TextEditingController _note;

  late PointsReason _reason;
  double? _value;
  bool _deduct = false;
  bool _busy = false;

  double? _remaining;
  int? _limit;
  bool _measured = false;

  bool get _isEditing => widget.award != null;

  @override
  void initState() {
    super.initState();

    final existing = widget.award;

    _value = existing?.points.abs() ?? PointsPicker.values.first;
    _deduct = (existing?.points ?? 0) < 0;
    _note = TextEditingController(text: existing?.note ?? '');
    _reason = existing?.reason ?? PointsReason.participation;
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();

    if (!_measured) {
      _measured = true;
      _measure();
    }
  }

  Future<void> _measure() async {
    final deps = AppScope.of(context);
    final limit = deps.session.dailyPointsLimit;

    if (limit == null) {
      return;
    }

    final given = await deps.circles.pointsGivenOn(
      widget.session.date,
      userId: deps.session.userId,
      exceptUuid: widget.award?.uuid,
    );

    if (!mounted) {
      return;
    }

    setState(() {
      _limit = limit;
      _remaining = (limit - given).clamp(0, limit).toDouble();

      if (!_isEditing && !_deduct && (_value ?? 0) > _remaining!) {
        _value = null;
      }
    });
  }

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text(
        _isEditing
            ? 'تعديل نقاط ${widget.entry.fullName}'
            : 'منح نقاط لـ${widget.entry.fullName}',
      ),
      content: SizedBox(
        width: 460,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              PointsPicker(
                value: _value,
                deduct: _deduct,
                remaining: _remaining,
                limit: _limit,
                onValue: (value) => setState(() => _value = value),
                onDeduct: (deduct) => setState(() {
                  _deduct = deduct;

                  final remaining = _remaining;

                  if (!deduct && remaining != null && !_isEditing && (_value ?? 0) > remaining) {
                    _value = null;
                  }
                }),
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<PointsReason>(
                initialValue: _reason,
                isExpanded: true,
                decoration: const InputDecoration(labelText: 'السبب'),
                items: [
                  for (final entry in pointsReasonLabels.entries)
                    DropdownMenuItem(
                      value: entry.key,
                      child: Text(entry.value),
                    ),
                ],
                onChanged: (value) =>
                    setState(() => _reason = value ?? _reason),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: _note,
                maxLines: 2,
                decoration: const InputDecoration(labelText: 'ملاحظة'),
              ),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('إلغاء'),
        ),
        FilledButton(
          key: const ValueKey('save-points'),
          onPressed: _busy || _value == null ? null : _submit,
          child: Text(
            _isEditing
                ? 'حفظ التعديل'
                : _deduct
                ? 'خصم'
                : 'منح',
          ),
        ),
      ],
    );
  }

  Future<void> _submit() async {
    final value = _value;

    if (value == null || _busy) {
      return;
    }

    setState(() => _busy = true);
    final deps = AppScope.of(context);
    final navigator = Navigator.of(context);
    final messenger = ScaffoldMessenger.of(context);

    try {
      await deps.circles.awardPoints(
        studentId: widget.entry.studentId,
        studentUuid: widget.entry.studentUuid,
        points: _deduct ? -value : value,
        reason: _reason,
        note: _note.text.trim(),
        session: widget.session,
        // تُربط بالجلسة إن كانت مفتوحة، وتبقى صالحةً بدونها.
        linkToSession: widget.session.exists,
        uuid: widget.award?.uuid,
      );

      deps.sync.syncNow();
      messenger.showSnackBar(
        SnackBar(
          content: Text(
            _isEditing
                ? 'صُفَّ تعديل النقاط للمزامنة.'
                : 'صُفَّت النقاط للمزامنة.',
          ),
        ),
      );
      navigator.pop();
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }
}
