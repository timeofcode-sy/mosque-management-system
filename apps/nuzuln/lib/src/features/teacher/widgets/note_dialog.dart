import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';

/// اسمُ نوع الملاحظة — نفسُه في اللوحة (`NotePolarity::label`) وبرنامج الإدارة وما يقرؤه وليُّ الأمر.
String noteKindLabel(NotePolarity? polarity) => switch (polarity) {
  NotePolarity.positive => 'ملاحظة إيجابية',
  NotePolarity.negative => 'ملاحظة سلبية',
  null => 'ملاحظة',
};

/// ملاحظةُ التفقّد ونوعُها معاً — **بالشكل نفسه في اللوحة وبرنامج الإدارة**: النصُّ أوّلاً، ثم نوعُها
/// إيجابيةً أو سلبية. والنوعُ إلزاميٌّ لملاحظةٍ مكتوبة: يدخل في مقياس «الأدب» وفي الجانب السلوكي
/// الذي يراه وليُّ الأمر، فلا يُترك للتخمين من نصّها.
///
/// تعود بـ`(النص, النوع)`، والنصُّ الفارغ يعني حذفَ الملاحظة.
class NoteDialog extends StatefulWidget {
  const NoteDialog({
    super.key,
    required this.title,
    required this.note,
    required this.polarity,
  });

  final String title;
  final String note;
  final NotePolarity? polarity;

  @override
  State<NoteDialog> createState() => _NoteDialogState();
}

class _NoteDialogState extends State<NoteDialog> {
  late final _controller = TextEditingController(text: widget.note)
    ..addListener(() => setState(() {}));
  late NotePolarity? _polarity = widget.polarity;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  bool get _ready => _controller.text.trim().isEmpty || _polarity != null;

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text(widget.title),
      content: SizedBox(
        width: 420,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 12,
          children: [
            TextField(
              controller: _controller,
              autofocus: true,
              maxLines: 3,
              decoration: const InputDecoration(
                labelText: 'نص الملاحظة',
                border: OutlineInputBorder(),
              ),
            ),
            Text('نوع الملاحظة', style: Theme.of(context).textTheme.labelLarge),
            SegmentedButton<NotePolarity>(
              showSelectedIcon: false,
              emptySelectionAllowed: true,
              segments: [
                for (final polarity in NotePolarity.values)
                  ButtonSegment(
                    value: polarity,
                    label: Text(noteKindLabel(polarity)),
                  ),
              ],
              selected: {?_polarity},
              onSelectionChanged: (values) =>
                  setState(() => _polarity = values.firstOrNull),
            ),
            if (!_ready)
              Text(
                'اختر نوع الملاحظة لتُحفظ.',
                style: Theme.of(context).textTheme.bodySmall?.copyWith(
                  color: Theme.of(context).colorScheme.error,
                ),
              ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('إلغاء'),
        ),
        FilledButton(
          onPressed: _ready
              ? () {
                  final text = _controller.text.trim();
                  Navigator.of(context).pop((text, text.isEmpty ? null : _polarity));
                }
              : null,
          child: const Text('حفظ'),
        ),
      ],
    );
  }
}
