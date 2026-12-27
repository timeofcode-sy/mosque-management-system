import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../../screens/account_screen.dart';
import '../../../screens/accounts_sheet.dart';
import '../config.dart';
import '../di/app_scope.dart';
import '../widgets/institute_menu.dart';
import '../widgets/sign_out.dart';
import '../widgets/sync_bar.dart';
import 'destinations.dart';
import 'phone_shell.dart';
import 'shell_controller.dart';
import 'sidebar_prefs.dart';

/// هيكلُ النافذة: قائمةٌ جانبية دائمة على اليمين، والشاشةُ الجارية إلى جانبها،
/// وشريطُ المزامنة أسفلَ الاثنين.
///
/// وعلى الهاتف (دون 600px) شريطٌ سفلي بدل القائمة: أربعةُ أبوابٍ و«المزيد»
/// ([phone_shell.dart]) — والأبوابُ والصلاحياتُ والمكدّساتُ هي هي.
///
/// ### 🔑 قرار م.6.3: بلا `go_router` — وهنا حُسمت المسألة المؤجَّلة من م.5.3
/// ([PLAN.md §7](../../../../../docs/PLAN.md))
///
/// كان السؤال: تنقّلُ الديسكتوب أعقد من ثماني شاشات، أفلا يستحقّ موجّهاً؟
/// والجواب لا، لثلاثة أسباب قِيست على هذا الهيكل بعد بنائه:
///
/// 1. **ما يبيعه الموجّه ليس مطلوباً هنا.** قيمتُه الأولى تحويلُ مسارٍ نصّيّ إلى
///    شجرةِ شاشات: روابطُ عميقة، وشريطُ عنوانٍ في المتصفّح، واستعادةُ حالةٍ من
///    نظام التشغيل. وهذا برنامجُ نافذةٍ واحدة على ويندوز بلا واحدةٍ من الثلاث.
/// 2. **كلُّ بابٍ يحتاج مكدّسَه** — مشرفٌ في منتصف استمارة طالب يفتح كشفَ
///    الحلقات ثم يعود فيجد استمارتَه كما تركها. وهذا ما يعطيه [IndexedStack] فوق
///    `Navigator` لكل باب مجاناً. ونظيرُه في الموجّه `StatefulShellRoute` — أي
///    **نفسُ هذا التركيب** بمفرداتٍ ثانية فوقه.
/// 3. **الأبوابُ تُرشَّح في زمن التشغيل** بـ`user.permissions`، لا جدولَ مساراتٍ
///    ثابتاً يُكتب مرّة. ومع الموجّه كان الحارسُ سيُكتب مرّتين: مرّةً في ترشيح
///    القائمة ومرّةً في `redirect` كي لا يُبلَغ المسارُ من غير القائمة.
///
/// فبقي التطبيقان — الأستاذُ والديسكتوب — على `Navigator` و`InheritedWidget`
/// واحد، ولم تدخل الحزمةُ ولا مفرداتُها.
class DesktopShell extends StatefulWidget {
  const DesktopShell({super.key});

  @override
  State<DesktopShell> createState() => _DesktopShellState();
}

class _DesktopShellState extends State<DesktopShell> {
  /// معرّفُ الباب لا رقمُه: ترشيحُ الأبواب يتغيّر مع اللقطة (تبديلُ معهدٍ يغيّر
  /// صلاحياتِ صاحبه)، ورقمٌ محفوظٌ كان سيشير إلى بابٍ آخر بعد أن تقصر القائمة.
  String? _selectedId;

  final Map<String, GlobalKey<NavigatorState>> _navigators = {};

  /// 🔑 م.6.5 — **الأبوابُ تُبنى عند أوّل زيارة لا عند الإقلاع.**
  ///
  /// [IndexedStack] يبني أبناءه كلَّهم ويعرض واحداً؛ وهو ما يعطي «لكلِّ بابٍ
  /// مكدّسُه» مجاناً (§2 البند 2). وكان بلا ثمنٍ ما دامت الأبوابُ placeholder،
  /// فلمّا مُلئت في هذه المرحلة صار الإقلاعُ يشغّل `initState` لخمسةَ عشرَ
  /// باباً — ومنها ثلاثةٌ تقرأ من الشبكة (`/admin/users` · `/admin/roles` ·
  /// `/admin/credentials`)، فيرسل التطبيقُ ثلاثةَ طلباتٍ لم يطلبها أحد ويعرض
  /// أخطاءَها لمن لم يفتح بابَها.
  ///
  /// فيُبنى البابُ عند أوّل اختيارٍ له **ويبقى مبنيّاً بعده** — فالمكدّسُ محفوظ
  /// كما كان، والثمنُ يُدفع لِما يُفتح وحده.
  final Set<String> _visited = {};

