import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../../screens/account_screen.dart';
import '../../../screens/accounts_sheet.dart';
import '../config.dart';
import '../di/app_scope.dart';
import '../widgets/sign_out.dart';
import '../widgets/sync_bar.dart';
import 'destinations.dart';

/// أبوابُ الشريط السفلي على الهاتف — **أربعةٌ وبابُ «المزيد»**.
///
/// الشريطُ لا يسع خمسةَ عشرَ باباً، ولا يصحّ أن يقصّها أوّلُ القائمة أعمى: فهنا
/// ترتيبٌ بما يفتحه المشرفُ من هاتفه في المسجد — يومُ المعهد، ثم التفقّد، ثم
/// الطلاب، ثم أعذار الغياب — والحلقاتُ في «المزيد»: التفقّدُ يفتحها كلَّ يوم، وسجلُّ جلساتها فيه. وما لا يملكه صاحبُ الحساب يسقط فيتقدّم ما بعده، فلكلّ دورٍ
/// أبوابُه الأربعة الأقرب. والبقيّةُ في «المزيد» بعناوين القائمة الجانبية نفسها.
const List<String> phonePriority = [
  'dashboard',
  'attendance',
  'students',
  'excuses',
  'circles',
  'enrollments',
  'reports',
];

/// معرّفُ لسان «المزيد» — لا يطابق باباً في الكتالوج.
const String moreTabId = '__more';

/// الأبوابُ الأربعة الأولى للشريط، والباقي لـ«المزيد» بترتيب القائمة الجانبية.
({List<DesktopSection> primary, List<DesktopSection> secondary}) splitPhoneTabs(
  List<DesktopSection> sections,
) {
  final byId = {for (final section in sections) section.id: section};
  final primary = [for (final id in phonePriority) ?byId[id]];

  // دورٌ لا يملك من أبواب الأولوية أربعةً يُكمَل من أوّل الكتالوج.
  for (final section in sections) {
    if (primary.length >= 4) {
      break;
    }

    if (!primary.contains(section)) {
      primary.add(section);
    }
  }

  final shown = primary.take(4).toList();

  return (
    primary: shown,
    secondary: [
      for (final section in sections)
        if (!shown.contains(section)) section,
    ],
  );
}

/// تسميةُ الباب في الشريط: كلمةٌ أو كلمتان تسعهما خانةٌ بعرض خُمس الشاشة.
String phoneLabelOf(DesktopSection section) => switch (section.id) {
  'dashboard' => 'الرئيسية',
  'reports' => 'التقارير',
  'enrollments' => 'التسجيل',
  'excuses' => 'الأعذار',
  'catalog' => 'الدورات',
  'users' => 'المستخدمون',
  'credentials' => 'الدخول',
  'settings' => 'المعهد',
  _ => section.label,
};

/// اسمُ الدور بالعربية كما في `PanelRole::label` على الخادم — واللقطةُ تحمل
/// المفتاحَ وحده. ودورٌ لا يعرفه هذا الإصدار يُعرض بمفتاحه.
String roleLabelOf(String role) => switch (role) {
  'developer' => 'مبرمج',
  'super_admin' => 'المشرف الأعلى',
  'region_supervisor' => 'مشرف معاهد',
  'admin' => 'مدير معهد',
  'supervisor' => 'مشرف',
  'teacher' => 'أستاذ',
  'guardian' => 'ولي أمر',
  'student' => 'طالب',
  _ => role,
};

/// «المزيد» — حسابُ صاحب الجهاز ومعهدُه، وبقيّةُ الأبواب بعناوين القائمة
/// الجانبية نفسها، والخروج.
///
/// وهو جذرُ مكدّسٍ مستقلّ: البابُ يُفتح فوقه بزرّ رجوعٍ إليه، فيبقى الطريقُ إلى
/// الأبواب الأحد عشرَ الباقية ضغطتين.
class MoreScreen extends StatelessWidget {
  const MoreScreen({
    super.key,
    required this.sections,
    required this.onOpen,
    this.pendingExcuses = 0,
  });

  final List<DesktopSection> sections;
  final ValueChanged<DesktopSection> onOpen;
  final int pendingExcuses;

