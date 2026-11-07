import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../di/app_scope.dart';
import '../../widgets/adaptive.dart';
import 'library_common.dart';

/// القرّاءُ ولوحةُ التميّز — كما في اللوحة: كلُّ قارئٍ في كلّ مستوى، وخطٌّ يفصل الأوائلَ الذين يراهم
/// الطلاب عمّن بعدهم، والفترةُ تُختار، والنقرُ على قارئٍ يفتح ملفّه.
class LibraryReadersBody extends StatefulWidget {
  const LibraryReadersBody({super.key});

  @override
  State<LibraryReadersBody> createState() => _LibraryReadersBodyState();
}

class _LibraryReadersBodyState extends State<LibraryReadersBody> {
  static const _periods = {'month': 'هذا الشهر', 'course': 'هذه الدورة', 'all': 'كلّ الوقت'};

  String _period = 'month';

  void _open(BuildContext context, LeaderboardEntry entry) {
    final uuid = entry.studentUuid;

    if (uuid != null) {
      showLibraryForm<void>(context, (_) => _ReaderProfilePage(uuid: uuid, name: entry.name ?? '—'));
    }
  }

  @override
  Widget build(BuildContext context) {
    final library = AppScope.of(context).library;

    return LibraryOnline<(LibraryOverview, Leaderboard)>(
      key: ValueKey(_period),
      load: () async => (await library.overview(), await library.leaderboard(period: _period)),
      builder: (context, data, reload) {
        final (overview, board) = data;

        return ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.fromLTRB(context.gutter(), NzSpace.s4, context.gutter(), 32),
          children: [
            Wrap(
              spacing: NzSpace.s2,
              children: [
                for (final MapEntry(key: value, value: label) in _periods.entries)
                  ChoiceChip(label: Text(label), selected: _period == value, onSelected: (_) => setState(() => _period = value)),
              ],
            ),
            const SizedBox(height: NzSpace.s3),
            if (board.levels.isEmpty) const EmptyState(message: 'لم يُنجز أحدٌ كتاباً في هذه الفترة بعد.', icon: NzIcons.trophy),
            for (final level in board.levels) _levelCard(context, level, overview.topFor(level.level)),
          ],
        );
      },
    );
  }

  Widget _levelCard(BuildContext context, LeaderboardLevel level, int top) {
    final c = context.nz;
    final podium = level.entries.take(3).toList();

    return Card(
      margin: const EdgeInsets.only(bottom: NzSpace.s4),
      child: Padding(
        padding: const EdgeInsets.all(NzSpace.s4),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: NzSpace.s3,
          children: [
            Text('المستوى ${level.level}', style: NzType.title.copyWith(color: c.ink)),
            Text('${level.readers} قارئاً · يرى الطلابُ أوّل $top', style: NzType.caption.copyWith(color: c.inkMuted)),
            LeaderboardPodium(
              entries: [
                for (final entry in podium)
                  (
                    rank: entry.rank,
                    name: entry.name ?? '—',
                    detail: '${libraryNumber(entry.points)} نقطة · ${entry.books} كتب',
                    photoPath: entry.photoPath,
                    isMe: false,
                  ),
              ],
              onTap: (index) => _open(context, podium[index]),
            ),
            Column(
              children: [
                for (final (index, entry) in level.entries.skip(3).indexed) ...[
                  if (index + 3 == top)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 4),
                      child: Row(
                        spacing: NzSpace.s2,
                        children: [
                          const Expanded(child: Divider()),
                          Flexible(
                            flex: 4,
                            child: Text('لا يرى الطلابُ ما تحت هذا الخطّ', textAlign: TextAlign.center, style: NzType.caption.copyWith(color: c.inkMuted)),
                          ),
                          const Expanded(child: Divider()),
                        ],
                      ),
                    ),
                  ListTile(
                    dense: true,
                    contentPadding: EdgeInsets.zero,
                    leading: Text('${entry.rank}', style: NzType.label.copyWith(color: c.inkMuted)),
                    title: Text(entry.name ?? '—'),
                    subtitle: Text('${entry.books} كتب'),
                    trailing: NzTag(libraryNumber(entry.points), bronze: true),
                    onTap: () => _open(context, entry),
                  ),
                ],
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// ملفُّ القارئ: مستواه ونقاطه، وما يقرأ الآن، ورفُّه بما أنجز.
class _ReaderProfilePage extends StatelessWidget {
  const _ReaderProfilePage({required this.uuid, required this.name});

  final String uuid;
  final String name;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final library = AppScope.of(context).library;

    return Scaffold(
      appBar: AppBar(title: Text(name)),
      body: LibraryOnline<ReaderProfile>(
        load: () => library.reader(uuid),
        builder: (context, reader, reload) => ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.fromLTRB(context.gutter(), NzSpace.s4, context.gutter(), 32),
          children: [
            Row(
              children: [
                Expanded(child: Align(alignment: AlignmentDirectional.centerStart, child: NzTag(reader.readerLevel.name, bronze: true))),
                Column(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    Text(libraryNumber(reader.points), style: NzType.display2.copyWith(color: c.bronzeInk)),
                    Text('${reader.booksRead} كتباً · ${reader.pagesRead} صفحة', style: NzType.caption.copyWith(color: c.inkMuted)),
                  ],
                ),
              ],
            ),
            if (reader.current.isNotEmpty) ...[
              const SizedBox(height: NzSpace.s4),
              Text('يقرأ الآن', style: NzType.title.copyWith(color: c.ink)),
              const SizedBox(height: NzSpace.s2),
              for (final loan in reader.current)
                Padding(
                  padding: const EdgeInsets.only(bottom: NzSpace.s2),
                  child: Row(
                    spacing: NzSpace.s3,
                    children: [
                      if (loan.book != null) BookCover(title: loan.book!.title, coverPath: loan.book!.coverPath, shelfColor: loan.book!.shelf?.color, width: 36),
                      Expanded(child: Text(loan.book?.title ?? '—')),
                      Text('حتى ${loan.dueOn ?? ''}', style: NzType.caption.copyWith(color: loan.overdue ? c.danger : c.inkMuted)),
                    ],
                  ),
                ),
            ],
            const SizedBox(height: NzSpace.s4),
            Text('رفُّه', style: NzType.title.copyWith(color: c.ink)),
            const SizedBox(height: NzSpace.s2),
            if (reader.shelf.isEmpty)
              Text('لم يُنجز كتاباً بعد.', style: NzType.body.copyWith(color: c.inkMuted))
            else
              BookShelfRow(
                children: [
                  for (final loan in reader.shelf)
                    SizedBox(
                      width: 84,
                      child: Column(
                        spacing: 2,
                        children: [
                          if (loan.book != null) BookCover(title: loan.book!.title, coverPath: loan.book!.coverPath, shelfColor: loan.book!.shelf?.color, width: 76),
                          Text(loan.levelLabel ?? '', textAlign: TextAlign.center, style: NzType.caption.copyWith(color: c.inkMuted)),
                          Text(libraryBonus(loan.points), style: NzType.caption.copyWith(color: c.bronzeInk, fontWeight: FontWeight.w700)),
                        ],
                      ),
                    ),
                ],
              ),
          ],
        ),
      ),
    );
  }
}