  /// طيُّ القائمة بخيار المشرف (يُحفظ). ودون 1024px تُطوى القائمةُ وحدها مهما كان الخيار.
  bool _collapsed = false;

  @override
  void initState() {
    super.initState();
    SidebarPrefs.loadCollapsed().then((value) {
      if (mounted && value != _collapsed) {
        setState(() => _collapsed = value);
      }
    });
  }

  void _toggleSidebar() {
    setState(() => _collapsed = !_collapsed);
    SidebarPrefs.saveCollapsed(_collapsed);
  }

  /// 🔄 1.1.0 — يفتح باباً من داخل باب ([ShellController]). على الهاتف: لسانُه إن كان في الشريط، وإلا فوق «المزيد».
  bool _open(String id) {
    final sections = visibleSections(AppScope.of(context).session.snapshot);
    final section = sections.where((s) => s.id == id).firstOrNull;

    if (section == null) {
      return false;
    }

    if (MediaQuery.sizeOf(context).width >= NzBreakpoint.medium) {
      _leave(id);
      setState(() => _selectedId = id);

      return true;
    }

    final tabs = splitPhoneTabs(sections);

    if (tabs.primary.any((s) => s.id == id)) {
      _leave(id);
      setState(() => _selectedId = id);

      return true;
    }

    _leave(moreTabId);

    setState(() {
      _selectedId = moreTabId;
      _visited.add(moreTabId);
    });

    // بعد أن يُبنى لسانُ «المزيد» إن لم يكن قد بُني: يُفتح البابُ فوق قائمته.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final navigator = _navigatorOf(moreTabId).currentState;

      navigator?.popUntil((route) => route.isFirst);
      navigator?.push(MaterialPageRoute<void>(builder: section.builder));
    });

    return true;
  }

  @override
  Widget build(BuildContext context) => ShellController(open: _open, child: _shell(context));

  Widget _shell(BuildContext context) {
    final session = AppScope.of(context).session;
    final sections = visibleSections(session.snapshot);

    if (sections.isEmpty) {
      return const _NoDoors();
    }

    final selected = sections.any((section) => section.id == _selectedId)
        ? _selectedId!
        : sections.first.id;

    // الهاتف (دون 600px): شريطٌ سفلي بأربعة أبوابٍ و«المزيد» بدل القائمة الجانبية.
    if (MediaQuery.sizeOf(context).width < NzBreakpoint.medium) {
      return _phone(context, sections);
    }

    _visited.add(selected);

    // الهوية: القائمةُ الكاملة (264px) من 1024px فما فوق، ودونها شريطُ التنقّل المطويّ (80px)؛
    // وفوقها يطويها المشرفُ بزرّ الطيّ ويوسّعها متى شاء.
    final narrow = MediaQuery.sizeOf(context).width < NzBreakpoint.expanded;
    final rail = narrow || _collapsed;

    return Scaffold(
      body: Column(
        children: [
          Expanded(
            child: Row(
              children: [
                _Sidebar(
                  sections: sections,
                  selectedId: selected,
                  rail: rail,
                  onToggle: narrow ? null : _toggleSidebar,
                  onSelect: (id) {
                    _leave(id, from: selected);
                    setState(() => _selectedId = id);
                  },
                ),
                Expanded(
                  child: IndexedStack(
                    index: sections.indexWhere((s) => s.id == selected),
                    children: [
                      for (final section in sections)
                        if (_visited.contains(section.id))
                          _SectionHost(
                            key: ValueKey(section.id),
                            navigatorKey: _navigators.putIfAbsent(
                              section.id,
                              GlobalKey<NavigatorState>.new,
                            ),
                            section: section,
                          )
                        else
                          SizedBox.shrink(key: ValueKey(section.id)),
                    ],
                  ),
                ),
              ],
            ),
          ),
          const AppSyncBar(),
        ],
      ),
    );
  }

  // ------------------------------------------------------------------ الهاتف

  /// هيكلُ الهاتف: الأبوابُ الأربعة الأولى ألسنةٌ في الشريط السفلي لكلٍّ مكدّسُه
  /// (كما في المكتب)، و«المزيد» لسانٌ خامس مكدّسُه يبدأ بقائمة الباقي.
  ///
  /// وزرُّ الرجوع في أندرويد يمرّ على اللسان الجاري أوّلاً: يغلق ما فُتح فيه،
  /// ثم يعود إلى اللسان الأول، ثم يُخرج من التطبيق — لا يُخرج من شاشةٍ في منتصف
  /// استمارة.
  Widget _phone(BuildContext context, List<DesktopSection> sections) {
    final tabs = splitPhoneTabs(sections);
    final ids = [for (final section in tabs.primary) section.id, moreTabId];
    final current = ids.contains(_selectedId) ? _selectedId! : ids.first;

    _visited.add(current);

    return _PendingExcuses(
      watches: sections.any((section) => section.id == 'excuses'),
      builder: (context, pending) {
        final excusesInMore = tabs.secondary.any((s) => s.id == 'excuses');

        return PopScope(
          canPop: false,
          onPopInvokedWithResult: (didPop, _) {
            if (!didPop) {
              _back(current, ids.first);
            }
          },
          child: Scaffold(
            body: Column(
              children: [
                Expanded(
                  child: IndexedStack(
                    index: ids.indexOf(current),
                    children: [
                      for (final id in ids)
                        if (!_visited.contains(id))
                          SizedBox.shrink(key: ValueKey(id))
                        else if (id == moreTabId)
                          _MoreHost(
                            key: const ValueKey(moreTabId),
                            navigatorKey: _navigatorOf(moreTabId),
                            sections: tabs.secondary,
                            pendingExcuses: pending,
                          )
                        else
                          _SectionHost(
                            key: ValueKey(id),
                            navigatorKey: _navigatorOf(id),
                            section: tabs.primary.firstWhere((s) => s.id == id),
                          ),
                    ],
                  ),
                ),
                // لا شريطَ مزامنةٍ على الهاتف: زرٌّ في شريط كل شاشةٍ العلوي (PhoneSyncAction).
              ],
            ),
            bottomNavigationBar: PhoneNavBar(
              selectedId: current,
              onSelect: (id) => _selectPhoneTab(id, current),
              items: [
                for (final section in tabs.primary)
                  PhoneNavItem(
                    id: section.id,
                    icon: section.icon,
                    label: phoneLabelOf(section),
                    badge: section.id == 'excuses' ? pending : 0,
                  ),
                PhoneNavItem(
                  id: moreTabId,
                  icon: NzIcons.grid,
                  label: 'المزيد',
                  badge: excusesInMore ? pending : 0,
                ),
              ],
            ),
          ),
        );
      },
    );
  }

  GlobalKey<NavigatorState> _navigatorOf(String id) =>
      _navigators.putIfAbsent(id, GlobalKey<NavigatorState>.new);

  /// ضغطُ اللسان الجاري ثانيةً يعيده إلى أوّل شاشاته — عادةُ الهواتف كلِّها.
  void _selectPhoneTab(String id, String current) {
    if (id == current) {
      _navigators[id]?.currentState?.popUntil((route) => route.isFirst);

      return;
    }

    _leave(id, from: current);
    setState(() => _selectedId = id);
  }

  /// 🔄 1.2.1 — البابُ المتروك يعود إلى أوّل شاشاته: من فتح صفحةً داخل بابٍ ثم انتقل إلى غيره ثم
  /// رجع، يجد البابَ من أوّله لا الصفحةَ الداخلية التي تركها.
  void _leave(String next, {String? from}) {
    final previous = from ?? _selectedId;

    if (previous != null && previous != next) {
      _navigators[previous]?.currentState?.popUntil((route) => route.isFirst);
    }
  }

  Future<void> _back(String current, String home) async {
    final navigator = _navigators[current]?.currentState;

    if (navigator != null && await navigator.maybePop()) {
      return;
    }

    if (current != home) {
      setState(() => _selectedId = home);

      return;
    }

    await SystemNavigator.pop();
  }
}

