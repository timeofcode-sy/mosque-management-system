import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../widgets/adaptive.dart';

/// ما تتشاركه أبوابُ المكتبة — 1.2.3: جسمٌ متّصل، واستمارةٌ تملأ الهاتف وتبقى حواراً على الحاسوب.

/// «12.5» لا «12.50»، و«12» لا «12.0».
String libraryNumber(num value) {
  if (value == value.roundToDouble()) {
    return '${value.round()}';
  }

  return value.toStringAsFixed(2).replaceFirst(RegExp(r'0+$'), '');
}

/// «+12»: علامةُ الاتجاه تُبقي الزائدَ قبل الرقم وسط نصٍّ عربي.
String libraryBonus(num value) => '\u200E+${libraryNumber(value)}';

/// جسمٌ يُحمَّل من الشبكة بسحبٍ للتحديث، وخطأٌ يقول «يحتاج اتصالاً» إن انقطعت.
class LibraryOnline<T> extends StatefulWidget {
  const LibraryOnline({super.key, required this.load, required this.builder});

  final Future<T> Function() load;
  final Widget Function(BuildContext context, T value, VoidCallback reload) builder;

  @override
  State<LibraryOnline<T>> createState() => _LibraryOnlineState<T>();
}

class _LibraryOnlineState<T> extends State<LibraryOnline<T>> {
  late Future<T> _future = _load();

  // الخطأُ يعرضه FutureBuilder، ويُعلَّم مُعالَجاً هنا لأنه قد يصل قبل أن يستمع له في الإطار التالي.
  Future<T> _load() => widget.load()..ignore();

  void _reload() {
    setState(() {
      _future = _load();
    });
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: () async {
        _reload();
        await _future.then((_) {}, onError: (_) {});
      },
      child: FutureBuilder<T>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            return LibraryFailure(error: snapshot.error!, onRetry: _reload);
          }

          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }

          return widget.builder(context, snapshot.data as T, _reload);
        },
      ),
    );
  }
}

/// تعذّرَ التحميل: «يحتاج اتصالاً» إن انقطعت الشبكة، وإلا رسالةُ الخادم.
class LibraryFailure extends StatelessWidget {
  const LibraryFailure({super.key, required this.error, required this.onRetry});

  final Object error;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return ListView(
      children: [
        const SizedBox(height: 80),
        EmptyState(
          message: isOffline(error) ? 'المكتبةُ تحتاج اتصالاً.' : messageFor(error),
          icon: NzIcons.offline,
          onRetry: onRetry,
        ),
      ],
    );
  }
}

/// يفتح استمارةً: صفحةً كاملة على الهاتف، وحواراً على الحاسوب.
Future<T?> showLibraryForm<T>(BuildContext context, WidgetBuilder builder) {
  if (context.isCompact) {
    return Navigator.of(context).push<T>(MaterialPageRoute(fullscreenDialog: true, builder: builder));
  }

  return showDialog<T>(
    context: context,
    builder: (dialogContext) => Dialog(
      clipBehavior: Clip.antiAlias,
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 640, maxHeight: 760),
        child: builder(dialogContext),
      ),
    ),
  );
}

/// هيكلُ الاستمارة: عنوانٌ وحقولٌ تُمرَّر وخطأٌ وأزرارٌ ثابتةٌ في الأسفل.
class LibraryFormScaffold extends StatelessWidget {
  const LibraryFormScaffold({super.key, required this.title, required this.children, required this.actions, this.danger, this.error});

  final String title;
  final List<Widget> children;
  final List<Widget> actions;

