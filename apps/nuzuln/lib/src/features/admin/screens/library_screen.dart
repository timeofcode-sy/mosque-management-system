import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/sync_bar.dart';
import 'library/library_common.dart';
import 'library/library_doors.dart';

/// بابُ المكتبة — م.10.5، و🔄 1.2.3 هي بوّابةُ اللوحة نفسُها: لوحةٌ ليلية بأرقام المكتبة وفعلَيها، ثم
/// أبوابُها الستة يحمل كلٌّ منها خبرَه، ثم ما يُستحقّ قريباً وآخرُ ما أُرجع والأكثرُ قراءة وطيفُ الرفوف.
///
/// متّصلٌ كالإعلانات ([LibraryRepository]): إعارةُ كتابٍ من مخزنٍ قديم قد تُعير ما أُعير من جهازٍ
/// آخر، فبلا شبكةٍ يقول الباب «يحتاج اتصالاً».
class LibraryScreen extends StatelessWidget {
  const LibraryScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final scope = AppScope.of(context);
    final library = scope.library;
    final canSettings = scope.session.snapshot?.can('settings.manage') ?? false;

    return Scaffold(
      appBar: AppBar(title: const Text('المكتبة'), actions: const [PhoneSyncAction()]),
      body: LibraryOnline<(LibraryOverview, LibraryHub?)>(
        load: () async {
          final overview = await library.overview();

          return (overview, overview.enabled ? await library.hub() : null);
        },
        builder: (context, data, reload) {
          final (overview, hub) = data;

          Future<void> open(LibraryDoor door, {String? deskSearch, String? shelf, bool startNew = false}) async {
            await Navigator.of(context).push(
              MaterialPageRoute<void>(
                builder: (_) => LibraryDoorPage(door: door, deskSearch: deskSearch, shelf: shelf, startNew: startNew),
              ),
            );
            reload();
          }

          if (!overview.enabled || hub == null) {
            return ListView(
              children: [
                const SizedBox(height: 80),
                const EmptyState(
                  message: 'المكتبة غير مفعّلة في هذا المعهد.\nفعّلها من إعداداتها لتبدأ الفهرسة والإعارة، وتظهر «مكتبتي» للطلاب وأولياء أمورهم.',
                  icon: NzIcons.bookshelf,
                ),
                if (canSettings)
                  Center(
                    child: Padding(
                      padding: const EdgeInsets.only(top: NzSpace.s3),
                      child: FilledButton(onPressed: () => open(LibraryDoor.settings), child: const Text('تفعيل المكتبة')),
                    ),
                  ),
              ],
            );
          }

          final counts = overview.counts ?? const LibraryCounts();
          final titles = overview.shelves.fold<int>(0, (sum, shelf) => sum + (shelf.booksCount ?? 0));
          final leader = hub.leaders.firstOrNull;
          final challenge = hub.challenge;
          final lastReturn = hub.recent.firstOrNull?.returnedOn;
          final compact = context.isCompact;
          final statSize = compact ? 44.0 : 72.0;

          return ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: EdgeInsets.fromLTRB(context.gutter(), 16, context.gutter(), 96),
            children: [
              LibraryHero(
                compact: compact,
                overline: scope.session.snapshot?.institute.name,
                title: 'مكتبة الشباب واليافعين',
                line: 'هذا الشهر: ${hub.monthBooks} كتاباً قُرئت، و${hub.monthPages} صفحة.',
                actions: [
                  HeroAction(label: 'إعارةٌ أو إرجاع', icon: NzIcons.review, onPressed: () => open(LibraryDoor.desk)),
                  HeroAction(
                    label: 'كتابٌ جديد',
                    icon: NzIcons.plus,
                    primary: false,
                    onPressed: () => open(LibraryDoor.catalog, startNew: true),
                  ),
                ],
                stats: [
                  HexStat(value: '${counts.loanable}', label: 'نسخةً تُعار', icon: compact ? null : NzIcons.bookshelf, size: statSize),
                  HexStat(value: '${counts.active}', label: 'في أيدي القرّاء', icon: compact ? null : NzIcons.book, size: statSize),
                  HexStat(value: '${counts.overdue}', label: 'متأخرة', icon: compact ? null : NzIcons.warning, alert: counts.overdue > 0, size: statSize),
                  HexStat(value: '${counts.readers}', label: 'قارئاً أنجز', icon: compact ? null : NzIcons.trophy, size: statSize),
                ],
              ),
              const SizedBox(height: NzSpace.s4),
              DoorGrid(
                minWidth: compact ? 150 : 300,
                equalRows: true,
                children: [
                  DoorCard(
                    compact: compact,
                    icon: LibraryDoor.desk.icon,
                    title: LibraryDoor.desk.title,
                    about: 'أعِر بثلاث خطوات، وأرجِع بتقييمٍ ونقاطٍ تُحسب أمامك.',
                    news: '${counts.active} في الأيدي${counts.overdue > 0 ? ' · ${counts.overdue} متأخرة' : ''}',
                    tone: counts.overdue > 0 ? DoorTone.danger : DoorTone.neutral,
                    onTap: () => open(LibraryDoor.desk),
                  ),
                  DoorCard(
                    compact: compact,
                    icon: LibraryDoor.catalog.icon,
                    title: LibraryDoor.catalog.title,
                    about: 'الكتبُ بأغلفتها على رفوفها، والإضافةُ والاستيراد والتصدير.',
                    news: '$titles عنواناً على ${overview.shelves.length} رفوف',
                    onTap: () => open(LibraryDoor.catalog),
                  ),
                  DoorCard(
                    compact: compact,
                    icon: LibraryDoor.readers.icon,
                    title: LibraryDoor.readers.title,
                    about: 'أوائلُ كلّ مستوى، وملفُّ كلّ قارئ بكتبه ونقاطه.',
                    news: leader == null ? 'لا قراءة هذا الشهر بعد' : 'الأول هذا الشهر: ${leader.name ?? '—'}',
                    tone: DoorTone.bronze,
                    onTap: () => open(LibraryDoor.readers),
                  ),
                  DoorCard(
                    compact: compact,
                    icon: LibraryDoor.challenges.icon,
                    title: LibraryDoor.challenges.title,
                    about: 'أهدافٌ بعدد الكتب أو الصفحات في مدّة، بمكافأةٍ ووسام.',
                    news: challenge == null ? 'لا تحدّيَ جارياً' : '«${challenge.title}» · ${challenge.completionsCount} أتمّوه',
                    tone: challenge == null ? DoorTone.neutral : DoorTone.bronze,
                    onTap: () => open(LibraryDoor.challenges),
                  ),
                  DoorCard(
                    compact: compact,
                    icon: LibraryDoor.archive.icon,
                    title: LibraryDoor.archive.title,
                    about: 'كلُّ إعارةٍ أُرجعت بنقاطها، وتصحيحُ ما أُخطئ فيه.',
                    news: lastReturn == null ? 'لا إرجاعَ بعد' : 'آخر إرجاع: ${_since(lastReturn)}',
                    onTap: () => open(LibraryDoor.archive),
                  ),
                  if (canSettings)
                    DoorCard(
                      compact: compact,
                      icon: LibraryDoor.settings.icon,
                      title: LibraryDoor.settings.title,
                      about: 'التفعيل، وصيغةُ النقاط، وأوائلُ كلّ مستوى، واستيرادُ الملف القديم.',
                      news: 'لمدير المعهد',
                      onTap: () => open(LibraryDoor.settings),
                    ),
                ],
              ),
              const SizedBox(height: NzSpace.s4),
              DoorGrid(
                minWidth: 340,
                children: [
                  _Panel(
                    title: 'يُستحقّ قريباً',
                    icon: NzIcons.clock,
                    color: context.nz.warning,
                    empty: hub.dueSoon.isEmpty ? 'لا شيءَ يُستحقّ في الأيام الثلاثة القادمة.' : null,
                    children: [
                      for (final loan in hub.dueSoon)
                        InkWell(
                          onTap: () => open(LibraryDoor.desk, deskSearch: loan.book?.code),
                          child: _LoanLine(loan: loan),
                        ),
                    ],
                  ),
                  _Panel(
                    title: 'آخرُ ما أُرجع',
                    icon: NzIcons.star,
                    color: context.nz.bronzeInk,
                    empty: hub.recent.isEmpty ? 'لم يُرجع كتابٌ بعد.' : null,
                    children: [for (final loan in hub.recent) _ReturnLine(loan: loan)],
                  ),
                  _Panel(
                    title: 'الأكثرُ قراءة',
                    icon: NzIcons.star,
                    color: context.nz.bronzeInk,
                    empty: hub.popular.isEmpty ? 'يظهر هنا ما يتداوله القرّاء.' : null,
                    children: [
                      if (hub.popular.isNotEmpty)
                        BookShelfRow(
                          children: [
                            for (final book in hub.popular)
                              Stack(
                                clipBehavior: Clip.none,
                                children: [
                                  BookCover(title: book.title, author: book.author, coverPath: book.coverPath, shelfColor: book.shelf?.color, width: 64),
                                  PositionedDirectional(end: -6, top: -6, child: _ReadsBadge(count: book.readsCount)),
                                ],
                              ),
                          ],
                        ),
                      if (hub.leaders.isNotEmpty) ...[
                        const Divider(),
                        Text('أوائلُ الشهر', style: NzType.caption.copyWith(color: context.nz.inkMuted)),
                        for (final (index, entry) in hub.leaders.indexed) _LeaderLine(entry: entry, first: index == 0),
                      ],
                    ],
                  ),
                ],
              ),
              if (titles > 0) ...[
                const SizedBox(height: NzSpace.s4),
                _ShelvesSpectrum(
                  shelves: overview.shelves,
                  total: titles,
                  onShelf: (uuid) => open(LibraryDoor.catalog, shelf: uuid),
                ),
              ],
            ],
          );
        },
      ),
    );
  }

  static String _since(String date) {
    final then = DateTime.tryParse(date);

    if (then == null) {
      return date;
    }

    final now = DateTime.now();
    final days = DateTime(now.year, now.month, now.day).difference(then).inDays;

    return switch (days) {
      <= 0 => 'اليوم',
      1 => 'أمس',
      2 => 'منذ يومين',
      _ => 'منذ $days يوماً',
    };
  }
}