/// عدّادُ الأعذار المعلَّقة لشريط الهاتف.
///
/// تيّارُه يعيش في حالة هذا الودجت لا في الهيكل: تدويرُ الهاتف يعبر 600px فيخرج هيكلُ الهاتف من الشجرة
/// ثم يعود، و`watchExcuses` تيّارٌ لا يقبل إلا مستمعاً واحداً في عمره — فتيّارٌ محفوظٌ فوق هذا الموضع
/// كان يُسقط الشاشةَ كلَّها عند الرجوع («Stream has already been listened to»).
class _PendingExcuses extends StatefulWidget {
  const _PendingExcuses({required this.watches, required this.builder});

  /// `false` لمن ليس في أبوابه بابُ الأعذار.
  final bool watches;
  final Widget Function(BuildContext context, int pending) builder;

  @override
  State<_PendingExcuses> createState() => _PendingExcusesState();
}

class _PendingExcusesState extends State<_PendingExcuses> {
  /// تيّارٌ واحد يُبنى مرّةً — لا تيّارٌ جديد مع كل إطار يعيد الاشتراك.
  Stream<List<ExcuseView>>? _stream;

  @override
  Widget build(BuildContext context) {
    _stream = widget.watches
        ? _stream ?? AppScope.of(context).students.watchExcuses()
        : null;

    return StreamBuilder<List<ExcuseView>>(
      stream: _stream,
      builder: (context, snapshot) => widget.builder(
        context,
        (snapshot.data ?? const <ExcuseView>[])
            .where((excuse) => excuse.isPending)
            .length,
      ),
    );
  }
}

