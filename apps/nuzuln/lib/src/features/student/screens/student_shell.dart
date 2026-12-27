import '../../../widgets/lessons/lessons_record_screen.dart';
import 'package:flutter/material.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../../config.dart';
import '../../../widgets/achievements_view.dart';
import '../../../widgets/library_view.dart';
import '../di/app_scope.dart';
import 'attendance_screen.dart';
import 'behavior_screen.dart';
import 'home_screen.dart';
import 'progress_screen.dart';
import '../../../screens/account_screen.dart';
import '../../../screens/accounts_sheet.dart';

/// سطحُ الطالب: خمسةُ ألسنةٍ في الشريط السفلي — الرئيسية · حضوري · حفظي · سلوكي · المزيد.
///
/// كانت الأبوابُ أزراراً تحت أرقام الرئيسية تُفتح فوقها؛ والألسنةُ تُبقي كلَّ بابٍ على حاله
/// حين يُترك ويُعاد إليه. **ويُبنى اللسانُ عند أوّل زيارة** لا عند الإقلاع: كلُّ لسانٍ طلبٌ
/// على الشبكة، وأربعةُ طلباتٍ معاً على شبكة المسجد تُبطئ الرئيسية التي فُتح التطبيقُ لها.
class StudentShell extends StatefulWidget {
  const StudentShell({super.key});

  @override
  State<StudentShell> createState() => _StudentShellState();
}

class _StudentShellState extends State<StudentShell> {
  int _index = 0;
  final Set<int> _visited = {0};

  static const _destinations = [
    (icon: NzIcons.home, label: 'الرئيسية'),
    (icon: NzIcons.attendance, label: 'حضوري'),
    (icon: NzIcons.mushaf, label: 'حفظي'),
    (icon: NzIcons.star, label: 'سلوكي'),
    (icon: NzIcons.more, label: 'المزيد'),
  ];

  void _open(int index) {
    setState(() {
      _index = index;
      _visited.add(index);
    });
  }

  Widget _tab(int index) => switch (index) {
        0 => HomeScreen(onOpenTab: _open),
        1 => const AttendanceScreen(),
        2 => const ProgressScreen(),
        3 => const BehaviorScreen(),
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
      title: 'الطالب',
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
    final scope = AppScope.of(context);
    final session = scope.session;
    final snapshot = session.snapshot;

    return MorePage(
      app: AppConfig.about,
      userName: snapshot?.userName ?? 'حسابي',
      subtitle: [?snapshot?.institute.name, 'طالب'].join(' · '),
      // م.10.5 — الأوسمةُ دائماً، والمكتبةُ إن فعّلها المعهد.
      entries: [
        MoreEntry(
          icon: NzIcons.medal,
          label: 'إنجازاتي',
          subtitle: 'أوسمتي وما بقي على التالي وجدار شرف حلقتي',
          onTap: () => openAchievements(context),
        ),
        if (snapshot?.libraryEnabled ?? false)
          MoreEntry(
            icon: NzIcons.bookshelf,
            label: 'مكتبتي',
            subtitle: 'ما أقرؤه ورفّي ولوحة تميّز مستواي',
            onTap: () => openLibrary(context),
          ),
        // ✅ م.12.7 — سجلُّه في الدروس الجماعية.
        if (snapshot?.lessonsEnabled ?? false)
          MoreEntry(
            icon: NzIcons.mosque,
            label: 'دروسي الجماعية',
            subtitle: 'حضوري في الدروس والمحاضرات ونقاطها',
            onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(
              builder: (_) => LessonsRecordScreen(load: () async => (await AppScope.of(context).repository.lessons()).ui),
            )),
          ),
      ],
      onSignOut: session.signOut,
      onAccount: () => openOwnAccount(context, session),
      onAccounts: accountsAction(context),
      otherAccounts: otherAccountsOf(context),
    );
  }
}

/// يفتح «إنجازاتي» — من الرئيسية ومن «المزيد».
void openAchievements(BuildContext context) {
  final repository = AppScope.of(context).repository;

  Navigator.of(context).push(
    MaterialPageRoute<void>(
      builder: (_) => AchievementsScreen(load: () async => (await repository.badges()).ui),
    ),
  );
}

/// يفتح «مكتبتي» ومنها الفهرس.
void openLibrary(BuildContext context) {
  final repository = AppScope.of(context).repository;

  Navigator.of(context).push(
    MaterialPageRoute<void>(
      builder: (context) => LibraryScreen(
        load: () async => (await repository.library()).ui,
        onBrowse: () => Navigator.of(context).push(
          MaterialPageRoute<void>(
            builder: (_) => LibraryCatalogScreen(load: (shelf) async => (await repository.libraryCatalog(shelf: shelf)).ui),
          ),
        ),
      ),
    ),
  );
}