class _Panel extends StatelessWidget {
  const _Panel({required this.title, required this.icon, required this.color, required this.children, this.empty});

  final String title;
  final String icon;
  final Color color;
  final List<Widget> children;
  final String? empty;

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: EdgeInsets.zero,
      child: Padding(
        padding: const EdgeInsets.all(NzSpace.s4),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: NzSpace.s2,
          children: [
            LibrarySectionTitle(title: title, icon: icon, color: color),
            if (empty != null)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: NzSpace.s4),
                child: Text(empty!, textAlign: TextAlign.center, style: NzType.caption.copyWith(color: context.nz.inkMuted)),
              ),
            ...children,
          ],
        ),
      ),
    );
  }
}

class _LoanLine extends StatelessWidget {
  const _LoanLine({required this.loan});

  final LibraryLoan loan;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Row(
      spacing: NzSpace.s2,
      children: [
        if (loan.book != null) BookCover(title: loan.book!.title, coverPath: loan.book!.coverPath, shelfColor: loan.book!.shelf?.color, width: 34),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(loan.book?.title ?? '—', maxLines: 1, overflow: TextOverflow.ellipsis, style: NzType.label.copyWith(color: c.ink, fontWeight: FontWeight.w600)),
              Text(loan.student ?? '—', maxLines: 1, overflow: TextOverflow.ellipsis, style: NzType.caption.copyWith(color: c.inkMuted)),
            ],
          ),
        ),
        DueCountdownChip(daysLeft: loan.daysLeft ?? 0, overdue: loan.overdue),
      ],
    );
  }
}

