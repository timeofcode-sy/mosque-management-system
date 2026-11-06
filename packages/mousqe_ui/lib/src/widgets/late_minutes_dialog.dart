import 'package:flutter/material.dart';

/// `showLateMinutesDialog` يعود بهذا حين يُترك الرقمُ ليُحسب من بداية الدوام.
const int lateMinutesAuto = -1;

/// تصحيحُ دقائق تأخّر طالب يدوياً. يعود بالدقائق، أو [lateMinutesAuto]، أو `null` لمن أغلق الحوار.
Future<int?> showLateMinutesDialog(
  BuildContext context, {
  required String title,
  int? minutes,
}) {
  return showDialog<int>(
    context: context,
    builder: (_) => _LateMinutesDialog(title: title, minutes: minutes),
  );
}

/// المتحكّمُ في حالة الحوار لا عند من فتحه: الحوارُ يبقى مرسوماً طوال حركة خروجه، ومتحكّمٌ يُتلَف
/// عند عودة النتيجة يُستعمل بعد إتلافه.
class _LateMinutesDialog extends StatefulWidget {
  const _LateMinutesDialog({required this.title, required this.minutes});

  final String title;
  final int? minutes;

  @override
  State<_LateMinutesDialog> createState() => _LateMinutesDialogState();
}

class _LateMinutesDialogState extends State<_LateMinutesDialog> {
  late final _controller = TextEditingController(text: widget.minutes?.toString() ?? '');

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text(widget.title),
      content: SizedBox(
        width: 320,
        child: TextField(
          controller: _controller,
          keyboardType: TextInputType.number,
          autofocus: true,
          decoration: const InputDecoration(
            helperText: 'اتركها فارغة لتُحسب من بداية الدوام',
            helperMaxLines: 3,
            suffixText: 'دقيقة',
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(lateMinutesAuto),
          child: const Text('احسبها تلقائياً'),
        ),
        FilledButton(
          onPressed: () => Navigator.of(context)
              .pop(int.tryParse(_controller.text.trim()) ?? lateMinutesAuto),
          child: const Text('حفظ'),
        ),
      ],
    );
  }
}