/// لسانُ «المزيد»: مكدّسٌ جذرُه قائمةُ الأبواب الباقية، والبابُ يُفتح فوقها.
class _MoreHost extends StatelessWidget {
  const _MoreHost({
    super.key,
    required this.navigatorKey,
    required this.sections,
    required this.pendingExcuses,
  });

  final GlobalKey<NavigatorState> navigatorKey;
  final List<DesktopSection> sections;
  final int pendingExcuses;

  @override
  Widget build(BuildContext context) {
    return Navigator(
      key: navigatorKey,
      onGenerateRoute: (settings) => MaterialPageRoute<void>(
        settings: settings,
        builder: (context) => MoreScreen(
          sections: sections,
          pendingExcuses: pendingExcuses,
          onOpen: (section) =>
              Navigator.of(context)
                  .push(MaterialPageRoute<void>(builder: section.builder)),
        ),
      ),
    );
  }
}

/// مكدّسُ بابٍ واحد — `Navigator` مستقلّ، فما يُفتح داخله لا يغطّي القائمة
/// الجانبية ولا يضيع حين ينتقل المستخدمُ إلى بابٍ آخر ويعود.
class _SectionHost extends StatelessWidget {
  const _SectionHost({
    super.key,
    required this.navigatorKey,
    required this.section,
  });

  final GlobalKey<NavigatorState> navigatorKey;
  final DesktopSection section;

  @override
  Widget build(BuildContext context) {
    return Navigator(
      key: navigatorKey,
      onGenerateRoute: (settings) =>
          MaterialPageRoute<void>(settings: settings, builder: section.builder),
    );
  }
}

/// القائمةُ الجانبية (`SideNav` في الهوية): 264px بعناوين أقسامٍ بحجم 12 وعناصرَ بارتفاع 40، والعنصرُ
/// الحاليّ bronze-soft بخطٍّ أثقل. وتحت 1024px تطوى إلى شريطٍ بعرض 80px أيقوناتُه وحدها (مع تلميح).
class _Sidebar extends StatelessWidget {
  const _Sidebar({
    required this.sections,
    required this.selectedId,
    required this.onSelect,
    required this.rail,
    required this.onToggle,
  });