class _ReturnLine extends StatelessWidget {
  const _ReturnLine({required this.loan});

  final LibraryLoan loan;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Row(
      spacing: NzSpace.s2,
      children: [
        BadgeMedal(icon: readingLevelIcons[loan.level] ?? NzIcons.undo, tier: 'bronze', size: 34),
        Expanded(
          child: Text(
            '${loan.student ?? '—'} ${loan.levelLabel ?? 'أرجع'} «${loan.book?.title ?? ''}»',
            style: NzType.caption.copyWith(color: c.ink),
          ),
        ),
        Text('+${libraryNumber(loan.points)}', textDirection: TextDirection.ltr, style: NzType.label.copyWith(color: c.bronzeInk, fontWeight: FontWeight.w700)),
      ],
    );
  }
}

class _ReadsBadge extends StatelessWidget {
  const _ReadsBadge({required this.count});

  final int count;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: 22,
      height: 22,
      alignment: Alignment.center,
      decoration: BoxDecoration(color: NzBrand.night, borderRadius: BorderRadius.circular(NzRadius.sm)),
      child: Text('$count', style: NzType.caption.copyWith(color: NzBrand.bronze, fontWeight: FontWeight.w700)),
    );
  }
}

class _LeaderLine extends StatelessWidget {
  const _LeaderLine({required this.entry, required this.first});

  final LeaderboardEntry entry;
  final bool first;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Row(
      spacing: NzSpace.s2,
      children: [
        NzIcon(first ? NzIcons.crown : NzIcons.medal, size: 16, color: first ? c.bronzeInk : c.inkMuted),
        Expanded(child: Text('${entry.name ?? '—'} · ${entry.level ?? ''}', maxLines: 1, overflow: TextOverflow.ellipsis)),
        Text(libraryNumber(entry.points), style: NzType.label.copyWith(color: c.ink)),
      ],
    );
  }
}

/// طيفُ الرفوف: كلُّ رفٍّ بلونه ونصيبه من الفهرس، ومنه يُفتح الفهرسُ عليه.
class _ShelvesSpectrum extends StatelessWidget {
  const _ShelvesSpectrum({required this.shelves, required this.total, required this.onShelf});

  final List<LibraryShelfRef> shelves;
  final int total;
  final ValueChanged<String> onShelf;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: NzSpace.s2,
      children: [
        ClipRRect(
          borderRadius: BorderRadius.circular(NzRadius.sm),
          child: SizedBox(
            height: 12,
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final shelf in shelves)
                  if ((shelf.booksCount ?? 0) > 0)
                    Expanded(
                      flex: shelf.booksCount!,
                      child: ColoredBox(color: BookCover.parseHex(shelf.color) ?? NzBrand.bronzeDeep),
                    ),
              ],
            ),
          ),
        ),
        Wrap(
          spacing: NzSpace.s3,
          runSpacing: NzSpace.s1,
          children: [
            for (final shelf in shelves)
              InkWell(
                onTap: () => onShelf(shelf.uuid),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: 4,
                  children: [
                    Container(width: 10, height: 10, color: BookCover.parseHex(shelf.color) ?? NzBrand.bronzeDeep),
                    Text('${shelf.name} (${shelf.booksCount ?? 0})', style: NzType.caption.copyWith(color: c.inkMuted)),
                  ],
                ),
              ),
          ],
        ),
      ],
    );
  }
}
