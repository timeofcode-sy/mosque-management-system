import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../../config.dart';
import '../di/app_scope.dart';
import 'announcements_screen.dart';
import 'circles_screen.dart';
import 'exams_screen.dart';
import 'sessions_log_screen.dart';
import '../../../widgets/badge_award_log.dart';
import '../../../widgets/lessons/lessons_day_view.dart';
import '../../../screens/account_screen.dart';
import '../../../screens/accounts_sheet.dart';

/// سطحُ الأستاذ على نمط الطالب ووليّ الأمر: الرئيسية · سجل الجلسات · الاختبارات · الإعلانات · المزيد.
///
/// كانت «سجل الجلسات» و«الإعلانات» أبواباً في شريط الرئيسية وقائمة ⋮؛ وصارت ألسنةً تُبقي كلَّ
/// بابٍ على حاله حين يُترك ويُعاد إليه. ويُبنى اللسانُ عند أوّل زيارة، فالإعلاناتُ والاختباراتُ —
/// وهما طلبا شبكة — لا تُبطئان الرئيسية التي فُتح التطبيقُ لها.
class TeacherShell extends StatefulWidget {
  const TeacherShell({super.key});

  @override
  State<TeacherShell> createState() => _TeacherShellState();
}

class _TeacherShellState extends State<TeacherShell> {
  int _index = 0;
  final Set<int> _visited = {0};

  static const _destinations = [
    (icon: NzIcons.home, label: 'الرئيسية'),
    (icon: NzIcons.clock, label: 'سجل الجلسات'),
    (icon: NzIcons.certificate, label: 'الاختبارات'),
    (icon: NzIcons.announcement, label: 'الإعلانات'),
    (icon: NzIcons.more, label: 'المزيد'),
  ];

  void _open(int index) {
    setState(() {
      _index = index;
      _visited.add(index);
    });
  }

  Widget _tab(int index) => switch (index) {
        0 => const CirclesScreen(),
        1 => const SessionsLogScreen(),
        2 => const ExamsScreen(),
        3 => const AnnouncementsScreen(),
        _ => const _More(),
      };

  /// 🔄 1.2.1 — الرجوعُ من لسانٍ غير الأول يعود إلى الرئيسية ولا يُخرج من التطبيق.
  @override
  Widget build(BuildContext context) => BackToHomeTab(atHome: _index == 0, onHome: () => _open(0), child: _tabs(context));

  /// 🔄 1.3.0 — [AdaptiveShell]: الشريطُ السفلي على الهاتف، وقائمةٌ جانبية على الحاسوب و«المزيد» أسفلها.
  Widget _tabs(BuildContext context) {
    final items = [
      for (var i = 0; i < _destinations.length; i++)
        PhoneNavItem(id: '$i', icon: _destinations[i].icon, label: _destinations[i].label),
    ];

    return AdaptiveShell(
      title: 'الأستاذ',
      selectedId: '$_index',
      onSelect: (id) => _open(int.parse(id)),
      items: items.sublist(0, items.length - 1),
      trailing: [items.last],
      body: IndexedStack(
        index: _index,
        children: [
          for (var i = 0; i < _destinations.length; i++)
            _visited.contains(i) ? TabNavigator(child: _tab(i)) : const SizedBox.shrink(),
        ],
      ),
    );
  }
}

class _More extends StatelessWidget {
  const _More();

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);
    final snapshot = deps.session.snapshot;

    return MorePage(
      app: AppConfig.about,
      userName: snapshot?.userName ?? 'حسابي',
      subtitle: [?snapshot?.institute.name, 'أستاذ'].join(' · '),
      entries: [
        // ✅ م.12.4 — الدروسُ الجماعية لمن أذن له المعهد بتسجيل حضورها.
        if ((snapshot?.lessonsEnabled ?? false) && (snapshot?.can('lessons.attendance') ?? false))
          MoreEntry(
            icon: NzIcons.mosque,
            label: 'الدروس الجماعية',
            subtitle: 'سجّل حضور الطلاب بمسح بطاقاتهم أو بالبحث عن أسمائهم',
            onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(
              builder: (_) => Scaffold(
                appBar: AppBar(title: const Text('الدروس الجماعية')),
                body: LessonsDayView(repository: deps.lessons, graceMinutes: snapshot?.lateGraceMinutes ?? 0),
              ),
            )),
          ),
        if (snapshot?.can('badges.award') ?? false)
          MoreEntry(
            icon: NzIcons.medal,
            label: 'سجل الأوسمة',
            subtitle: 'أوسمة طلاب حلقاتك، وسحب ما منحته أنت',
            onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(
              builder: (_) => BadgeAwardLogScreen(library: LibraryRepository(apiClient: deps.apiClient)),
            )),
          ),
        MoreEntry(
          icon: NzIcons.upload,
          label: 'زامِن الآن',
          subtitle: 'أرسِل ما سُجّل على هذا الجهاز واستقبِل الجديد',
          onTap: deps.sync.syncNow,
        ),
      ],
      onSignOut: () => _signOut(context),
      onAccount: () => openOwnAccount(context, deps.session),
      onAccounts: accountsAction(context),
      otherAccounts: otherAccountsOf(context),
    );
  }

  /// الخروجُ يمسح المخزن المحلي، فالمعلَّقُ يضيع — تحذيرٌ صريح قبل أن يقع.
  Future<void> _signOut(BuildContext context) async {
    final deps = AppScope.of(context);
    final pending = await deps.syncEngine.watchPendingCount().first;

    if (pending > 0 && context.mounted) {
      final confirmed = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('عملياتٌ لم تُزامَن'),
          content: Text(
            'ما زالت $pending عملية بانتظار المزامنة وستضيع بالخروج.\nزامِن أولاً إن كنت متّصلاً.',
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(context).pop(false),
              child: const Text('إلغاء'),
            ),
            FilledButton(
              onPressed: () => Navigator.of(context).pop(true),
              child: const Text('خروج على أي حال'),
            ),
          ],
        ),
      );

      if (confirmed != true) {
        return;
      }
    }

    await deps.session.signOut();
  }
}
