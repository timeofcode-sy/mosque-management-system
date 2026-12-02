import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../media/image_picking.dart';

/// معاينةُ صورةٍ وزرّاها: «إضافة/تغيير» و«حذف» — لصورة الطالب والأستاذ (سداسيّ) وشعار المعهد (مستطيل).
///
/// بلا حالة: من يملك الصورةَ يقرّر متى تُكتب — استمارةُ الطالب عند «حفظ» ([StudentFormScreen])،
/// وحوارُ الصورة فوراً ([editImage]).
class PhotoField extends StatelessWidget {
  const PhotoField({
    super.key,
    required this.target,
    required this.image,
    required this.onPick,
    this.onRemove,
    this.busy = false,
    this.pending = false,
  });

  final MediaTarget target;

  /// الصورةُ المعروضة، أو `null` فتُعرض الأيقونةُ الافتراضية.
  final ImageProvider? image;

  final VoidCallback onPick;

  /// `null` يخفي زرَّ الحذف — ولا يظهر أصلاً بلا صورة.
  final VoidCallback? onRemove;

  /// تجهيزُ صورةٍ اختيرت جارٍ — تصغيرُ صورة كاميرا في عزلتها قد يأخذ ثانيتين على هاتف.
  final bool busy;

  /// صورةٌ في الطابور لم يؤكّدها الخادم بعد.
  final bool pending;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final logo = target == MediaTarget.institute;

    final preview = logo
        ? _LogoPreview(image: image)
        : NzHexAvatar(
            size: 96,
            icon: target == MediaTarget.teacher ? NzIcons.user : NzIcons.students,
            image: image,
          );

    return Wrap(
      spacing: 20,
      runSpacing: 12,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        preview,
        Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 8,
          children: [
            OutlinedButton.icon(
              onPressed: busy ? null : onPick,
              icon: busy
                  ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2))
                  : const NzIcon(NzIcons.upload, size: 18),
              label: Text(image == null
                  ? (logo ? 'إضافة شعار' : 'إضافة صورة')
                  : (logo ? 'تغيير الشعار' : 'تغيير الصورة')),
            ),
            if (image != null && onRemove != null)
              TextButton.icon(
                onPressed: busy ? null : onRemove,
                style: TextButton.styleFrom(foregroundColor: context.nz.danger),
                icon: NzIcon(NzIcons.trash, size: 18, color: context.nz.danger),
                label: Text(logo ? 'حذف الشعار' : 'حذف الصورة'),
              ),
            if (pending)
              Row(
                mainAxisSize: MainAxisSize.min,
                spacing: 6,
                children: [
                  NzIcon(NzIcons.clock, size: 14, color: context.nz.inkMuted),
                  Text('بانتظار المزامنة', style: theme.textTheme.bodySmall),
                ],
              ),
          ],
        ),
      ],
    );
  }
}

class _LogoPreview extends StatelessWidget {
  const _LogoPreview({required this.image});

  final ImageProvider? image;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final placeholder = Center(child: NzIcon(NzIcons.image, size: 32, color: c.inkMuted));
    final provider = image;

    // لوحةٌ بيضاء في السمتين: الشعارُ يُطبع على ورقٍ أبيض، وحروفُ أكثر الشعارات داكنة.
    return Container(
      width: 200,
      height: 96,
      padding: const EdgeInsets.all(8),
      decoration: BoxDecoration(
        color: provider == null ? c.surfaceSunken : Colors.white,
        border: Border.all(color: c.line),
        borderRadius: BorderRadius.circular(NzRadius.sm),
      ),
      child: provider == null
          ? placeholder
          : Image(
              image: provider,
              fit: BoxFit.contain,
              errorBuilder: (context, error, stackTrace) => placeholder,
            ),
    );
  }
}

/// حوارُ صورةٍ يُكتب **فوراً** — لصورة الأستاذ وشعار المعهد، وكلاهما خارج استمارةٍ تُحفظ.
///
/// والكتابةُ إلى الطابور لا إلى الشبكة: تعمل أوف-لاين، وتُرفع في دورة المزامنة التالية — ويُطلب
/// الآن دورٌ فوريّ فتصل خلال ثوانٍ إن كانت الشبكةُ قائمة.
Future<void> editImage(
  BuildContext context, {
  required MediaTarget target,
  required String uuid,
  required String title,
}) {
  return showDialog<void>(
    context: context,
    builder: (dialogContext) => _ImageDialog(target: target, uuid: uuid, title: title),
  );
}

class _ImageDialog extends StatefulWidget {
  const _ImageDialog({required this.target, required this.uuid, required this.title});

  final MediaTarget target;
  final String uuid;
  final String title;

  @override
  State<_ImageDialog> createState() => _ImageDialogState();
}

class _ImageDialogState extends State<_ImageDialog> {
  bool _busy = false;

  @override
  Widget build(BuildContext context) {
    final media = AppScope.of(context).media;

    return AlertDialog(
      title: Text(widget.title),
      content: SizedBox(
        width: 420,
        child: StreamBuilder<String?>(
          stream: media.watchImage(widget.target, widget.uuid),
          builder: (context, image) => StreamBuilder<bool>(
            stream: media.watchPending(widget.target, widget.uuid),
            builder: (context, pending) => PhotoField(
              target: widget.target,
              image: MediaScope.imageOf(context, image.data),
              busy: _busy,
              pending: pending.data ?? false,
              onPick: _pick,
              onRemove: _remove,
            ),
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('إغلاق'),
        ),
      ],
    );
  }

  Future<void> _pick() async {
    final deps = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);

    setState(() => _busy = true);

    try {
      final image = await pickImage(context, widget.target);

      if (image != null) {
        await deps.media.setImage(widget.target, widget.uuid, image);
        messenger.showSnackBar(const SnackBar(content: Text('حُفظت الصورة وصُفَّت للمزامنة.')));
        unawaited(deps.sync.syncNow());
      }
    } on Object catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(imageErrorMessage(error))));
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  Future<void> _remove() async {
    final logo = widget.target == MediaTarget.institute;
    final confirmed = await confirmAction(
      context,
      title: logo ? 'حذف الشعار' : 'حذف الصورة',
      message: logo ? 'سيُحذف شعارُ المعهد من التطبيقات والتقارير.' : 'ستُحذف الصورةُ الشخصية.',
      confirmLabel: 'حذف',
      destructive: true,
    );

    if (!confirmed || !mounted) {
      return;
    }

    final deps = AppScope.of(context);

    await deps.media.removeImage(widget.target, widget.uuid);
    unawaited(deps.sync.syncNow());
  }
}

/// رسالةُ فشلِ اختيار صورةٍ أو تجهيزها كما يقرؤها صاحبُ الجهاز.
String imageErrorMessage(Object error) => switch (error) {
      FormatException(:final message) => message,
      UnsupportedError(:final message) => message ?? 'اختيارُ الصور غير متاح على هذا الجهاز.',
      PlatformException(code: 'CAMERA_DENIED') =>
        'لم يُسمح للتطبيق باستخدام الكاميرا — اسمح بها من إعدادات التطبيق، أو اختر الصورة من المعرض.',
      PlatformException(code: 'NO_APP') => 'لا يوجد على الجهاز تطبيقٌ يفتح الكاميرا أو المعرض.',
      _ => 'تعذّر فتح الصورة — جرّب صورةً أخرى.',
    };
