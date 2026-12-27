import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/connected_action.dart';

/// ✅ م.11.7 — «حساب المعهد في نزلاً»: ما يقرّره الفريقُ وحده في معهد — إيقافُه وتفعيلُه وأرشفتُه، وحدودُه مع ما
/// استُعمل منها، وميزاتُه، وآخرُ القرارات. نظيرُ البطاقة نفسِها في صفحة المعهد باللوحة، وعلى نقاطها
/// (`/admin/institutes/{uuid}/plan` و`/status`).
///
/// يُقرأ من الخادم عند كل فتح ولا يُخزَّن: قرارٌ على لقطةٍ قديمة قد يُطفئ ما أشعله زميلٌ قبل دقيقة.
class InstitutePlanScreen extends StatefulWidget {
  const InstitutePlanScreen({super.key, required this.uuid, required this.name});

  final String uuid;
  final String name;

  @override
  State<InstitutePlanScreen> createState() => _InstitutePlanScreenState();
}

class _InstitutePlanScreenState extends State<InstitutePlanScreen> {
  Future<InstitutePlan>? _future;
  final Map<String, TextEditingController> _limits = {};
  final Map<String, bool> _features = {};

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _reload());
  }

  @override
  void dispose() {
    for (final controller in _limits.values) {
      controller.dispose();
    }
    super.dispose();
  }

  void _reload() {
    setState(() {
      _future = AppScope.of(context).admin.loadInstitutePlan(widget.uuid).then(_fill)..ignore();
    });
  }

  InstitutePlan _fill(InstitutePlan plan) {
    for (final limit in plan.limits) {
      (_limits[limit.key] ??= TextEditingController()).text = limit.limit?.toString() ?? '';
    }
    for (final feature in plan.features) {
      _features[feature.key] = feature.enabled;
    }

    return plan;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text('حساب «${widget.name}» في نزلاً')),
      body: FutureBuilder<InstitutePlan>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            return EmptyState(
              message: isOffline(snapshot.error!) ? 'حسابُ المعهد يحتاج اتصالاً.' : messageFor(snapshot.error!),
              icon: NzIcons.offline,
              onRetry: _reload,
            );
          }

          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }

          final plan = snapshot.data!;

          return ListView(
            padding: const EdgeInsets.all(16),
            children: [
              _StatusCard(plan: plan, onChange: _setStatus),
              const SizedBox(height: 24),
              Text('الحدود', style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: 8),
              for (final limit in plan.limits)
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: TextField(
                    key: ValueKey('limit-${limit.key}'),
                    controller: _limits[limit.key],
                    keyboardType: TextInputType.number,
                    inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                    decoration: InputDecoration(
                      labelText: limit.label,
                      helperText: 'المستعمل الآن: ${limit.usage} · فارغٌ بلا حد',
                      border: const OutlineInputBorder(),
                    ),
                  ),
                ),
              const SizedBox(height: 12),
              Text('الميزات', style: Theme.of(context).textTheme.titleMedium),
              for (final feature in plan.features)
                SwitchListTile(
                  key: ValueKey('feature-${feature.key}'),
                  contentPadding: EdgeInsets.zero,
                  title: Text(feature.label),
                  value: _features[feature.key] ?? true,
                  onChanged: (value) => setState(() => _features[feature.key] = value),
                ),
              const SizedBox(height: 12),
              FilledButton(onPressed: _save, child: const Text('حفظ الحدود والميزات')),
              if (plan.events.isNotEmpty) ...[
                const SizedBox(height: 24),
                Text('آخر القرارات', style: Theme.of(context).textTheme.titleMedium),
                for (final event in plan.events.take(10))
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    dense: true,
                    title: Text(event.description),
                    subtitle: Text([event.actor, event.createdAt?.substring(0, 16).replaceFirst('T', ' ')].whereType<String>().join(' · ')),
                  ),
              ],
            ],
          );
        },
      ),
    );
  }

  Future<void> _save() async {
    final deps = AppScope.of(context);
    final limits = {
      for (final entry in _limits.entries) entry.key: int.tryParse(entry.value.text.trim()),
    };

    final ok = await runConnected(
      context,
      () => deps.admin.saveInstitutePlan(widget.uuid, limits: limits, features: Map.of(_features)),
      success: 'حُفظت حدودُ المعهد وميزاتُه.',
    );

    if (ok && mounted) {
      _reload();
    }
  }

  Future<void> _setStatus(String status) async {
    String? reason;

    if (status == 'suspended') {
      reason = await _askReason();
      if (reason == null) {
        return;
      }
    } else if (status == 'archived' && !await _confirm('يُؤرشف المعهد فلا يدخله أحدٌ من أهله. متابعة؟')) {
      return;
    }

    if (!mounted) {
      return;
    }

    final deps = AppScope.of(context);
    final ok = await runConnected(
      context,
      () => deps.admin.setInstituteStatus(widget.uuid, status, reason: reason),
      success: status == 'active' ? 'فُعّل المعهد.' : (status == 'suspended' ? 'أُوقف المعهد.' : 'أُرشف المعهد.'),
    );

    if (ok && mounted) {
      _reload();
    }
  }

  Future<String?> _askReason() => showDialog<String>(context: context, builder: (_) => const _ReasonDialog());

  Future<bool> _confirm(String message) async =>
      await showDialog<bool>(
        context: context,
        builder: (dialog) => AlertDialog(
          content: Text(message),
          actions: [
            TextButton(onPressed: () => Navigator.of(dialog).pop(false), child: const Text('إلغاء')),
            FilledButton(onPressed: () => Navigator.of(dialog).pop(true), child: const Text('متابعة')),
          ],
        ),
      ) ??
      false;
}