  final List<DesktopSection> sections;
  final String selectedId;
  final ValueChanged<String> onSelect;
  final bool rail;

  /// `null` حين لا يملك المشرفُ الخيار (النافذةُ ضيّقة فالقائمةُ مطويّةٌ قسراً).
  final VoidCallback? onToggle;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final groups = <SectionGroup, List<DesktopSection>>{};

    for (final section in sections) {
      groups.putIfAbsent(section.group, () => []).add(section);
    }

    // بلا تحريكٍ للعرض عمداً: المحتوى يتبدّل بين القائمة الكاملة والأيقونات، والتحريكُ يُظهر الاثنين
    // في عرضٍ وسيط فيفيض أحدُهما. والتبديلُ الفوريّ أوضحُ وأرخص.
    return Container(
      width: rail ? NzSize.railWidth : NzSize.sidenavWidth,
      clipBehavior: Clip.hardEdge,
      decoration: BoxDecoration(
        color: c.surfaceRaised,
        border: BorderDirectional(end: BorderSide(color: c.line)),
      ),
      child: Column(
        children: [
          // رأسُ القائمة كما في الموقع: شعارُ المعهد وحده وبجانبه زرُّ الطيّ؛ وفي المطويّة الشعارُ مصغّراً وتحته الزرّ.
          if (rail)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: NzSpace.s3),
              child: Column(
                spacing: NzSpace.s2,
                children: [
                  InstituteLogo(
                    height: 44,
                    maxWidth: 52,
                    fallback: _InitialBadge(),
                  ),
                  if (onToggle != null) _CollapseButton(rail: rail, onTap: onToggle!),
                ],
              ),
            )
          else
            InstituteMenu(
              trailing: onToggle == null ? null : _CollapseButton(rail: rail, onTap: onToggle!),
            ),
          Expanded(
            // شريطُ تمرير القائمة عند أقصى اليمين (حافّة النافذة) لا بينها وبين المحتوى.
            child: Scrollbar(
              scrollbarOrientation: ScrollbarOrientation.right,
              child: ListView(
                padding: const EdgeInsets.symmetric(
                  horizontal: NzSpace.s3,
                  vertical: NzSpace.s2,
                ),
                children: [
                  for (final entry in groups.entries) ...[
                    if (!rail)
                      Padding(
                        padding: const EdgeInsetsDirectional.fromSTEB(
                          NzSpace.s3,
                          NzSpace.s4,
                          NzSpace.s3,
                          NzSpace.s1,
                        ),
                        child: Text(
                          entry.key.label,
                          style: NzType.caption.copyWith(
                            fontWeight: FontWeight.w600,
                            color: c.inkMuted,
                          ),
                        ),
                      )
                    else
                      const SizedBox(height: NzSpace.s3),
                    for (final section in entry.value)
                      _SidebarTile(
                        section: section,
                        selected: section.id == selectedId,
                        rail: rail,
                        onTap: () => onSelect(section.id),
                      ),
                  ],
                ],
              ),
            ),
          ),
          // شعارُ نزلاً في أسفل القائمة — ورأسُها لشعار المعهد.
          _NuzulnBrand(rail: rail),
          Divider(height: 1, color: c.line),
          _AccountFooter(rail: rail),
        ],
      ),
    );
  }
}

/// زرُّ طيّ القائمة وتوسيعها — كزرّ الموقع (`flux:sidebar.collapse`): مربّعٌ 40px في رأس القائمة بأيقونة «اللوحة الجانبية»
/// نفسِها، معكوسةً في الواجهة العربية، وتلميحٌ بالحالتين.
class _CollapseButton extends StatelessWidget {
  const _CollapseButton({required this.rail, required this.onTap});

  final bool rail;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final label = rail ? 'توسيع القائمة' : 'طيّ القائمة';
    final radius = BorderRadius.circular(NzRadius.md);