  @override
  Widget build(BuildContext context) {
    final groups = <SectionGroup, List<DesktopSection>>{};

    for (final section in sections) {
      groups.putIfAbsent(section.group, () => []).add(section);
    }

    return Scaffold(
      appBar: AppBar(
        title: const Text('المزيد'),
        actions: const [PhoneSyncAction()],
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(
          NzSpace.s4,
          NzSpace.s4,
          NzSpace.s4,
          NzSpace.s6,
        ),
        children: [
          const _AccountCard(),
          for (final entry in groups.entries) ...[
            _GroupLabel(entry.key.label),
            _Group(
              children: [
                for (final section in entry.value)
                  _DoorTile(
                    icon: section.icon,
                    label: section.label,
                    badge: section.id == 'excuses' ? pendingExcuses : 0,
                    onTap: () => onOpen(section),
                  ),
              ],
            ),
          ],
          const _GroupLabel('حول'),
          _Group(
            children: [
              _DoorTile(
                icon: NzIcons.sun,
                label: 'المظهر',
                onTap: () => showAppearanceSheet(context),
              ),
              _DoorTile(
                icon: NzIcons.informationCircle,
                label: 'حول التطبيق',
                onTap: () => openAboutApp(context, AdminConfig.about),
              ),
              _DoorTile(
                icon: NzIcons.star,
                label: 'حول المطوِّر',
                onTap: () => openAboutDeveloper(context),
              ),
            ],
          ),
          const _GroupLabel('الحساب'),
          _Group(
            children: [
              // 🔄 1.3.0 — الحساباتُ المحفوظة على الجهاز والتبديلُ بينها، كما في صفات التطبيق الأخرى.
              if (accountsAction(context) case final VoidCallback open)
                // كما في «المزيد» لصفات التطبيق الأخرى (MorePage): بلا شارةٍ حمراء — ليس أمراً ينتظر صاحبه.
                _DoorTile(
                  icon: otherAccountsOf(context) == 0 ? NzIcons.userPlus : NzIcons.review,
                  label: otherAccountsOf(context) == 0 ? 'إضافة حساب' : 'تبديل الحساب',
                  onTap: open,
                ),
              _DoorTile(
                icon: NzIcons.user,
                label: 'حسابي',
                onTap: () => openOwnAccount(context, AppScope.of(context).session),
              ),
              const _SignOutTile(),
            ],
          ),
          const SizedBox(height: NzSpace.s5),
          Center(
            child: Text(
              '${Brand.name} · ${Brand.domain}',
              style: NzType.caption.copyWith(color: context.nz.inkMuted),
            ),
          ),
        ],
      ),
    );
  }
}

/// بطاقةُ الحساب على أرضية الليل المنقوشة — العلامةُ ثم الاسمُ والمعهدُ والدورة،
/// ومبدّلُ المعاهد لمن له أكثرُ من واحد.
class _AccountCard extends StatelessWidget {
  const _AccountCard();

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);

    return ListenableBuilder(
      listenable: Listenable.merge([deps.session, deps.institutes]),
      builder: (context, _) {
        final snapshot = deps.session.snapshot;
        final switcher = deps.institutes;

        return ClipRRect(
          borderRadius: BorderRadius.circular(NzRadius.md),
          child: NzPattern(
            scale: 0.5,
            child: Padding(
              padding: const EdgeInsets.all(NzSpace.s4),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      const BrandGlyph(height: 44),
                      const SizedBox(width: NzSpace.s3),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              snapshot?.userName ?? '',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: NzType.title.copyWith(
                                color: NzBrand.star,
                                height: 1.4,
                              ),
                            ),
                            Text(
                              snapshot?.roles.map(roleLabelOf).join(' · ') ??
                                  '',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: NzType.caption.copyWith(
                                color: NzBrand.bronze,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: NzSpace.s4),
                  Container(
                    padding: const EdgeInsetsDirectional.fromSTEB(
                      NzSpace.s3,
                      NzSpace.s2,
                      NzSpace.s1,
                      NzSpace.s2,
                    ),
                    decoration: BoxDecoration(
                      color: NzBrand.nightRaised,
                      border: Border.all(color: NzBrand.nightLine),
                      borderRadius: BorderRadius.circular(NzRadius.sm),
                    ),
                    child: Row(
                      children: [
                        const NzIcon(
                          NzIcons.mosque,
                          size: 20,
                          color: NzBrand.bronze,
                        ),
                        const SizedBox(width: NzSpace.s3),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                snapshot?.institute.name ?? Brand.name,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: NzType.body.copyWith(
                                  color: NzBrand.star,
                                  fontWeight: FontWeight.w600,
                                  height: 1.5,
                                ),
                              ),
                              Text(
                                snapshot?.courseName ?? 'لا دورةَ جارية',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: NzType.caption.copyWith(
                                  color: NzColorTokens.dark.inkMuted,
                                ),
                              ),
                            ],
                          ),
                        ),
                        if (switcher.hasChoice)
                          TextButton(
                            style: TextButton.styleFrom(
                              foregroundColor: NzBrand.bronze,
                            ),
                            onPressed: () => _switch(context, deps),
                            child: const Text('بدّل'),
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }

  Future<void> _switch(BuildContext context, AppDependencies deps) async {
    final messenger = ScaffoldMessenger.of(context);
    final current = deps.session.snapshot?.institute.uuid;

    final chosen = await showModalBottomSheet<InstituteOption>(
      context: context,
      useRootNavigator: true,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: ListView(
          shrinkWrap: true,
          padding: const EdgeInsets.fromLTRB(
            NzSpace.s4,
            0,
            NzSpace.s4,
            NzSpace.s4,
          ),
          children: [
            Text(
              'بدّل المعهد',
              style: NzType.title.copyWith(color: context.nz.ink),
            ),
            const SizedBox(height: NzSpace.s1),
            Text(
              'التبديلُ يمسح مخزنَ هذا الجهاز ويسحب المعهدَ الجديد من الصفر — '
              'فقد يستغرق دقائق على معهدٍ قائمٍ منذ شهور.',
              style: NzType.caption.copyWith(color: context.nz.inkMuted),
            ),
            const SizedBox(height: NzSpace.s3),
            for (final option in deps.institutes.options)
              ListTile(
                leading: NzIcon(
                  option.uuid == current ? NzIcons.radioOn : NzIcons.radioOff,
                ),
                title: Text(option.name),
                subtitle: option.isActive ? null : const Text('موقوف'),
                onTap: option.uuid == current
                    ? null
                    : () => Navigator.of(context).pop(option),
              ),
          ],
        ),
      ),
    );

    if (chosen == null) {
      return;
    }

    try {
      await deps.institutes.switchTo(chosen.uuid);
    } on PendingWorkBlocksSwitch catch (blocked) {
      messenger.showSnackBar(SnackBar(content: Text(blocked.message)));
    } on Object catch (failure) {
      messenger.showSnackBar(SnackBar(content: Text(messageFor(failure))));
    }
  }
}

class _GroupLabel extends StatelessWidget {
  const _GroupLabel(this.label);

  final String label;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsetsDirectional.fromSTEB(
        NzSpace.s1,
        NzSpace.s5,
        NzSpace.s1,
        NzSpace.s2,
      ),
      child: Text(
        label,
        style: NzType.caption.copyWith(
          fontWeight: FontWeight.w600,
          color: context.nz.inkMuted,
        ),
      ),
    );
  }
}