  /// فعلٌ لا يُردّ كالحذف: في الطرف الآخر، وينزل سطراً إن ضاق الهاتف.
  final Widget? danger;
  final String? error;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(title), automaticallyImplyLeading: context.isCompact),
      body: ListView(
        padding: EdgeInsets.fromLTRB(context.gutter(), NzSpace.s4, context.gutter(), NzSpace.s4),
        children: [
          for (final child in children) Padding(padding: const EdgeInsets.only(bottom: NzSpace.s3), child: child),
          if (error != null) Text(error!, style: NzType.label.copyWith(color: context.nz.danger)),
        ],
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: EdgeInsets.fromLTRB(context.gutter(), NzSpace.s2, context.gutter(), NzSpace.s3),
          child: Wrap(
            alignment: WrapAlignment.spaceBetween,
            crossAxisAlignment: WrapCrossAlignment.center,
            runSpacing: NzSpace.s1,
            children: [
              ?danger,
              Row(mainAxisSize: MainAxisSize.min, spacing: NzSpace.s2, children: actions),
            ],
          ),
        ),
      ),
    );
  }
}

/// تأكيدُ فعلٍ لا يُردّ كالحذف.
Future<bool> confirmLibraryAction(BuildContext context, String message, {String confirm = 'حذف'}) async {
  final answer = await showDialog<bool>(
    context: context,
    builder: (dialogContext) => AlertDialog(
      content: Text(message),
      actions: [
        TextButton(onPressed: () => Navigator.pop(dialogContext, false), child: const Text('تراجع')),
        FilledButton(
          style: FilledButton.styleFrom(backgroundColor: dialogContext.nz.danger),
          onPressed: () => Navigator.pop(dialogContext, true),
          child: Text(confirm),
        ),
      ],
    ),
  );

  return answer ?? false;
}

/// عنوانُ قسمٍ بأيقونته وعددٍ اختياريّ.
class LibrarySectionTitle extends StatelessWidget {
  const LibrarySectionTitle({super.key, required this.title, required this.icon, this.color, this.count});

  final String title;
  final String icon;
  final Color? color;
  final int? count;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Row(
      spacing: NzSpace.s2,
      children: [
        NzIcon(icon, size: 18, color: color ?? c.inkMuted),
        Expanded(child: Text(title, style: NzType.title.copyWith(color: c.ink))),
        if (count != null) Text('$count', style: NzType.label.copyWith(color: c.inkMuted)),
      ],
    );
  }
}

/// زرُّ «المزيد» تحت قائمةٍ طويلة.
class LibraryLoadMore extends StatelessWidget {
  const LibraryLoadMore({super.key, required this.busy, required this.onPressed});

  final bool busy;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(top: NzSpace.s3),
      child: Center(
        child: busy
            ? const CircularProgressIndicator()
            : OutlinedButton(onPressed: onPressed, child: const Text('عرض المزيد')),
      ),
    );
  }
}

/// حقلُ بحثٍ بأيقونته.
class LibrarySearchField extends StatelessWidget {
  const LibrarySearchField({super.key, required this.hint, required this.onChanged, this.controller});

  final String hint;
  final ValueChanged<String> onChanged;
  final TextEditingController? controller;

  @override
  Widget build(BuildContext context) {
    return TextField(
      controller: controller,
      onChanged: onChanged,
      decoration: InputDecoration(
        hintText: hint,
        prefixIcon: const Padding(padding: EdgeInsets.all(12), child: NzIcon(NzIcons.search, size: 18)),
        prefixIconConstraints: const BoxConstraints(minWidth: 42, minHeight: 42),
      ),
    );
  }
}

/// مستوياتُ الإنجاز بأيقوناتها وشروحها — كبلاطات الإرجاع في اللوحة.
const Map<String, String> readingLevelIcons = {
  'returned': NzIcons.undo,
  'read': NzIcons.book,
  'summary': NzIcons.edit,
  'activity': NzIcons.voice,
};

const Map<String, String> readingLevelHints = {
  'returned': 'رجع الكتاب ولم يُسأل عنه',
  'read': 'سُئل عنه فأجاب وفهم',
  'summary': 'كتب ملخّصاً أو عرضه',
  'activity': 'مسرحيةٌ أو نشاطٌ من الكتاب',
};
