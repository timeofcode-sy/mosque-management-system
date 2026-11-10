import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';

/// ترويسةُ القائمة الجانبية: **شعارُ المعهد وحده** (أو اسمُه إن لم يُرفع له شعار)، **ومبدّلُه لمن له أكثر من معهد** —
/// كرأس قائمة الموقع. وشعارُ نزلاً في أسفل القائمة لا هنا.
///
/// لا يظهر المبدّلُ لمديرِ معهدٍ واحد: `institutes.manage` منزوعةٌ من `admin`
/// عمداً ([APPS-FEATURES.md §4.3])، فقائمتُه معهدٌ واحد ولا معنى لزرٍّ يفتحها.
class InstituteMenu extends StatelessWidget {
  const InstituteMenu({super.key, this.compact = false, this.trailing});

  /// نسخةٌ بلا ترويسة — تُعرض في شاشة «لا أبواب» حيث لا قائمةَ جانبية أصلاً.
  final bool compact;

  /// ما يُلحق بآخر الترويسة — زرُّ طيّ القائمة، في موضعه من رأس قائمة الموقع.
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    final dependencies = AppScope.of(context);

    return ListenableBuilder(
      listenable: Listenable.merge([
        dependencies.session,
        dependencies.institutes,
      ]),
      builder: (context, _) {
        final snapshot = dependencies.session.snapshot;
        final switcher = dependencies.institutes;

        if (compact && !switcher.hasChoice) {
          return const SizedBox.shrink();
        }

        final c = context.nz;
        final name = Text(
          snapshot?.institute.name ?? Brand.name,
          style: NzType.body.copyWith(fontWeight: FontWeight.w700, color: c.ink),
          overflow: TextOverflow.ellipsis,
        );

        return Padding(
          padding: const EdgeInsetsDirectional.fromSTEB(
            NzSpace.s4,
            NzSpace.s4,
            NzSpace.s2,
            NzSpace.s3,
          ),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    // الشعارُ يحمل اسمَ المعهد فيحلّ محلَّه، ويُعرض الاسمُ إن لم يُرفع أو تعذّر تحميلُه بلا شبكة.
                    InstituteLogo(height: 56, maxWidth: 176, fallback: name),
                    const SizedBox(height: NzSpace.s1),
                    Text(
                      snapshot?.courseName ?? 'لا دورةَ جارية',
                      style: NzType.caption.copyWith(color: c.inkMuted),
                      overflow: TextOverflow.ellipsis,
                    ),
                  ],
                ),
              ),
              if (switcher.hasChoice)
                IconButton(
                  tooltip: 'بدّل المعهد',
                  icon: const NzIcon(NzIcons.chevronsUpDown, size: 20),
                  onPressed: () => _open(context, dependencies),
                ),
              ?trailing,
            ],
          ),
        );
      },
    );
  }

  Future<void> _open(
    BuildContext context,
    AppDependencies dependencies,
  ) async {
    final messenger = ScaffoldMessenger.of(context);
    final chosen = await showDialog<InstituteOption>(
      context: context,
      builder: (context) => _InstitutePicker(
        options: dependencies.institutes.options,
        currentUuid: dependencies.session.snapshot?.institute.uuid,
      ),
    );

    if (chosen == null) {
      return;
    }

    try {
      await dependencies.institutes.switchTo(chosen.uuid);
    } on PendingWorkBlocksSwitch catch (blocked) {
      // ليست خطأً بل رفضٌ مبرَّر: كتاباتٌ لم تصل الخادم بعد، ومسحُ المخزن يمحوها.
      messenger.showSnackBar(SnackBar(content: Text(blocked.message)));
    } on Object catch (failure) {
      messenger.showSnackBar(SnackBar(content: Text(messageFor(failure))));
    }
  }
}

/// شعارُ المعهد العامل (`institutes.logo_path`)، على لوحةٍ بيضاء في السمة الليلية لأن حروفه عنّابية — و[fallback]
/// حين لا شعارَ له أو تعذّر تحميلُه.
///
/// يُقرأ من صفّ drift لا من لقطة `/bootstrap` وحدها: شعارٌ اختير على هذا الجهاز يظهر قبل أن يُرفع،
/// ونسختُه المحفوظة تظهر والشبكةُ مقطوعة ([MediaScope]).
class InstituteLogo extends StatelessWidget {
  const InstituteLogo({
    super.key,
    required this.height,
    required this.maxWidth,
    this.fallback = const SizedBox.shrink(),
  });

  final double height;
  final double maxWidth;
  final Widget fallback;

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);
    final institute = deps.session.snapshot?.institute;

    if (institute == null) {
      return fallback;
    }

    return StreamBuilder<String?>(
      stream: deps.media.watchImage(MediaTarget.institute, institute.uuid, fallback: institute.logoPath),
      initialData: institute.logoPath,
      builder: (context, logo) => _framed(context, MediaScope.imageOf(context, logo.data), institute.name),
    );
  }

  Widget _framed(BuildContext context, ImageProvider? image, String name) {
    if (image == null) {
      return fallback;
    }

    final dark = Theme.of(context).brightness == Brightness.dark;

    return Container(
      constraints: BoxConstraints(maxWidth: maxWidth, maxHeight: height),
      padding: dark ? const EdgeInsets.all(4) : EdgeInsets.zero,
      decoration: dark
          ? BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(NzRadius.sm))
          : null,
      child: Image(
        image: image,
        height: height,
        fit: BoxFit.contain,
        alignment: AlignmentDirectional.centerStart,
        semanticLabel: name,
        errorBuilder: (context, error, stackTrace) => fallback,
      ),
    );
  }
}

class _InstitutePicker extends StatelessWidget {
  const _InstitutePicker({required this.options, required this.currentUuid});

  final List<InstituteOption> options;
  final String? currentUuid;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return AlertDialog(
      title: const Text('بدّل المعهد'),
      content: SizedBox(
        width: 420,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              'التبديلُ يمسح مخزنَ هذا الجهاز ويسحب المعهدَ الجديد من الصفر — '
              'فقد يستغرق دقائق على معهدٍ قائمٍ منذ شهور.',
              style: theme.textTheme.bodySmall,
            ),
            const SizedBox(height: 12),
            Flexible(
              child: ListView(
                shrinkWrap: true,
                children: [
                  for (final option in options)
                    ListTile(
                      leading: NzIcon(
                        option.uuid == currentUuid
                            ? NzIcons.radioOn
                            : NzIcons.radioOff,
                      ),
                      title: Text(option.name),
                      subtitle: option.isActive ? null : const Text('موقوف'),
                      onTap: option.uuid == currentUuid
                          ? null
                          : () => Navigator.of(context).pop(option),
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('إلغاء'),
        ),
      ],
    );
  }
}
