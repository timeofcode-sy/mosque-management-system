import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

/// قائمةٌ من الشبكة صفحةً صفحة: تُسحب للتحديث، و«عرض المزيد» في آخرها ما بقي بعدها شيء.
///
/// تبديلُ المرشّح بمفتاحٍ جديد (`key`)، فتُبنى من صفحتها الأولى.
class RemoteList<T> extends StatefulWidget {
  const RemoteList({
    super.key,
    required this.load,
    required this.itemBuilder,
    required this.emptyMessage,
    this.emptyIcon = NzIcons.list,
  });

  final Future<RemotePage<T>> Function(int page) load;
  final Widget Function(BuildContext context, T item, VoidCallback reload) itemBuilder;
  final String emptyMessage;
  final String emptyIcon;

  @override
  State<RemoteList<T>> createState() => _RemoteListState<T>();
}

class _RemoteListState<T> extends State<RemoteList<T>> {
  final _items = <T>[];
  int _page = 0;
  bool _hasMore = true;
  bool _loading = false;
  Object? _error;

  /// قراءةٌ بدأت قبل تحديثٍ لا تُكتب فوقه.
  int _generation = 0;

  @override
  void initState() {
    super.initState();
    _next();
  }

  Future<void> _next() async {
    if (_loading) {
      return;
    }

    final generation = _generation;
    _loading = true;
    _error = null;
    if (_page > 0) {
      setState(() {});
    }

    try {
      final page = await widget.load(_page + 1);

      if (!mounted || generation != _generation) {
        return;
      }

      _items.addAll(page.items);
      _page++;
      _hasMore = page.hasMore;
    } on Object catch (error) {
      if (!mounted || generation != _generation) {
        return;
      }

      _error = error;
    }

    setState(() => _loading = false);
  }

  Future<void> _reload() {
    setState(() {
      _generation++;
      _items.clear();
      _page = 0;
      _hasMore = true;
      _loading = false;
      _error = null;
    });

    return _next();
  }

  @override
  Widget build(BuildContext context) {
    final error = _error;
    final message = error == null ? null : (isOffline(error) ? 'هذه القائمة تحتاج اتصالاً.' : messageFor(error));

    if (_items.isEmpty && _loading) {
      return const Center(child: CircularProgressIndicator());
    }

    return RefreshIndicator(
      onRefresh: _reload,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
        children: [
          for (final item in _items)
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: widget.itemBuilder(context, item, _reload),
            ),
          if (message != null)
            EmptyState(message: message, icon: NzIcons.offline, onRetry: _next)
          else if (_items.isEmpty)
            EmptyState(message: widget.emptyMessage, icon: widget.emptyIcon)
          else if (_hasMore)
            Center(
              child: TextButton(
                key: const ValueKey('load-more'),
                onPressed: _loading ? null : _next,
                child: Text(_loading ? 'جارٍ التحميل…' : 'عرض المزيد'),
              ),
            ),
        ],
      ),
    );
  }
}