    return Tooltip(
      message: label,
      child: Semantics(
        button: true,
        label: label,
        child: Material(
          color: Colors.transparent,
          borderRadius: radius,
          child: InkWell(
            borderRadius: radius,
            hoverColor: c.surfaceSunken,
            onTap: onTap,
            child: SizedBox.square(
              dimension: 40,
              child: Center(
                child: CustomPaint(
                  size: const Size.square(20),
                  painter: _PanelIconPainter(
                    color: c.inkMuted,
                    mirrored: Directionality.of(context) == TextDirection.rtl,
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// أيقونةُ زرّ الطيّ في الموقع (Flux): مستطيلٌ مدوَّر الزوايا بخطٍّ عموديٍّ يفصل لوحةً جانبية — بالمقاييس نفسِها
/// (20×20، والخطّ 1.25)، ومعكوسةٌ في الواجهة العربية كما يعكسها الموقع (`rtl:rotate-180`).
class _PanelIconPainter extends CustomPainter {
  const _PanelIconPainter({required this.color, required this.mirrored});

  final Color color;
  final bool mirrored;

  @override
  void paint(Canvas canvas, Size size) {
    final unit = size.width / 20;
    final paint = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.25 * unit
      ..strokeCap = StrokeCap.round
      ..strokeJoin = StrokeJoin.round;

    if (mirrored) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }

    canvas
      ..drawRRect(
        RRect.fromRectAndRadius(
          Rect.fromLTRB(2.5 * unit, 3.75 * unit, 17.5 * unit, 16.25 * unit),
          Radius.circular(0.94 * unit),
        ),
        paint,
      )
      ..drawLine(Offset(7.5 * unit, 3.75 * unit), Offset(7.5 * unit, 16.25 * unit), paint);
  }

  @override
  bool shouldRepaint(_PanelIconPainter oldDelegate) =>
      oldDelegate.color != color || oldDelegate.mirrored != mirrored;
}

/// معهدٌ بلا شعارٍ في القائمة المطويّة: حرفُ اسمه الأول في مربّع — كما في الموقع.
class _InitialBadge extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final name = AppScope.of(context).session.snapshot?.institute.name ?? Brand.name;

    return Container(
      width: 40,
      height: 40,
      alignment: Alignment.center,
      decoration: BoxDecoration(color: c.surfaceSunken, borderRadius: BorderRadius.circular(NzRadius.md)),
      child: Text(
        name.characters.first,
        style: NzType.body.copyWith(fontWeight: FontWeight.w700, color: c.ink),
      ),
    );
  }
}

/// شعارُ نزلاً في أسفل القائمة — كما في الموقع: في الموسّعة العلامةُ بحجمٍ يُقرأ (48) وبجانبها وصفُ النظام على سطرين،
/// وفي المطويّة العلامةُ وحدها. والعلامةُ هي الكلمة نفسها فلا يُكتب «نزلاً» بجانبها.
class _NuzulnBrand extends StatelessWidget {
  const _NuzulnBrand({required this.rail});

  final bool rail;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Semantics(
      label: 'نزلاً · نظام إدارة الحلقات في المساجد والمعاهد',
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: NzSpace.s4, vertical: NzSpace.s2),
        child: rail
            ? const Center(child: BrandMark(size: 32))
            : Row(
                spacing: NzSpace.s3,
                children: [
                  const BrandMark(size: 48),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(
                          'نظام إدارة الحلقات',
                          style: NzType.body.copyWith(color: c.ink, fontWeight: FontWeight.w700),
                          overflow: TextOverflow.ellipsis,
                        ),
                        Text(
                          'في المساجد والمعاهد',
                          style: NzType.caption.copyWith(color: c.inkMuted),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ],
                    ),
                  ),
                ],
              ),
      ),
    );
  }
}

class _SidebarTile extends StatelessWidget {
  const _SidebarTile({
    required this.section,
    required this.selected,
    required this.rail,
    required this.onTap,
  });

  final DesktopSection section;
  final bool selected;
  final bool rail;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final fg = selected ? c.bronzeInk : c.ink;
    final radius = BorderRadius.circular(NzRadius.sm);

