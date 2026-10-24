import 'package:flutter/material.dart';

import '../generated/tokens.dart';
import '../icons.dart';
import '../theme.dart';
import 'attendance.dart';
import 'juz_progress.dart';

/// A student at a glance: name, halaqa, today's attendance, memorisation and the next recitation.
/// The avatar is the brand hexagon, holding the student's photo when [photoUrl] is given.
class NzStudentCard extends StatelessWidget {
  const NzStudentCard({
    super.key,
    required this.name,
    required this.memorized,
    this.photoUrl,
    this.halaqa,
    this.lastSeen,
    this.status,
    this.current,
    this.assignment,
    this.onTap,
  });

  final String name;
  final Set<int> memorized;
  final String? photoUrl;
  final String? halaqa;
  final String? lastSeen;
  final NzAttendance? status;
  final int? current;
  final String? assignment;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final meta = [halaqa, lastSeen].whereType<String>().join(' · ');
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(NzSpace.s4),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Row(children: [
              NzHexAvatar(imageUrl: photoUrl),
              const SizedBox(width: NzSpace.s3),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(name, style: NzType.bodyLg.copyWith(fontWeight: FontWeight.w600, color: c.ink, height: 1.5)),
                  if (meta.isNotEmpty) Text(meta, style: NzType.caption.copyWith(color: c.inkMuted)),
                ]),
              ),
              if (status != null) NzAttendanceBadge(status!),
            ]),
            const SizedBox(height: NzSpace.s4),
            NzJuzProgress(memorized: memorized, current: current, compact: true),
            if (assignment != null) ...[
              const SizedBox(height: NzSpace.s3),
              Divider(color: c.line),
              const SizedBox(height: NzSpace.s3),
              Row(crossAxisAlignment: CrossAxisAlignment.baseline, textBaseline: TextBaseline.alphabetic, children: [
                Text('التسميع القادم', style: NzType.label.copyWith(color: c.inkMuted)),
                const SizedBox(width: NzSpace.s2),
                Expanded(child: Text(assignment!, style: NzType.body.copyWith(color: c.ink))),
              ]),
            ],
          ]),
        ),
      ),
    );
  }
}

/// The brand hexagon: a student's photo when [imageUrl] loads, otherwise the default [icon].
class NzHexAvatar extends StatelessWidget {
  const NzHexAvatar({super.key, this.size = 44, this.icon = NzIcons.students, this.imageUrl, this.image});

  final double size;
  final String icon;

  /// Absolute URL of the photo. A missing or unreachable photo (offline, deleted) shows the icon instead.
  final String? imageUrl;

  /// The photo from any source (a file on the device, a cached copy); takes precedence over [imageUrl].
  final ImageProvider? image;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final height = size * 50 / 44;
    final placeholder = NzIcon(icon, size: size / 2, color: c.inkMuted);
    final url = imageUrl;
    final provider = image ?? (url == null || url.isEmpty ? null : NetworkImage(url));
    return ClipPath(
      clipper: const _HexClipper(),
      child: Container(
        width: size,
        height: height,
        color: c.surfaceSunken,
        alignment: Alignment.center,
        child: provider == null
            ? placeholder
            : Image(
                image: provider,
                width: size,
                height: height,
                fit: BoxFit.cover,
                // The default icon shows while the photo loads and whenever it cannot (offline, removed file).
                loadingBuilder: (context, child, progress) => progress == null ? child : placeholder,
                errorBuilder: (context, error, stackTrace) => placeholder,
              ),
      ),
    );
  }
}

class _HexClipper extends CustomClipper<Path> {
  const _HexClipper();

  @override
  Path getClip(Size s) => Path()
    ..moveTo(s.width / 2, 0)
    ..lineTo(s.width, s.height * .21)
    ..lineTo(s.width, s.height * .79)
    ..lineTo(s.width / 2, s.height)
    ..lineTo(0, s.height * .79)
    ..lineTo(0, s.height * .21)
    ..close();

  @override
  bool shouldReclip(covariant CustomClipper<Path> oldClipper) => false;
}
