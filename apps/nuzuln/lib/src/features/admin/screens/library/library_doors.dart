import 'package:flutter/material.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../di/app_scope.dart';
import 'library_archive.dart';
import 'library_catalog.dart';
import 'library_challenges.dart';
import 'library_desk.dart';
import 'library_readers.dart';
import 'library_settings.dart';

/// أبوابُ المكتبة الستة بترتيب اللوحة.
enum LibraryDoor {
  desk('مكتب الإعارة', NzIcons.review),
  catalog('الفهرس', NzIcons.bookshelf),
  readers('القرّاء ولوحة التميّز', NzIcons.trophy),
  challenges('تحدّيات القراءة', NzIcons.flame),
  archive('الأرشيف', NzIcons.archive),
  settings('الإعدادات', NzIcons.settings);

  const LibraryDoor(this.title, this.icon);

  final String title;
  final String icon;
}

/// بابٌ مفتوح: عنوانُه، وتحته أيقوناتُ الأبواب الأخرى يُنتقل بينها بنقرة كشريط اللوحة.
class LibraryDoorPage extends StatelessWidget {
  const LibraryDoorPage({super.key, required this.door, this.deskSearch, this.shelf, this.startNew = false});

  final LibraryDoor door;

  /// بحثٌ يبدأ به مكتبُ الإعارة.
  final String? deskSearch;

  /// تصنيفٌ يبدأ به الفهرس.
  final String? shelf;

  /// تُفتح استمارةُ كتابٍ جديد فور فتح الفهرس.
  final bool startNew;

  @override
  Widget build(BuildContext context) {
    final canSettings = AppScope.of(context).session.snapshot?.can('settings.manage') ?? false;
    final doors = [
      for (final item in LibraryDoor.values)
        if (item != LibraryDoor.settings || canSettings) item,
    ];

    return Scaffold(
      appBar: AppBar(
        title: Text(door.title),
        bottom: PreferredSize(
          preferredSize: const Size.fromHeight(56),
          child: Padding(
            padding: const EdgeInsets.only(bottom: NzSpace.s2),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceEvenly,
              children: [for (final item in doors) _DoorIcon(door: item, active: item == door)],
            ),
          ),
        ),
      ),
      body: switch (door) {
        LibraryDoor.desk => LibraryDeskBody(initialSearch: deskSearch),
        LibraryDoor.catalog => LibraryCatalogBody(shelf: shelf, startNew: startNew),
        LibraryDoor.readers => const LibraryReadersBody(),
        LibraryDoor.challenges => const LibraryChallengesBody(),
        LibraryDoor.archive => const LibraryArchiveBody(),
        LibraryDoor.settings => const LibrarySettingsBody(),
      },
    );
  }
}

class _DoorIcon extends StatelessWidget {
  const _DoorIcon({required this.door, required this.active});

  final LibraryDoor door;
  final bool active;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Tooltip(
      message: door.title,
      child: Semantics(
        button: true,
        selected: active,
        label: door.title,
        child: InkWell(
          onTap: active
              ? null
              : () => Navigator.of(context).pushReplacement(
                    PageRouteBuilder<void>(
                      pageBuilder: (_, _, _) => LibraryDoorPage(door: door),
                      transitionDuration: Duration.zero,
                    ),
                  ),
          child: SizedBox(
            width: 40,
            height: 46,
            child: ClipPath(
              clipper: const HexClipper(),
              child: Container(
                color: active ? NzBrand.night : c.surfaceSunken,
                alignment: Alignment.center,
                child: NzIcon(door.icon, size: 18, color: active ? NzBrand.bronze : c.inkMuted),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
