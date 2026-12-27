import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../../../widgets/lessons/lessons_day_view.dart';
import '../../di/app_scope.dart';
import '../../widgets/sync_bar.dart';
import 'lesson_cards_tab.dart';
import 'lesson_form_dialog.dart';
import 'lesson_reports_tab.dart';

/// ✅ م.12.4 — «الدروس الجماعية» في برنامج الإدارة: ألسنةٌ بحسب الصلاحية.
///
/// - **اليوم** (`lessons.attendance`): دروسُ اليوم وبابُ تسجيلها — بلا شبكة.
/// - **التقارير** (لأيّهما): قراءةٌ من المخزن، كصفحتها في اللوحة.
/// - **الدروس** و**التصنيفات** (`lessons.manage`): الإدارةُ عبر REST، والقراءةُ من المخزن.
/// - **البطاقات** (`student_cards.print`): بطاقاتُ الطلاب ذاتُ رمز QR، PDF يُطبع أو يُشارك.
class LessonsScreen extends StatelessWidget {
  const LessonsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);
    final snapshot = deps.session.snapshot;
    final canManage = snapshot?.can('lessons.manage') ?? false;
    final canTake = snapshot?.can('lessons.attendance') ?? false;
    final canPrint = snapshot?.can('student_cards.print') ?? false;

    final tabs = <(String, Widget)>[
      if (canTake) ('اليوم', LessonsDayView(repository: deps.lessons, graceMinutes: snapshot?.lateGraceMinutes ?? 0)),
      if (canManage) ('الدروس', const _LessonsTab()),
      if (canManage) ('التصنيفات', const _CategoriesTab()),
      if (canManage || canTake) ('التقارير', const LessonReportsTab()),
      if (canPrint) ('البطاقات', const LessonCardsTab()),
    ];

    return DefaultTabController(
      length: tabs.length,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('الدروس الجماعية'),
          actions: const [PhoneSyncAction()],
          bottom: TabBar(
            isScrollable: true,
            tabAlignment: TabAlignment.start,
            tabs: [for (final (label, _) in tabs) Tab(text: label)],
          ),
        ),
        body: TabBarView(children: [for (final (_, view) in tabs) view]),
      ),
    );
  }
}

class _LessonsTab extends StatelessWidget {
  const _LessonsTab();

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);

    return Scaffold(
      floatingActionButton: FloatingActionButton.extended(
        key: const ValueKey('new-lesson'),
        onPressed: () => showLessonForm(context),
        icon: const NzIcon(NzIcons.plus, size: 20),
        label: const Text('درس جديد'),
      ),
      body: StreamBuilder<List<LessonView>>(
        stream: deps.lessons.watchLessons(),
        builder: (context, snapshot) {
          final lessons = snapshot.data;

          if (lessons == null) {
            return const Center(child: CircularProgressIndicator());
          }

          if (lessons.isEmpty) {
            return Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Text(
                  'لا دروسَ بعد — أضف أوّلها: «مجلس التفسير كل جمعة» أو «محاضرة في السيرة».',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: context.nz.inkMuted),
                ),
              ),
            );
          }

          final groups = <String, List<LessonView>>{};
          for (final lesson in lessons) {
            groups.putIfAbsent(lesson.categoryName ?? 'بلا تصنيف', () => []).add(lesson);
          }

          return ListView(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 96),
            children: [
              for (final group in groups.entries) ...[
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 8),
                  child: Text('${group.key} (${group.value.length})', style: Theme.of(context).textTheme.titleSmall),
                ),
                for (final lesson in group.value)
                  Card(
                    margin: const EdgeInsets.only(bottom: 8),
                    child: ListTile(
                      key: ValueKey('lesson-${lesson.uuid}'),
                      enabled: true,
                      leading: NzIcon(NzIcons.mosque, color: lesson.isActive ? context.nz.primary : context.nz.inkMuted),
                      title: Text(lesson.title),
                      subtitle: Text([_when(lesson), lesson.audienceLabel].join('\n')),
                      isThreeLine: true,
                      trailing: lesson.isActive ? null : const NzTag('موقوف'),
                      onTap: () => showLessonForm(context, lesson: lesson),
                    ),
                  ),
              ],
            ],
          );
        },
      ),
    );
  }

  static const _weekdayNames = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];

  static String _when(LessonView lesson) {
    final time = lesson.startTime == null ? '' : ' · ${lesson.startTime}';

    if (!lesson.weekly) {
      return '${formatLongDate(lesson.startsOn)}$time';
    }

    final days = [for (final day in lesson.weekdays) _weekdayNames[day]].join('، ');

    return 'كل $days$time';
  }
}

class _CategoriesTab extends StatefulWidget {
  const _CategoriesTab();

  @override
  State<_CategoriesTab> createState() => _CategoriesTabState();
}

class _CategoriesTabState extends State<_CategoriesTab> {
  final _name = TextEditingController();
  String? _editing;

  @override
  void dispose() {
    _name.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    final deps = AppScope.of(context);
    final name = _name.text.trim();

    if (name.isEmpty) {
      return;
    }

    try {
      await deps.lessonsAdmin.saveCategory(uuid: _editing, name: name);
      _name.clear();
      setState(() => _editing = null);
      await deps.sync.syncNow();
    } on Object catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(messageFor(error))));
    }
  }

  Future<void> _delete(LessonCategoryRow category) async {
    final deps = AppScope.of(context);

    try {
      await deps.lessonsAdmin.deleteCategory(category.uuid);
      await deps.sync.syncNow();
    } on Object catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(messageFor(error))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);

    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            children: [
              Expanded(
                child: TextField(
                  key: const ValueKey('category-name'),
                  controller: _name,
                  onSubmitted: (_) => _save(),
                  decoration: InputDecoration(
                    labelText: _editing == null ? 'تصنيف جديد' : 'تعديل التصنيف',
                    hintText: 'سلسلة السيرة النبوية',
                    border: const OutlineInputBorder(),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              FilledButton(onPressed: _save, child: Text(_editing == null ? 'إضافة' : 'حفظ')),
            ],
          ),
        ),
        Expanded(
          child: StreamBuilder<List<LessonCategoryRow>>(
            stream: deps.lessons.watchCategories(),
            builder: (context, snapshot) {
              final categories = snapshot.data ?? const <LessonCategoryRow>[];

              if (categories.isEmpty) {
                return Center(child: Text('لا تصنيفات بعد.', style: TextStyle(color: context.nz.inkMuted)));
              }

              return ListView(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                children: [
                  for (final category in categories)
                    Card(
                      child: ListTile(
                        title: Text(category.name),
                        trailing: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            IconButton(
                              tooltip: 'تعديل',
                              onPressed: () => setState(() {
                                _editing = category.uuid;
                                _name.text = category.name;
                              }),
                              icon: const NzIcon(NzIcons.edit, size: 18),
                            ),
                            IconButton(
                              tooltip: 'حذف — تبقى دروسُه بلا تصنيف',
                              onPressed: () => _delete(category),
                              icon: const NzIcon(NzIcons.trash, size: 18),
                            ),
                          ],
                        ),
                      ),
                    ),
                ],
              );
            },
          ),
        ),
      ],
    );
  }
}