/// سببُ الإيقاف — بحالةٍ تملك حقلَها: الحقلُ يُرسَم أثناء حركة إغلاق الحوار بعد أن يعود `showDialog`، فلو أتلف
/// المستدعي متحكّمَه بعد العودة لانهار الإطارُ الأخير من الحركة.
class _ReasonDialog extends StatefulWidget {
  const _ReasonDialog();

  @override
  State<_ReasonDialog> createState() => _ReasonDialogState();
}

class _ReasonDialogState extends State<_ReasonDialog> {
  final _reason = TextEditingController();

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('إيقاف المعهد'),
      content: TextField(
        controller: _reason,
        autofocus: true,
        maxLength: 500,
        decoration: const InputDecoration(
          labelText: 'سبب الإيقاف',
          helperText: 'يقرؤه أهلُ المعهد عند الدخول.',
          border: OutlineInputBorder(),
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('إلغاء')),
        FilledButton(
          onPressed: () {
            final text = _reason.text.trim();
            if (text.isNotEmpty) {
              Navigator.of(context).pop(text);
            }
          },
          child: const Text('إيقاف'),
        ),
      ],
    );
  }
}

class _StatusCard extends StatelessWidget {
  const _StatusCard({required this.plan, required this.onChange});

  final InstitutePlan plan;
  final void Function(String status) onChange;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 12,
          children: [
            Row(
              spacing: 8,
              children: [
                Text('الحالة:', style: Theme.of(context).textTheme.titleMedium),
                Chip(
                  label: Text(plan.statusLabel),
                  backgroundColor: plan.isOperational ? c.surfaceRaised : c.dangerSoft,
                ),
                if (plan.signedUpByItself) const Chip(label: Text('أنشأه بنفسه')),
              ],
            ),
            if (plan.suspendedReason?.isNotEmpty ?? false) Text('السبب: ${plan.suspendedReason}'),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: plan.isOperational
                  ? [
                      FilledButton.tonalIcon(
                        key: const ValueKey('suspend'),
                        onPressed: () => onChange('suspended'),
                        icon: const NzIcon(NzIcons.pause, size: 18),
                        label: const Text('إيقاف'),
                      ),
                      TextButton.icon(
                        onPressed: () => onChange('archived'),
                        icon: const NzIcon(NzIcons.archive, size: 18),
                        label: const Text('أرشفة'),
                      ),
                    ]
                  : [
                      FilledButton.icon(
                        key: const ValueKey('activate'),
                        onPressed: () => onChange('active'),
                        icon: const NzIcon(NzIcons.play, size: 18),
                        label: const Text('تفعيل'),
                      ),
                    ],
            ),
          ],
        ),
      ),
    );
  }
}
