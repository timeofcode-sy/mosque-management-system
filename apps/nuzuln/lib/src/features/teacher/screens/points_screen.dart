import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';

/// منح نقاطٍ يدوية وتصحيحُها — `points.award` ([API.md §6](../../../../../../../docs/API.md)).
///
/// التصحيح إعادةُ إرسالٍ بنفس `uuid` لا منحةٌ ثانية، كما في شاشة التسميع.
class PointsScreen extends StatefulWidget {
  const PointsScreen({
    super.key,
    required this.session,
    required this.entry,
    this.award,
  });

  final SessionView session;
  final RosterEntry entry;

  /// منحةٌ مسجَّلة تُفتح لتصحيحها — و`null` تعني منحةً جديدة.
  final PointEntry? award;

  @override
  State<PointsScreen> createState() => _PointsScreenState();
}

class _PointsScreenState extends State<PointsScreen> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _points;
  late final TextEditingController _note;

  late PointsReason _reason;
  bool _busy = false;

  bool get _isEditing => widget.award != null;

  @override
  void initState() {
    super.initState();

    final existing = widget.award;

    _points = TextEditingController(text: _number(existing?.points ?? 1));
    _note = TextEditingController(text: existing?.note ?? '');
    _reason = existing?.reason ?? PointsReason.participation;
  }

  /// `2.0` ⇒ `2` و`2.5` ⇒ `2.5` — الرقم كما يكتبه الأستاذ لا كما يخزَّن.
  static String _number(double value) => value == value.roundToDouble()
      ? '${value.round()}'
      : '$value';

  @override
  void dispose() {
    _points.dispose();
    _note.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate() || _busy) {
      return;
    }

    setState(() => _busy = true);
    final deps = AppScope.of(context);
    final navigator = Navigator.of(context);
    final messenger = ScaffoldMessenger.of(context);

    try {
      await deps.repository.awardPoints(
        studentId: widget.entry.studentId,
        studentUuid: widget.entry.studentUuid,
        points: double.parse(_points.text.trim()),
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
            _isEditing ? 'صُفَّ تعديل النقاط للمزامنة.' : 'صُفَّت النقاط للمزامنة.',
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

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(_isEditing ? 'تعديل النقاط' : 'منح نقاط')),
      body: Form(
        key: _formKey,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Row(
              spacing: 12,
              children: [
                StudentAvatar(photoPath: widget.entry.photoPath, size: 44),
                Expanded(
                  child: Text(
                    widget.entry.fullName,
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 16),
            TextFormField(
              controller: _points,
              keyboardType: const TextInputType.numberWithOptions(
                decimal: true,
                signed: true,
              ),
              decoration: const InputDecoration(
                labelText: 'النقاط',
                helperText: 'يقبل السالب للخصم',
              ),
              validator: (value) =>
                  double.tryParse((value ?? '').trim()) == null
                  ? 'أدخل رقماً'
                  : null,
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<PointsReason>(
              initialValue: _reason,
              decoration: const InputDecoration(labelText: 'السبب'),
              items: [
                for (final entry in pointsReasonLabels.entries)
                  DropdownMenuItem(value: entry.key, child: Text(entry.value)),
              ],
              onChanged: (value) => setState(() => _reason = value ?? _reason),
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _note,
              maxLines: 3,
              decoration: const InputDecoration(labelText: 'ملاحظة'),
            ),
            const SizedBox(height: 24),
            FilledButton(
              onPressed: _busy ? null : _submit,
              child: Text(_isEditing ? 'حفظ التعديل' : 'منح'),
            ),
            if (!_isEditing) _BadgeSection(entry: widget.entry),
          ],
        ),
      ),
    );
  }
}

/// م.10.5 — «أو امنحه وساماً»: الشاراتُ اليدوية التي أذن المعهد للأستاذ بمنحها، من الكتالوج
/// المزامَن. والمنحُ أوف-لاين في الطابور (`badge.award`) كالنقاط، والخادمُ يحكم بالحلقة والإذن.
class _BadgeSection extends StatelessWidget {
  const _BadgeSection({required this.entry});

  final RosterEntry entry;

  Future<void> _award(BuildContext context, BadgeRow badge) async {
    final deps = AppScope.of(context);
    final navigator = Navigator.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final note = TextEditingController();

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text('وسام «${badge.name}»'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          spacing: 12,
          children: [
            BadgeMedal(icon: badge.icon, tier: badge.tier, size: 72),
            Text('يُمنح لـ${entry.fullName}، ويصله وأهلَه إشعارٌ به.', textAlign: TextAlign.center),
            TextField(controller: note, decoration: const InputDecoration(labelText: 'لماذا؟ (اختياري)')),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('إلغاء')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('منح الوسام')),
        ],
      ),
    );

    if (confirmed != true) {
      return;
    }

    await deps.repository.awardBadge(
      studentId: entry.studentId,
      studentUuid: entry.studentUuid,
      badge: badge,
      note: note.text,
    );

    deps.sync.syncNow();
    messenger.showSnackBar(SnackBar(content: Text('صُفَّ وسام «${badge.name}» للمزامنة.')));
    navigator.pop();
  }

  @override
  Widget build(BuildContext context) {
    final repository = AppScope.of(context).repository;

    return FutureBuilder<List<BadgeRow>>(
      future: repository.teacherBadges(),
      builder: (context, snapshot) {
        final badges = snapshot.data ?? const [];

        if (badges.isEmpty) {
          return const SizedBox.shrink();
        }

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const SizedBox(height: 32),
            Text('أو امنحه وساماً', style: Theme.of(context).textTheme.titleMedium),
            const SizedBox(height: 12),
            Wrap(
              spacing: 12,
              runSpacing: 16,
              children: [
                for (final badge in badges)
                  InkWell(
                    onTap: () => _award(context, badge),
                    borderRadius: BorderRadius.circular(NzRadius.md),
                    child: SizedBox(
                      width: 84,
                      child: Column(
                        spacing: 4,
                        children: [
                          BadgeMedal(icon: badge.icon, tier: badge.tier, size: 52, semanticLabel: badge.name),
                          Text(badge.name, maxLines: 2, textAlign: TextAlign.center, style: NzType.caption),
                        ],
                      ),
                    ),
                  ),
              ],
            ),
          ],
        );
      },
    );
  }
}
