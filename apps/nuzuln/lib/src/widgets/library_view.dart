import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

/// «مكتبتي» — م.10.5: بطاقةُ القارئ بمستواه ونقاطه ورتبته، وما يقرؤه الآن بموعده، ورفُّ ما أنجزه
/// على خشب الهوية، والتحدّياتُ الجارية، ولوحةُ تميّز مستواه. للطالب ولوليّ أمره عن ابنه.
class LibraryScreen extends StatelessWidget {
  const LibraryScreen({super.key, required this.load, this.ownerName, this.onBrowse});

  final Future<Loaded<ReaderProfile>> Function() load;
  final String? ownerName;

  /// تصفّحُ الفهرس — للطالب وحده.
  final VoidCallback? onBrowse;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(ownerName == null ? 'مكتبتي' : 'القراءة · $ownerName'),
        actions: [
          if (onBrowse != null)
            TextButton.icon(onPressed: onBrowse, icon: const NzIcon(NzIcons.bookshelf, size: 18), label: const Text('الفهرس')),
        ],
      ),
      body: SnapshotView<ReaderProfile>(
        load: load,
        errorMessageBuilder: messageFor,
        builder: (context, profile) => LibraryBody(profile: profile, onBrowse: onBrowse),
      ),
    );
  }
}

class LibraryBody extends StatelessWidget {
  const LibraryBody({super.key, required this.profile, this.onBrowse});

  final ReaderProfile profile;
  final VoidCallback? onBrowse;

