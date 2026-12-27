import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../config.dart';
import '../di/app_scope.dart';
import '../media/image_picking.dart';
import '../widgets/adaptive.dart';
import '../widgets/connected_action.dart';
import '../widgets/photo_field.dart';
import '../widgets/sync_bar.dart';

/// الإعلانات — كانت في لوحة الويب وحدها، خلف `announcements.manage`.
///
/// **تُقرأ من الشبكة** لا من drift: الإعلاناتُ لا تصل الإدارةَ في التيّار، فهي
/// كـ«المعاهد» قائمةٌ تحتاج اتصالاً، والكتابةُ تعيد قراءتها.
class AnnouncementsScreen extends StatefulWidget {
  const AnnouncementsScreen({super.key});

  static const audiences = {
    'students': 'الطلاب',
    'guardians': 'أولياء الأمور',
    'teachers': 'الأساتذة',
  };

  @override
  State<AnnouncementsScreen> createState() => _AnnouncementsScreenState();
}

class _AnnouncementsScreenState extends State<AnnouncementsScreen> {
  Future<List<AdminAnnouncement>>? _future;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _reload());
  }

  void _reload() {
    final deps = AppScope.of(context);

    setState(() {
      _future = deps.content.loadAnnouncements()..ignore();
    });
  }

  /// سحبُ القائمة إلى الأسفل يعيد قراءتها — على الهاتف بدل زرّ التحديث.
  Future<void> _pull() {
    _reload();

    return _future!.then((_) {}, onError: (_) {});
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('الإعلانات'),
        actions: [
          const PhoneSyncAction(),
          if (!AdminConfig.isPhone)
            IconButton(
              tooltip: 'تحديث',
              icon: const NzIcon(NzIcons.review),
              onPressed: _reload,
            ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _edit(context),
        icon: const NzIcon(NzIcons.announcement),
        label: const Text('إعلان جديد'),
      ),
      body: RefreshIndicator(
        onRefresh: _pull,
        child: FutureBuilder<List<AdminAnnouncement>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.hasError) {
              return _Scrollable(
                child: EmptyState(
                  message: isOffline(snapshot.error!)
                      ? 'الإعلاناتُ تحتاج اتصالاً.'
                      : messageFor(snapshot.error!),
                  icon: NzIcons.offline,
                  onRetry: _reload,
                ),
              );
            }

            if (!snapshot.hasData) {
              return const Center(child: CircularProgressIndicator());
            }

            final announcements = snapshot.data!;

            if (announcements.isEmpty) {
              return const _Scrollable(
                child: EmptyState(
                  message: 'لا إعلانات بعد.\nما يُنشر هنا يظهر في تطبيقات الطلاب وأولياء الأمور والأساتذة.',
                  icon: NzIcons.announcement,
                ),
              );
            }

            return ListView.separated(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: EdgeInsets.fromLTRB(context.gutter(), 16, context.gutter(), 96),
              itemCount: announcements.length,
              separatorBuilder: (_, _) => const SizedBox(height: 12),
              itemBuilder: (context, index) => _card(context, announcements[index]),
            );
          },
        ),
      ),
    );
  }

  /// 🔄 1.1.0 — البطاقةُ المشتركة بهوية نزلاً ([AnnouncementCard]): الصورةُ أو نقشُ الليل، والعنوانُ بالكوفي،
  /// والفئاتُ بالشطف؛ وتحتها حالتُه ونطاقُه وأزرارُه. وتُفتح بلمسةٍ في صفحته، ومنها يُعدَّل.
  Widget _card(BuildContext context, AdminAnnouncement announcement) {
    final theme = Theme.of(context);
    final nz = context.nz;

    return AnnouncementCard(
      margin: EdgeInsets.zero,
      title: announcement.title,
      body: announcement.body,
      imagePath: announcement.imagePath,
      audience: announcement.audience,
      onTap: () => _open(context, announcement),
      trailing: Row(
        spacing: 8,
        children: [
          StatusBadge(
            announcement.isPublished ? 'منشور' : 'مسودّة',
            tone: announcement.isPublished ? StatusTone.success : StatusTone.neutral,
          ),
          Expanded(
            child: Text(
              [
                if (announcement.scope == 'circle')
                  '${announcement.scopeIds.length} حلقة'
                else
                  'المعهد كلّه',
                if (announcement.publishedAt != null) formatLongDate(announcement.publishedAt!, withWeekday: false),
                if (announcement.author != null) announcement.author!,
              ].join(' · '),
              overflow: TextOverflow.ellipsis,
              style: theme.textTheme.bodySmall?.copyWith(color: nz.inkMuted),
            ),
          ),
          RowActionsMenu(
            actions: [
              RowAction(
                icon: NzIcons.edit,
                label: 'تحرير',
                onPressed: () => _edit(context, announcement),
              ),
              if (announcement.isPublished)
                RowAction(
                  icon: NzIcons.eyeSlash,
                  label: 'سحب النشر',
                  destructive: true,
                  onPressed: () => _unpublish(context, announcement),
                ),
            ],
          ),
        ],
      ),
    );
  }

  Future<void> _open(BuildContext context, AdminAnnouncement announcement) {
    return Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (pageContext) => AnnouncementDetailScreen(
          title: announcement.title,
          body: announcement.body,
          imagePath: announcement.imagePath,
          audience: announcement.audience,
          publishedAt: announcement.publishedAt?.toIso8601String(),
          actions: [
            IconButton(
              tooltip: 'تحرير',
              icon: const NzIcon(NzIcons.edit),
              onPressed: () {
                Navigator.of(pageContext).pop();
                _edit(context, announcement);
              },
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _edit(BuildContext context, [AdminAnnouncement? announcement]) async {
    final deps = AppScope.of(context);
    final circles = await deps.content.loadCurrentCircles();

    if (!context.mounted) {
      return;
    }

    final result = await showDialog<_Draft>(
      context: context,
      builder: (_) => _AnnouncementDialog(announcement: announcement, circles: circles),
    );

    if (result == null || !context.mounted) {
      return;
    }

    final ok = await runConnected(
      context,
      () => deps.content.saveAnnouncement(
        uuid: announcement?.uuid,
        title: result.title,
        body: result.body,
        audience: result.audience,
        circleIds: result.circleIds,
        publish: result.publish,
        image: result.image,
        removeImage: result.removeImage,
      ),
      success: result.publish ? 'نُشر الإعلان.' : 'حُفظ الإعلان مسودّة.',
    );

    if (ok) {
      _reload();
    }
  }

  Future<void> _unpublish(BuildContext context, AdminAnnouncement announcement) async {
    final confirmed = await confirmAction(
      context,
      title: 'سحب الإعلان',
      message: 'سيختفي «${announcement.title}» من التطبيقات، ويبقى هنا مسودّةً يُعاد نشرُها بالتحرير.',
      confirmLabel: 'سحب',
      destructive: true,
    );

    if (!confirmed || !context.mounted) {
      return;
    }

    final deps = AppScope.of(context);

    final ok = await runConnected(
      context,
      () => deps.content.unpublishAnnouncement(announcement.uuid),
      success: 'سُحب الإعلان.',
    );

    if (ok) {
      _reload();
    }
  }
}

class _Draft {
  const _Draft({
    required this.title,
    required this.body,
    required this.audience,
    required this.circleIds,
    required this.publish,
    this.image,
    this.removeImage = false,
  });

  final String title;
  final String body;
  final List<String> audience;
  final List<int> circleIds;
  final bool publish;

  /// 🔄 1.1.0 — صورةٌ جديدة، أو حذفُ القائمة.
  final PreparedImage? image;
  final bool removeImage;
}

class _AnnouncementDialog extends StatefulWidget {
  const _AnnouncementDialog({required this.announcement, required this.circles});

  final AdminAnnouncement? announcement;
  final List<CircleOption> circles;

  @override
  State<_AnnouncementDialog> createState() => _AnnouncementDialogState();
}

class _AnnouncementDialogState extends State<_AnnouncementDialog> {
  late final _title = TextEditingController(text: widget.announcement?.title ?? '');
  late final _body = TextEditingController(text: widget.announcement?.body ?? '');
  late final Set<String> _audience = {...?widget.announcement?.audience};
  late final Set<int> _circles = {
    if (widget.announcement?.scope == 'circle') ...widget.announcement!.scopeIds,
  };
  late bool _allCircles = widget.announcement?.scope != 'circle';
  String? _error;

  PreparedImage? _image;
  bool _removeImage = false;
  bool _pickingImage = false;

  @override
  void initState() {
    super.initState();

    if (_audience.isEmpty) {
      _audience.addAll(['students', 'guardians']);
    }
  }

  @override
  void dispose() {
    _title.dispose();
    _body.dispose();
    super.dispose();
  }

  void _submit(bool publish) {
    final title = _title.text.trim();
    final body = _body.text.trim();

    final error = title.isEmpty || body.isEmpty
        ? 'العنوانُ والنصُّ مطلوبان.'
        : _audience.isEmpty
            ? 'اختر فئةً واحدةً على الأقل.'
            : !_allCircles && _circles.isEmpty
                ? 'اختر حلقةً واحدةً على الأقل، أو وجّهه إلى المعهد كلّه.'
                : null;

    if (error != null) {
      setState(() => _error = error);

      return;
    }

    Navigator.of(context).pop(
      _Draft(
        title: title,
        body: body,
        audience: [
          for (final key in AnnouncementsScreen.audiences.keys)
            if (_audience.contains(key)) key,
        ],
        circleIds: _allCircles ? const [] : _circles.toList(),
        publish: publish,
        image: _image,
        removeImage: _removeImage,
      ),
    );
  }

  Future<void> _pickImage() async {
    final messenger = ScaffoldMessenger.of(context);

    setState(() => _pickingImage = true);

    try {
      // بقياس الشعار (ضلعٌ أقصاه 1024): تُعرض بعرض البطاقة وكاملةً في صفحة الإعلان.
      final image = await pickImage(context, MediaTarget.institute, dialogTitle: 'اختر صورة الإعلان');

      if (image != null && mounted) {
        setState(() {
          _image = image;
          _removeImage = false;
        });
      }
    } on Object catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(imageErrorMessage(error))));
    } finally {
      if (mounted) {
        setState(() => _pickingImage = false);
      }
    }
  }

  Widget _imageField(BuildContext context) {
    final existing = _removeImage ? null : widget.announcement?.imagePath;
    final hasImage = _image != null || existing != null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 8,
      children: [
        ClipRRect(
          borderRadius: BorderRadius.circular(NzRadius.sm),
          child: SizedBox(
            width: 240,
            child: AspectRatio(
              aspectRatio: 16 / 9,
              child: _image != null
                  ? Image.memory(_image!.bytes, fit: BoxFit.cover)
                  : AnnouncementImage(imagePath: existing),
            ),
          ),
        ),
        Wrap(
          spacing: 8,
          children: [
            OutlinedButton.icon(
              onPressed: _pickingImage ? null : _pickImage,
              icon: _pickingImage
                  ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2))
                  : const NzIcon(NzIcons.upload, size: 18),
              label: Text(hasImage ? 'تغيير الصورة' : 'إضافة صورة'),
            ),
            if (hasImage)
              TextButton.icon(
                onPressed: () => setState(() {
                  _image = null;
                  _removeImage = widget.announcement?.imagePath != null;
                }),
                style: TextButton.styleFrom(foregroundColor: context.nz.danger),
                icon: NzIcon(NzIcons.trash, size: 18, color: context.nz.danger),
                label: const Text('حذف الصورة'),
              ),
          ],
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return AlertDialog(
      title: Text(widget.announcement == null ? 'إعلان جديد' : 'تحرير الإعلان'),
      scrollable: true,
      content: SizedBox(
        width: 480,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 12,
          children: [
            TextField(
              controller: _title,
              autofocus: widget.announcement == null,
              decoration: const InputDecoration(
                labelText: 'العنوان',
                border: OutlineInputBorder(),
              ),
            ),
            TextField(
              controller: _body,
              minLines: 3,
              maxLines: 8,
              decoration: const InputDecoration(
                labelText: 'النصّ',
                border: OutlineInputBorder(),
                alignLabelWithHint: true,
              ),
            ),
            Text('صورة الإعلان (اختيارية)', style: theme.textTheme.titleSmall),
            _imageField(context),
            Text('يصل إلى', style: theme.textTheme.titleSmall),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final entry in AnnouncementsScreen.audiences.entries)
                  FilterChip(
                    label: Text(entry.value),
                    selected: _audience.contains(entry.key),
                    onSelected: (selected) => setState(() {
                      selected ? _audience.add(entry.key) : _audience.remove(entry.key);
                    }),
                  ),
              ],
            ),
            SwitchListTile(
              contentPadding: EdgeInsets.zero,
              title: const Text('للمعهد كلّه'),
              subtitle: const Text('أطفئه لتوجيهه إلى حلقاتٍ بعينها'),
              value: _allCircles,
              onChanged: widget.circles.isEmpty
                  ? null
                  : (value) => setState(() => _allCircles = value),
            ),
            if (!_allCircles)
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  for (final circle in widget.circles)
                    FilterChip(
                      label: Text(circle.name),
                      selected: _circles.contains(circle.id),
                      onSelected: (selected) => setState(() {
                        selected ? _circles.add(circle.id) : _circles.remove(circle.id);
                      }),
                    ),
                ],
              ),
            if (_error != null)
              Text(_error!, style: TextStyle(color: context.nz.danger)),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('إلغاء'),
        ),
        OutlinedButton(
          onPressed: () => _submit(false),
          child: const Text('حفظ مسودّة'),
        ),
        FilledButton(
          onPressed: () => _submit(true),
          child: const Text('نشر'),
        ),
      ],
    );
  }
}

/// حالةٌ فارغة تقبل السحبَ للتحديث — `RefreshIndicator` يحتاج قائمةً تُسحب.
class _Scrollable extends StatelessWidget {
  const _Scrollable({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) => SingleChildScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        child: SizedBox(height: constraints.maxHeight, child: child),
      ),
    );
  }
}
