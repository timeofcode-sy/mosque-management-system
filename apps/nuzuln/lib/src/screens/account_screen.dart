import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

/// يفتح «حسابي» — من «المزيد» في كل صفة، ومن أسفل القائمة على الحاسوب.
void openOwnAccount(BuildContext context, SessionController session) {
  Navigator.of(context, rootNavigator: true).push(
    MaterialPageRoute<void>(builder: (_) => AccountScreen(session: session)),
  );
}

/// «حسابي»: تعديلُ الاسم والبريد، وحذفُ الحساب بكلمة المرور — كصفحتها في الموقع.
class AccountScreen extends StatefulWidget {
  const AccountScreen({super.key, required this.session});

  final SessionController session;

  @override
  State<AccountScreen> createState() => _AccountScreenState();
}

class _AccountScreenState extends State<AccountScreen> {
  final _form = GlobalKey<FormState>();
  final _first = TextEditingController();
  final _last = TextEditingController();
  final _email = TextEditingController();

  OwnAccount? _account;
  Object? _error;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _first.dispose();
    _last.dispose();
    _email.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final account = await widget.session.loadAccount();

      if (mounted) {
        setState(() {
          _account = account;
          _error = null;
          _first.text = account.firstName;
          _last.text = account.lastName;
          _email.text = account.email ?? '';
        });
      }
    } on Object catch (error) {
      if (mounted) {
        setState(() => _error = error);
      }
    }
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) {
      return;
    }

    final messenger = ScaffoldMessenger.of(context);
    setState(() => _busy = true);

    try {
      await widget.session.updateAccount(firstName: _first.text, lastName: _last.text, email: _email.text);
      messenger.showSnackBar(const SnackBar(content: Text('حُفظت بياناتك.')));
    } on Object catch (error) {
      messenger.showSnackBar(
        SnackBar(content: Text(isOffline(error) ? 'الحفظ يحتاج اتصالاً.' : messageFor(error))),
      );
    }

    if (mounted) {
      setState(() => _busy = false);
    }
  }

  Future<void> _delete() async {
    final deleted = await showDialog<bool>(
      context: context,
      builder: (_) => _DeleteDialog(session: widget.session),
    );

    if (deleted == true && mounted) {
      // خرجت الجلسةُ، فشاشةُ الدخول تحت هذه.
      Navigator.of(context).popUntil((route) => route.isFirst);
    }
  }

  @override
  Widget build(BuildContext context) {
    final account = _account;

    return Scaffold(
      appBar: AppBar(title: const Text('حسابي')),
      body: _error != null
          ? EmptyState(
              message: isOffline(_error!) ? 'بياناتُ الحساب تحتاج اتصالاً.' : messageFor(_error!),
              icon: NzIcons.offline,
              onRetry: _load,
            )
          : account == null
              ? const Center(child: CircularProgressIndicator())
              : _body(context, account),
    );
  }

  Widget _body(BuildContext context, OwnAccount account) {
    String? required(String? value) => (value ?? '').trim().isEmpty ? 'هذا الحقل مطلوب.' : null;

    return Center(
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 520),
        child: Form(
          key: _form,
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              if (account.username != null)
                Padding(
                  padding: const EdgeInsets.only(bottom: 16),
                  child: Text('اسم المستخدم: ${account.username}', style: Theme.of(context).textTheme.bodyMedium),
                ),
              TextFormField(
                key: const ValueKey('account-first-name'),
                controller: _first,
                validator: required,
                decoration: const InputDecoration(labelText: 'الاسم', border: OutlineInputBorder()),
              ),
              const SizedBox(height: 16),
              TextFormField(
                key: const ValueKey('account-last-name'),
                controller: _last,
                validator: required,
                decoration: const InputDecoration(labelText: 'الكنية', border: OutlineInputBorder()),
              ),
              const SizedBox(height: 16),
              TextFormField(
                key: const ValueKey('account-email'),
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                textDirection: TextDirection.ltr,
                validator: account.username == null ? required : null,
                decoration: InputDecoration(
                  labelText: account.username == null ? 'البريد الإلكتروني' : 'البريد الإلكتروني (اختياري)',
                  border: const OutlineInputBorder(),
                ),
              ),
              const SizedBox(height: 16),
              FilledButton(
                key: const ValueKey('save-account'),
                onPressed: _busy ? null : _save,
                child: Text(_busy ? 'جارٍ الحفظ…' : 'حفظ'),
              ),
              const Divider(height: 48),
              Text('حذف الحساب', style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: 8),
              const Text('يُحذف حسابُ دخولك نهائياً من كل الأجهزة والموقع. ويبقى سجلُّك في المعهد عند إدارته.'),
              const SizedBox(height: 12),
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: OutlinedButton(
                  key: const ValueKey('delete-account'),
                  style: OutlinedButton.styleFrom(foregroundColor: context.nz.danger),
                  onPressed: _delete,
                  child: const Text('حذف حسابي'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// كلمةُ المرور قبل الحذف، والخطأُ فيها يبقى في النافذة.
class _DeleteDialog extends StatefulWidget {
  const _DeleteDialog({required this.session});

  final SessionController session;

  @override
  State<_DeleteDialog> createState() => _DeleteDialogState();
}

class _DeleteDialogState extends State<_DeleteDialog> {
  final _password = TextEditingController();
  String? _error;
  bool _busy = false;

  @override
  void dispose() {
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() {
      _busy = true;
      _error = null;
    });

    try {
      await widget.session.deleteAccount(_password.text);

      // انتهاءُ الجلسة يغلق ما فوق الرئيسية ومنه هذا الحوار؛ وإغلاقُه ثانيةً يُخرج الرئيسيةَ نفسَها.
      if (mounted && (ModalRoute.of(context)?.isCurrent ?? false)) {
        Navigator.of(context).pop(true);
      }
    } on Object catch (error) {
      if (mounted) {
        setState(() {
          _busy = false;
          _error = isOffline(error) ? 'الحذف يحتاج اتصالاً.' : messageFor(error);
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('حذف الحساب نهائياً'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 12,
        children: [
          const Text('لا يمكن التراجع عن الحذف. اكتب كلمة مرورك للتأكيد.'),
          TextField(
            key: const ValueKey('delete-account-password'),
            controller: _password,
            obscureText: true,
            onChanged: (_) => setState(() {}),
            decoration: InputDecoration(
              labelText: 'كلمة المرور',
              errorText: _error,
              errorMaxLines: 3,
              border: const OutlineInputBorder(),
            ),
          ),
        ],
      ),
      actions: [
        TextButton(onPressed: _busy ? null : () => Navigator.of(context).pop(false), child: const Text('إلغاء')),
        FilledButton(
          key: const ValueKey('confirm-delete-account'),
          style: FilledButton.styleFrom(backgroundColor: context.nz.danger),
          onPressed: _busy || _password.text.isEmpty ? null : _submit,
          child: const Text('حذف'),
        ),
      ],
    );
  }
}