    final tile = Semantics(
      selected: selected,
      button: true,
      label: section.label,
      child: Material(
        color: selected ? c.bronzeSoft : Colors.transparent,
        borderRadius: radius,
        child: InkWell(
          borderRadius: radius,
          hoverColor: c.surfaceSunken,
          onTap: onTap,
          child: SizedBox(
            height: rail ? 48 : 40,
            child: Padding(
              padding: EdgeInsetsDirectional.symmetric(
                horizontal: rail ? 0 : NzSpace.s3,
              ),
              child: Row(
                mainAxisAlignment: rail
                    ? MainAxisAlignment.center
                    : MainAxisAlignment.start,
                children: [
                  NzIcon(section.icon, size: 22, color: fg),
                  if (!rail) ...[
                    const SizedBox(width: NzSpace.s3),
                    Expanded(
                      child: Text(
                        section.label,
                        overflow: TextOverflow.ellipsis,
                        style: NzType.label.copyWith(
                          fontSize: 14,
                          color: fg,
                          fontWeight: selected
                              ? FontWeight.w600
                              : FontWeight.w500,
                        ),
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ),
        ),
      ),
    );

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 1),
      child: rail ? Tooltip(message: section.label, child: tile) : tile,
    );
  }
}

/// اسمُ صاحب الجهاز وخروجُه — أسفلَ القائمة كما في كل برنامج مكتبي.
class _AccountFooter extends StatelessWidget {
  const _AccountFooter({this.rail = false});

  final bool rail;

  @override
  Widget build(BuildContext context) {
    final session = AppScope.of(context).session;
    final theme = Theme.of(context);
    final snapshot = session.snapshot;
    // 🔄 1.3.0 — الحساباتُ المحفوظة على الجهاز: `null` حين لا مبدّل (الاختبارات).
    final accounts = accountsAction(context);
    final switchAccount = accounts == null
        ? null
        : IconButton(
            tooltip: 'تبديل الحساب',
            icon: NzIcon(NzIcons.userPlus, size: rail ? 22 : 18),
            onPressed: accounts,
          );

    if (rail) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: NzSpace.s2),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ?switchAccount,
            IconButton(
              tooltip: 'حسابي',
              icon: const NzIcon(NzIcons.user, size: 22),
              onPressed: () => openOwnAccount(context, session),
            ),
            const AboutMenuButton(app: AdminConfig.about),
            IconButton(
              tooltip: 'خروج — ${snapshot?.userName ?? ''}',
              icon: const NzIcon(NzIcons.logout, size: 22),
              onPressed: () => confirmAndSignOut(context),
            ),
          ],
        ),
      );
    }

    // سطحٌ شفّاف: القائمةُ ملوَّنة، وتموّجُ اللمس يُرسم على أقرب Material.
    return Material(
      type: MaterialType.transparency,
      child: ListTile(
        dense: true,
        leading: const NzIcon(NzIcons.user),
        title: Text(
          snapshot?.userName ?? '',
          style: theme.textTheme.bodyMedium,
          overflow: TextOverflow.ellipsis,
        ),
        subtitle: Text(
          snapshot?.roles.join(' · ') ?? '',
          style: theme.textTheme.labelSmall,
          overflow: TextOverflow.ellipsis,
        ),
        onTap: () => openOwnAccount(context, session),
        trailing: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            ?switchAccount,
            const AboutMenuButton(app: AdminConfig.about),
            IconButton(
              tooltip: 'خروج',
              icon: const NzIcon(NzIcons.logout, size: 18),
              onPressed: () => confirmAndSignOut(context),
            ),
          ],
        ),
      ),
    );
  }
}

/// حسابٌ دخل ولا بابَ له في هذا المعهد.
///
/// لا يقع لدورٍ مسنَد صحيحاً، لكنه يقع لحسابٍ نُزعت أدوارُه وهو داخلٌ — والبديلُ
/// عنه نافذةٌ بيضاء لا يعرف صاحبُها أدخل أم لا.
class _NoDoors extends StatelessWidget {
  const _NoDoors();

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 420),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              const EmptyState(
                icon: NzIcons.lockClosed,
                message:
                    'لا تملك صلاحيةً واحدة في هذا المعهد.\n'
                    'راجِع مديرَ المعهد ليُسند إليك دوراً.',
              ),
              const SizedBox(height: 12),
              const InstituteMenu(compact: true),
              const SizedBox(height: 12),
              OutlinedButton.icon(
                onPressed: () => confirmAndSignOut(context),
                icon: const NzIcon(NzIcons.logout, size: 18),
                label: const Text('خروج'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