  @override
  Widget build(BuildContext context) {
    final board = profile.leaderboard;
    final myLevel = board?.levels.where((level) => level.level == board.me?.level).firstOrNull ?? board?.levels.firstOrNull;
    final running = profile.challenges.firstOrNull;
    final period = switch (board?.period) {
      'course' => 'في الدورة',
      'all' => 'منذ البداية',
      _ => 'هذا الشهر',
    };

    void open(String title, List<Widget> children) => Navigator.of(context).push(
          MaterialPageRoute<void>(
            builder: (_) => Scaffold(
              appBar: AppBar(title: Text(title)),
              body: ListView(padding: const EdgeInsets.only(bottom: NzSpace.s6), children: children),
            ),
          ),
        );

    // 🔄 1.2.1 — بوّابةٌ لا قائمةٌ طويلة: البطاقةُ وما يُقرأ الآن، ثم أبوابٌ يحمل كلٌّ منها خبره.
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _ReaderCard(profile: profile),
        _Heading('أقرأ الآن'),
        if (profile.current.isEmpty)
          _Hint(
            text: 'لا كتابَ معك الآن — اختر كتابك التالي من المكتبة.',
            action: onBrowse == null ? null : TextButton(onPressed: onBrowse, child: const Text('تصفّح الفهرس')),
          )
        else
          for (final loan in profile.current) _CurrentLoan(loan: loan),
        Padding(
          padding: const EdgeInsets.fromLTRB(NzSpace.s4, NzSpace.s5, NzSpace.s4, 0),
          child: DoorGrid(
            minWidth: 260,
            children: [
              DoorCard(
                icon: NzIcons.bookshelf,
                title: 'رفّي',
                about: 'كلُّ كتابٍ أتممتَه بمستوى إنجازك فيه ونقاطه.',
                news: profile.shelf.isEmpty ? 'رفٌّ ينتظر كتابه الأول' : '${profile.shelf.length} على الرف',
                tone: profile.shelf.isEmpty ? DoorTone.neutral : DoorTone.bronze,
                onTap: () => open('رفّي', [
                  if (profile.shelf.isEmpty)
                    const _Hint(text: 'يقف هنا كلُّ كتابٍ تُتمّه — بمستوى إنجازك فيه ونقاطه.')
                  else ...[
                    Padding(
                      padding: const EdgeInsets.fromLTRB(NzSpace.s4, NzSpace.s4, NzSpace.s4, 0),
                      child: Text(
                        '${profile.booksRead} كتاباً · ${profile.pagesRead} صفحة · ${_number(profile.points)} نقطة قراءة',
                        style: NzType.label.copyWith(color: context.nz.inkMuted),
                      ),
                    ),
                    const SizedBox(height: NzSpace.s3),
                    for (var i = 0; i < profile.shelf.length; i += 3)
                      BookShelfRow(
                        children: [
                          for (final loan in profile.shelf.skip(i).take(3))
                            Builder(builder: (context) => _ShelfBook(loan: loan, onTap: () => _showLoan(context, loan))),
                        ],
                      ),
                    const SizedBox(height: NzSpace.s4),
                    // تحت الرفّ سجلُّه: كلُّ كتابٍ بمستوى إنجازه ونقاطه، ولمستُه تفتح تفصيلها.
                    for (final loan in profile.shelf)
                      Builder(
                        builder: (context) => ListTile(
                          onTap: () => _showLoan(context, loan),
                          leading: loan.book == null
                              ? null
                              : BookCover(title: loan.book!.title, author: loan.book!.author, coverPath: loan.book!.coverPath, shelfColor: loan.book!.shelf?.color, width: 44),
                          title: Text(loan.book?.title ?? '—'),
                          subtitle: loan.levelLabel == null ? null : Text(loan.levelLabel!),
                          trailing: Text('+${_number(loan.points)}', textDirection: TextDirection.ltr, style: NzType.title.copyWith(color: context.nz.bronzeInk)),
                        ),
                      ),
                  ],
                ]),
              ),
              DoorCard(
                icon: NzIcons.flame,
                title: 'تحدّيات القراءة',
                about: 'أهدافٌ في مدّة، بنقاطٍ ووسام.',
                news: running == null
                    ? 'لا تحدّيَ جارياً'
                    : (running.completed ? 'أتممتَ «${running.title}»' : '${running.booksDone} من ${running.targetBooks} · ${running.title}'),
                tone: running == null ? DoorTone.neutral : DoorTone.bronze,
                onTap: () => open('تحدّيات القراءة', [
                  if (profile.challenges.isEmpty)
                    const _Hint(text: 'لا تحدّيَ جارياً الآن — يعلنه أمينُ المكتبة.')
                  else ...[
                    const SizedBox(height: NzSpace.s3),
                    for (final challenge in profile.challenges) _ChallengeCard(challenge: challenge),
                  ],
                ]),
              ),
              if (myLevel != null)
                DoorCard(
                  icon: NzIcons.trophy,
                  title: 'لوحة التميّز',
                  about: 'أوائلُ مستوى «${myLevel.level}» $period.',
                  news: board?.me?.rank == null ? 'لم تُحسب رتبتك بعد' : 'المرتبة ${board!.me!.rank} من ${board.me!.of}',
                  tone: (board?.me?.rank ?? 99) <= 3 ? DoorTone.bronze : DoorTone.neutral,
                  onTap: () => open('لوحة التميّز', [
                    _Heading('مستوى «${myLevel.level}» $period'),
                    _LevelBoard(level: myLevel, me: board!.me),
                  ]),
                ),
              if (onBrowse != null)
                DoorCard(
                  icon: NzIcons.book,
                  title: 'الفهرس',
                  about: 'كتبُ المكتبة بأغلفتها، وما هو متاحٌ الآن.',
                  news: 'اختر كتابك التالي',
                  onTap: onBrowse!,
                ),
            ],
          ),
        ),
        const SizedBox(height: NzSpace.s5),
      ],
    );
  }

  static String _number(num value) => value == value.roundToDouble() ? '${value.round()}' : '$value';

  static void _showLoan(BuildContext context, LibraryLoan loan) {
    final c = context.nz;
    final book = loan.book;
    final breakdown = loan.pointsBreakdown ?? const {};
    final returned = DateTime.tryParse(loan.returnedOn ?? '');

    String number(Object? value) {
      final n = value is num ? value : num.tryParse('$value') ?? 0;

      return n == n.roundToDouble() ? '${n.round()}' : '$n';
    }

    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      builder: (context) => Padding(
        padding: const EdgeInsets.fromLTRB(NzSpace.s5, 0, NzSpace.s5, NzSpace.s6),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          spacing: NzSpace.s3,
          children: [
            if (book != null)
              BookCover(title: book.title, author: book.author, coverPath: book.coverPath, shelfColor: book.shelf?.color, width: 120),
            Text(book?.title ?? '—', textAlign: TextAlign.center, style: NzType.title.copyWith(color: c.ink)),
            if (book?.author != null) Text(book!.author!, style: NzType.caption.copyWith(color: c.inkMuted)),
            Wrap(
              spacing: NzSpace.s2,
              alignment: WrapAlignment.center,
              children: [
                if (loan.levelLabel != null) NzTag(loan.levelLabel!, bronze: true),
                NzTag('+${number(loan.points)} نقطة'),
                if (returned != null) NzTag(formatLongDate(returned, withWeekday: false), bronze: true),
              ],
            ),
            if (breakdown.containsKey('level'))
              Container(
                padding: const EdgeInsets.all(NzSpace.s3),
                decoration: BoxDecoration(color: c.bronzeSoft, borderRadius: BorderRadius.circular(NzRadius.md)),
                child: Column(
                  spacing: NzSpace.s1,
                  children: [
                    for (final (label, key) in [('التصنيف × مستوى الإنجاز', 'level'), ('الصفحات', 'pages'), ('الالتزام بالموعد', 'on_time')])
                      Row(
                        children: [
                          Expanded(child: Text(label, style: NzType.caption.copyWith(color: c.bronzeInk))),
                          Text(number(breakdown[key]), style: NzType.label.copyWith(color: c.bronzeInk)),
                        ],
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

class _ReaderCard extends StatelessWidget {
  const _ReaderCard({required this.profile});

  final ReaderProfile profile;

  @override
  Widget build(BuildContext context) {
    final level = profile.readerLevel;
    final me = profile.leaderboard?.me;
    final points = profile.points == profile.points.roundToDouble() ? '${profile.points.round()}' : '${profile.points}';
    final tier = switch (level.index) {
      >= 3 => 'gold',
      2 => 'silver',
      _ => 'bronze',
    };

    return Container(
      margin: const EdgeInsets.fromLTRB(NzSpace.s4, NzSpace.s4, NzSpace.s4, 0),
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(color: NzBrand.night, borderRadius: BorderRadius.circular(NzRadius.md)),
      child: Stack(
        children: [
          const Positioned.fill(child: NzPattern(scale: 0.8)),
          Padding(
            padding: const EdgeInsets.all(NzSpace.s4),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: NzSpace.s3,
              children: [
                Row(
                  spacing: NzSpace.s4,
                  children: [
                    SizedBox(
                      width: 76,
                      height: 76,
                      child: Stack(
                        alignment: Alignment.center,
                        children: [
                          SizedBox.expand(
                            child: CircularProgressIndicator(
                              value: level.progress / 100,
                              strokeWidth: 4,
                              color: NzBrand.bronze,
                              backgroundColor: NzBrand.nightLine,
                            ),
                          ),
                          BadgeMedal(icon: NzIcons.book, tier: tier, size: 48),
                        ],
                      ),
                    ),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        spacing: 2,
                        children: [
                          Text(level.name, style: NzType.title.copyWith(color: NzBrand.mist)),
                          Text(
                            level.nextAt == null ? 'بلغتَ أعلى المستويات' : 'بقي ${level.nextAt! - profile.points.floor()} نقطة على المستوى التالي',
                            style: NzType.caption.copyWith(color: NzBrand.bronze),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                Row(
                  children: [
                    _Figure(value: points, label: 'نقطة قراءة'),
                    _Figure(value: '${profile.booksRead}', label: 'كتاباً'),
                    _Figure(value: '${profile.pagesRead}', label: 'صفحة'),
                    _Figure(
                      value: me?.rank == null ? '—' : '${me!.rank}',
                      label: me?.level == null ? 'رتبتي' : 'في ${me!.level}',
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _Figure extends StatelessWidget {
  const _Figure({required this.value, required this.label});

  final String value;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Column(
        children: [
          Text(value, style: NzType.title.copyWith(color: NzBrand.bronze, fontWeight: FontWeight.w700)),
          Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: NzType.caption.copyWith(color: NzBrand.mist)),
        ],
      ),
    );
  }
}

class _Heading extends StatelessWidget {
  const _Heading(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(NzSpace.s4, NzSpace.s5, NzSpace.s4, NzSpace.s3),
        child: Text(text, style: Theme.of(context).textTheme.titleMedium),
      );
}

class _Hint extends StatelessWidget {
  const _Hint({required this.text, this.action});

  final String text;
  final Widget? action;

  @override
  Widget build(BuildContext context) => Card(
        margin: const EdgeInsets.symmetric(horizontal: NzSpace.s4),
        child: Padding(
          padding: const EdgeInsets.all(NzSpace.s4),
          child: Row(
            children: [
              Expanded(child: Text(text, style: NzType.body.copyWith(color: context.nz.inkMuted))),
              ?action,
            ],
          ),
        ),
      );
}

class _CurrentLoan extends StatelessWidget {
  const _CurrentLoan({required this.loan});

  final LibraryLoan loan;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final book = loan.book;
    final due = DateTime.tryParse(loan.dueOn ?? '');

    return Card(
      margin: const EdgeInsets.fromLTRB(NzSpace.s4, 0, NzSpace.s4, NzSpace.s2),
      child: Padding(
        padding: const EdgeInsets.all(NzSpace.s3),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: NzSpace.s4,
          children: [
            if (book != null)
              BookCover(title: book.title, author: book.author, coverPath: book.coverPath, shelfColor: book.shelf?.color, width: 84),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: NzSpace.s2,
                children: [
                  Text(book?.title ?? '—', style: NzType.title.copyWith(color: c.ink)),
                  if (book?.author != null) Text(book!.author!, style: NzType.caption.copyWith(color: c.inkMuted)),
                  DueCountdownChip(daysLeft: loan.daysLeft ?? 0, overdue: loan.overdue),
                  if (due != null)
                    Text(
                      loan.overdue
                          ? 'كان موعدُه ${formatLongDate(due, withYear: false)}، فأرجِعه في أقرب وقت.'
                          : 'أرجِعه قبل ${formatLongDate(due, withYear: false)} وتنل نقاط الالتزام.',
                      style: NzType.caption.copyWith(color: c.inkMuted),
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

class _ShelfBook extends StatelessWidget {
  const _ShelfBook({required this.loan, required this.onTap});

  final LibraryLoan loan;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final book = loan.book;

    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.only(top: NzSpace.s2),
        child: book == null
            ? const SizedBox(width: 100, height: 150)
            : BookCover(title: book.title, author: book.author, coverPath: book.coverPath, shelfColor: book.shelf?.color, width: 100),
      ),
    );
  }
}

class _ChallengeCard extends StatelessWidget {
  const _ChallengeCard({required this.challenge});

  final ReadingChallenge challenge;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final reward = challenge.rewardPoints == challenge.rewardPoints.roundToDouble()
        ? '${challenge.rewardPoints.round()}'
        : '${challenge.rewardPoints}';

    return Card(
      margin: const EdgeInsets.fromLTRB(NzSpace.s4, 0, NzSpace.s4, NzSpace.s2),
      child: Padding(
        padding: const EdgeInsets.all(NzSpace.s4),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: NzSpace.s2,
          children: [
            Row(
              spacing: NzSpace.s2,
              children: [
                NzIcon(NzIcons.flame, color: challenge.completed ? c.success : c.bronzeInk),
                Expanded(child: Text(challenge.title, style: NzType.label.copyWith(color: c.ink, fontWeight: FontWeight.w700))),
                NzTag(challenge.completed ? 'أنجزتَه' : '+$reward نقطة', bronze: !challenge.completed),
              ],
            ),
            ClipRRect(
              borderRadius: BorderRadius.circular(NzRadius.sm),
              child: LinearProgressIndicator(
                value: challenge.fraction,
                minHeight: 8,
                color: challenge.completed ? c.success : c.bronzeInk,
                backgroundColor: c.surfaceSunken,
              ),
            ),
            Text(
              challenge.completed
                  ? 'أتممتَ التحدّي — بارك الله فيك.'
                  : '${challenge.booksDone} من ${challenge.targetBooks} كتب · بقي ${challenge.daysLeft} يوماً${challenge.shelf == null ? '' : ' · من «${challenge.shelf}»'}',
              style: NzType.caption.copyWith(color: c.inkMuted),
            ),
          ],
        ),
      ),
    );
  }
}

class _LevelBoard extends StatelessWidget {
  const _LevelBoard({required this.level, required this.me});

  final LeaderboardLevel level;
  final LeaderboardMe? me;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    String number(num value) => value == value.roundToDouble() ? '${value.round()}' : '$value';

    PodiumEntry entry(LeaderboardEntry e) => (
          rank: e.rank,
          name: e.name ?? 'قارئ',
          detail: '${number(e.points)} نقطة',
          photoPath: e.photoPath,
          isMe: e.isMe,
        );

    final rest = level.entries.skip(3).toList();
    final meOutside = me?.rank != null && !level.entries.any((e) => e.isMe);

    return Card(
      margin: const EdgeInsets.symmetric(horizontal: NzSpace.s4),
      child: Padding(
        padding: const EdgeInsets.all(NzSpace.s4),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: NzSpace.s3,
          children: [
            if (level.entries.isEmpty)
              Text('لم يُنجز أحدٌ كتاباً هذا الشهر بعد — كن الأوّل.', style: NzType.body.copyWith(color: c.inkMuted))
            else
              LeaderboardPodium(entries: [for (final e in level.entries.take(3)) entry(e)]),
            for (final e in rest)
              Row(
                spacing: NzSpace.s3,
                children: [
                  SizedBox(width: 24, child: Text('${e.rank}', textAlign: TextAlign.center, style: NzType.label.copyWith(color: c.inkMuted))),
                  Expanded(
                    child: Text(
                      e.name ?? 'قارئ',
                      style: NzType.label.copyWith(color: c.ink, fontWeight: e.isMe ? FontWeight.w800 : FontWeight.w500),
                    ),
                  ),
                  NzTag(number(e.points), bronze: true),
                ],
              ),
            if (meOutside)
              Container(
                padding: const EdgeInsets.all(NzSpace.s3),
                decoration: BoxDecoration(color: c.bronzeSoft, borderRadius: BorderRadius.circular(NzRadius.md)),
                child: Text(
                  'أنت في المرتبة ${me!.rank} من ${me!.of} قارئاً بـ${number(me!.points)} نقطة — اقرأ وتقدّم!',
                  style: NzType.label.copyWith(color: c.bronzeInk),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// تصفّحُ الفهرس — م.10.5: أغلفةٌ في شبكة، وتصنيفاتٌ للتصفية، ومتاحٌ أو مُعار. بلا من استعار ماذا.
class LibraryCatalogScreen extends StatefulWidget {
  const LibraryCatalogScreen({super.key, required this.load});

  final Future<Loaded<List<LibraryBook>>> Function(String? shelf) load;

  @override
  State<LibraryCatalogScreen> createState() => _LibraryCatalogScreenState();
}

class _LibraryCatalogScreenState extends State<LibraryCatalogScreen> {
  String? _shelf;
  final Map<String, String> _shelves = {};

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Scaffold(
      appBar: AppBar(title: const Text('فهرس المكتبة')),
      body: SnapshotView<List<LibraryBook>>(
        key: ValueKey(_shelf),
        load: () async {
          final loaded = await widget.load(_shelf);

          for (final book in loaded.value) {
            if (book.shelf != null) {
              _shelves[book.shelf!.uuid] = book.shelf!.name;
            }
          }

          return loaded;
        },
        errorMessageBuilder: messageFor,
        emptyMessage: 'لا كتبَ في هذا التصنيف.',
        isEmpty: (books) => books.isEmpty,
        builder: (context, books) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.all(NzSpace.s3),
              child: Row(
                spacing: NzSpace.s2,
                children: [
                  ChoiceChip(label: const Text('الكل'), selected: _shelf == null, onSelected: (_) => setState(() => _shelf = null)),
                  for (final MapEntry(key: uuid, value: name) in _shelves.entries)
                    ChoiceChip(label: Text(name), selected: _shelf == uuid, onSelected: (_) => setState(() => _shelf = uuid)),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: NzSpace.s3),
              child: LayoutBuilder(
                builder: (context, constraints) {
                  final columns = (constraints.maxWidth / 120).floor().clamp(2, 6);
                  final width = (constraints.maxWidth - (columns - 1) * NzSpace.s3) / columns;

                  return Wrap(
                    spacing: NzSpace.s3,
                    runSpacing: NzSpace.s4,
                    children: [
                      for (final book in books)
                        SizedBox(
                          width: width,
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            spacing: NzSpace.s1,
                            children: [
                              BookCover(title: book.title, author: book.author, coverPath: book.coverPath, shelfColor: book.shelf?.color, width: width),
                              Text(book.title, maxLines: 2, overflow: TextOverflow.ellipsis, style: NzType.label.copyWith(color: c.ink, fontWeight: FontWeight.w600)),
                              Text(
                                !book.loanable
                                    ? 'للمطالعة داخل المكتبة'
                                    : (book.available ?? 1) > 0
                                        ? 'متاح'
                                        : 'مُعار الآن',
                                style: NzType.caption.copyWith(
                                  color: !book.loanable ? c.inkMuted : (book.available ?? 1) > 0 ? c.success : c.warning,
                                ),
                              ),
                            ],
                          ),
                        ),
                    ],
                  );
                },
              ),
            ),
            const SizedBox(height: NzSpace.s5),
          ],
        ),
      ),
    );
  }
}