/// بطاقةٌ بحدٍّ تجمع أبوابَ العائلة الواحدة، يفصل بينها خطّ.
class _Group extends StatelessWidget {
  const _Group({required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Container(
      decoration: BoxDecoration(
        color: c.surfaceRaised,
        border: Border.all(color: c.line),
        borderRadius: BorderRadius.circular(NzRadius.md),
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        children: [
          for (var i = 0; i < children.length; i++) ...[
            if (i > 0) Divider(height: 1, indent: 64, color: c.line),
            children[i],
          ],
        ],
      ),
    );
  }
}

class _DoorTile extends StatelessWidget {
  const _DoorTile({
    required this.icon,
    required this.label,
    required this.onTap,
    this.badge = 0,
    this.danger = false,
  });

  final String icon;
  final String label;
  final VoidCallback onTap;
  final int badge;
  final bool danger;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final fg = danger ? c.danger : c.ink;

    return InkWell(
      onTap: onTap,
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 56),
        child: Padding(
          padding: const EdgeInsets.symmetric(
            horizontal: NzSpace.s3,
            vertical: NzSpace.s2,
          ),
          child: Row(
            children: [
              Container(
                width: 40,
                height: 40,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: danger ? c.dangerSoft : c.bronzeSoft,
                  borderRadius: BorderRadius.circular(NzRadius.sm),
                ),
                child: NzIcon(
                  icon,
                  size: 22,
                  color: danger ? c.danger : c.bronzeInk,
                ),
              ),
              const SizedBox(width: NzSpace.s3),
              Expanded(
                child: Text(
                  label,
                  style: NzType.body.copyWith(
                    color: fg,
                    fontWeight: FontWeight.w500,
                  ),
                ),
              ),
              if (badge > 0) ...[
                CountBadge(count: badge),
                const SizedBox(width: NzSpace.s2),
              ],
              if (!danger)
                NzIcon(NzIcons.chevronLeft, size: 18, color: c.inkMuted),
            ],
          ),
        ),
      ),
    );
  }
}

class _SignOutTile extends StatelessWidget {
  const _SignOutTile();

  @override
  Widget build(BuildContext context) {
    return _DoorTile(
      icon: NzIcons.logout,
      label: 'تسجيل الخروج',
      danger: true,
      onTap: () => confirmAndSignOut(context),
    );
  }
}
