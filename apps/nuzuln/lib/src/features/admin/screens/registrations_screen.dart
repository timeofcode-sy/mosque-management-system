import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../config.dart';
import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/connected_action.dart';
import '../widgets/sync_bar.dart';

/// طلباتُ التسجيل — ما وصل من «سجّل مسجدك» في الموقع، خلف `institutes.manage`
/// (المشرف الأعلى والمبرمج)، كشاشتها في لوحة الويب.
///
/// **تُقرأ من الشبكة** لا من drift: الطلبُ يسبق المعهدَ ولا يُزامَن، فهو كالإعلانات
/// قائمةٌ تحتاج اتصالاً. ولكلّ طلبٍ رابطُ واتساب لصاحبه، وحالةٌ يقيّد بها القارئ أين
/// وصل: جديد ← تمّ التواصل ← مقبول أو معتذَر عنه.
class RegistrationsScreen extends StatefulWidget {
  const RegistrationsScreen({super.key});

  @override
  State<RegistrationsScreen> createState() => _RegistrationsScreenState();
}

class _RegistrationsScreenState extends State<RegistrationsScreen> {
  Future<List<MosqueRegistration>>? _future;

  /// `null` ⇒ الكل.
  RegistrationStatus? _status;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _reload());
  }

  void _reload() {
    final deps = AppScope.of(context);

    setState(() {
      // الخطأ يصل قبل أن يستمع له FutureBuilder في الإطار التالي، فيُعلَّم مُعالَجاً هنا
      // ولا يُعدّ خطأً طليقاً — والبنّاءُ يتلقّاه كما هو.
      _future = deps.admin.loadRegistrations(status: _status)..ignore();
    });
  }

  Future<void> _pull() {
    _reload();

    return _future!.then((_) {}, onError: (_) {});
  }

  void _filter(RegistrationStatus? status) {
    _status = status;
    _reload();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('طلبات التسجيل'),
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
      body: CollapsingHeader(
        header: SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: EdgeInsets.fromLTRB(
            context.gutter(),
            12,
            context.gutter(),
            12,
          ),
          child: Row(
            spacing: 8,
            children: [
              ChoiceChip(
                label: const Text('الكل'),
                selected: _status == null,
                onSelected: (_) => _filter(null),
              ),
              for (final status in RegistrationStatus.values)
                ChoiceChip(
                  label: Text(status.label),
                  selected: _status == status,
                  onSelected: (_) => _filter(status),
                ),
            ],
          ),
        ),
        child: RefreshIndicator(
          onRefresh: _pull,
          child: FutureBuilder<List<MosqueRegistration>>(
            future: _future,
            builder: (context, snapshot) {
              if (snapshot.hasError) {
                return _Scrollable(
                  child: EmptyState(
                    message: isOffline(snapshot.error!)
                        ? 'طلباتُ التسجيل تحتاج اتصالاً.'
                        : messageFor(snapshot.error!),
                    icon: NzIcons.offline,
                    onRetry: _reload,
                  ),
                );
              }

              if (!snapshot.hasData) {
                return const Center(child: CircularProgressIndicator());
              }

              final registrations = snapshot.data!;

              if (registrations.isEmpty) {
                return _Scrollable(
                  child: EmptyState(
                    message: _status == null
                        ? 'لا طلبات بعد.\nما يُرسَل من «سجّل مسجدك» في الموقع يظهر هنا.'
                        : 'لا طلبات بحالة «${_status!.label}».',
                    icon: NzIcons.envelope,
                  ),
                );
              }

              return ListView.separated(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: EdgeInsets.fromLTRB(
                  context.gutter(),
                  12,
                  context.gutter(),
                  32,
                ),
                itemCount: registrations.length,
                separatorBuilder: (_, _) => const SizedBox(height: 12),
                itemBuilder: (context, index) =>
                    _card(context, registrations[index]),
              );
            },
          ),
        ),
      ),
    );
  }

  Widget _card(BuildContext context, MosqueRegistration registration) {
    final theme = Theme.of(context);
    final nz = context.nz;

    return Card(
      key: ValueKey('registration-${registration.id}'),
      margin: EdgeInsets.zero,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 12, 8, 12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 6,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    registration.mosqueName,
                    style: theme.textTheme.titleMedium,
                  ),
                ),
                StatusBadge(
                  registration.statusLabel,
                  tone: _tone(registration.status),
                ),
                RowActionsMenu(
                  actions: [
                    RowAction(
                      icon: NzIcons.externalLink,
                      label: 'تواصل على واتساب',
                      onPressed: () =>
                          openLink(context, registration.whatsappUrl),
                    ),
                    RowAction(
                      icon: NzIcons.copy,
                      label: 'نسخ الرقم',
                      onPressed: () => _copy(context, registration.whatsapp),
                    ),
                    for (final status in RegistrationStatus.values)
                      if (status != registration.status)
                        RowAction(
                          icon: NzIcons.check,
                          label: 'اجعله: ${status.label}',
                          onPressed: () =>
                              _setStatus(context, registration, status),
                        ),
                    RowAction(
                      icon: NzIcons.trash,
                      label: 'حذف',
                      destructive: true,
                      onPressed: () => _delete(context, registration),
                    ),
                  ],
                ),
              ],
            ),
            Text(
              '${registration.managerName} · ${registration.governorate}، ${registration.area} · '
              'الطلاب: ${registration.audience}',
              style: theme.textTheme.bodyMedium,
            ),
            InkWell(
              onTap: () => openLink(context, registration.whatsappUrl),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                spacing: 6,
                children: [
                  NzIcon(
                    NzIcons.phone,
                    size: 16,
                    color: theme.colorScheme.primary,
                  ),
                  Text(
                    registration.whatsapp,
                    textDirection: TextDirection.ltr,
                    style: theme.textTheme.bodyMedium?.copyWith(
                      color: theme.colorScheme.primary,
                    ),
                  ),
                ],
              ),
            ),
            if ((registration.notes ?? '').trim().isNotEmpty)
              Text(registration.notes!, style: theme.textTheme.bodySmall),
            Text(
              [
                if (registration.createdAt != null)
                  'وصل ${formatStamp(registration.createdAt!)}',
                if (registration.reviewer != null)
                  'راجعه ${registration.reviewer}',
              ].join(' · '),
              style: theme.textTheme.bodySmall?.copyWith(color: nz.inkMuted),
            ),
          ],
        ),
      ),
    );
  }

  static StatusTone _tone(RegistrationStatus status) => switch (status) {
    RegistrationStatus.pending => StatusTone.warning,
    RegistrationStatus.contacted => StatusTone.info,
    RegistrationStatus.accepted => StatusTone.success,
    RegistrationStatus.declined => StatusTone.neutral,
  };

  Future<void> _copy(BuildContext context, String value) async {
    final messenger = ScaffoldMessenger.of(context);

    await Clipboard.setData(ClipboardData(text: value));
    messenger.showSnackBar(SnackBar(content: Text('نُسخ الرقم.')));
  }

  Future<void> _setStatus(
    BuildContext context,
    MosqueRegistration registration,
    RegistrationStatus status,
  ) async {
    final deps = AppScope.of(context);

    final ok = await runConnected(
      context,
      () => deps.admin.setRegistrationStatus(registration.id, status),
      success: 'صار الطلب: ${status.label}.',
    );

    if (ok) {
      _reload();
    }
  }

  Future<void> _delete(
    BuildContext context,
    MosqueRegistration registration,
  ) async {
    final confirmed = await confirmAction(
      context,
      title: 'حذف الطلب',
      message:
          'يُحذف طلبُ «${registration.mosqueName}» نهائيًا. لتأرشفه دون حذف، اجعل حالته «معتذَر عنه».',
      confirmLabel: 'حذف',
      destructive: true,
    );

    if (!confirmed || !context.mounted) {
      return;
    }

    final deps = AppScope.of(context);

    final ok = await runConnected(
      context,
      () => deps.admin.deleteRegistration(registration.id),
      success: 'حُذف الطلب.',
    );

    if (ok) {
      _reload();
    }
  }
}

/// حالةٌ فارغة تقبل السحبَ للتحديث — `RefreshIndicator` يحتاج قائمةً تُسحب.
class _Scrollable extends StatelessWidget {
  const _Scrollable({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) => SingleChildScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        child: SizedBox(height: constraints.maxHeight, child: child),
      ),
    );
  }
}
