import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../config.dart';
import '../di/app_scope.dart';
import '../widgets/adaptive.dart';
import '../widgets/connected_action.dart';
import '../widgets/credentials_dialog.dart';
import '../widgets/sync_bar.dart';

/// المستخدمون والأدوار — ✅ م.6.5، فوق `GET /admin/users` و`/admin/roles`.
///
/// **وهذه الشاشةُ تقرأ من الشبكة لا من drift** — وهي الوحيدةُ في التطبيق مع
/// «بيانات الدخول» و«التعارضات». والسببُ بنيويّ لا اختيار: `users` جدولٌ **لا
/// يُزامَن عمداً** لأن حمولتَه بيانات دخول لا تُبثّ في تيّارٍ يقرؤه كلُّ جهازٍ في
/// المعهد ([SYNC-PROTOCOL.md §2]). فما لا يصل في `sync/pull` يُقرأ من الشبكة.
///
/// 🔄 **1.1.0 — كما في اللوحة:** الحساباتُ الإدارية وحدها (المبرمج حتى المشرف)، صفحةً صفحةً من الخادم؛ ولكلٍّ
/// تعديلُ بياناته وإسنادُ دورٍ إداري وسحبُه وإقفالُه. ولا كلمةَ مرورٍ تُولَّد من هنا: «بيانات الدخول» وحدها.
///
/// **والحراسةُ في الأفعال لا هنا:** `AssignUserRole` تمنع إسنادَ دورٍ أعلى من دور المُسنِد أو غيرِ إداري،
/// ورفضُها يعود 422 برسالته العربية. فالقائمةُ هنا تُرشَّح بالرتبة **تسهيلاً** لا حمايةً.
class UsersScreen extends StatefulWidget {
  const UsersScreen({super.key});

  @override
  State<UsersScreen> createState() => _UsersScreenState();
}

class _UsersScreenState extends State<UsersScreen> {
  final _search = TextEditingController();

  Future<(AdminPage<AdminUser>, List<RoleOption>)>? _future;

  /// 🔄 1.1.0 — هل يُنشئ ويُدير (لا المشرفُ ولا مشرفُ المعاهد المطّلع)، وهل يمنح مشرفَ المعاهد إذنَ الإدارة.
  bool _canManage = false;
  bool _grantsInstituteManagement = false;
  String _query = '';

  /// الصفحةُ من 0 كما يعدّها PaginationBar، والخادمُ يعدّها من 1.
  int _page = 0;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _reload());
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  void _reload() {
    final deps = AppScope.of(context);

    setState(() {
      _future = () async {
        final policy = await deps.admin.loadAccountPolicy();
        final users = await deps.admin.loadUsers(
          search: _query.isEmpty ? null : _query,
          page: _page + 1,
        );

        if (mounted) {
          setState(() {
            _canManage = policy.canManage && deps.session.can('users.manage');
            _grantsInstituteManagement = policy.grantsInstituteManagement;
          });
        }

        return (users, policy.roles);
      }()..ignore();
    });
  }

  void _searchFor(String value) {
    _query = value.trim();
    _page = 0;
    _reload();
  }

  /// سحبُ القائمة إلى الأسفل يعيد قراءتها — على الهاتف بدل زرّ التحديث.
  Future<void> _pull() {
    _reload();

    return _future!.then((_) {}, onError: (_) {});
  }

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('المستخدمون والأدوار'),
        actions: [
          const PhoneSyncAction(),
          // على الهاتف تُسحب القائمةُ إلى الأسفل بدل الزرّ.
          if (!AdminConfig.isPhone)
            IconButton(
              tooltip: 'تحديث',
              icon: const NzIcon(NzIcons.review),
              onPressed: _reload,
            ),
          if (deps.session.can('users.invite') && _canManage)
            AdaptiveAction(
              icon: NzIcons.userPlus,
              label: 'حساب جديد',
              filled: true,
              onPressed: _invite,
            ),
        ],
      ),
      body: CollapsingHeader(
        header: Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
          child: TextField(
            controller: _search,
            onSubmitted: _searchFor,
            decoration: InputDecoration(
              isDense: true,
              prefixIcon: const NzIcon(NzIcons.search, size: 20),
              hintText: context.isCompact
                  ? 'ابحث بالاسم أو اسم الدخول'
                  : 'ابحث بالاسم أو اسم الدخول ثم اضغط Enter',
              border: const OutlineInputBorder(),
              suffixIcon: IconButton(
                icon: const NzIcon(NzIcons.arrowRight),
                onPressed: () => _searchFor(_search.text),
              ),
            ),
          ),
        ),
        child: RefreshIndicator(
          onRefresh: _pull,
          child: FutureBuilder<(AdminPage<AdminUser>, List<RoleOption>)>(
            future: _future,
            builder: (context, snapshot) {
              if (snapshot.hasError) {
                return _NetworkError(error: snapshot.error!, onRetry: _reload);
              }

              if (!snapshot.hasData) {
                return const Center(child: CircularProgressIndicator());
              }

              final (users, roles) = snapshot.data!;

              if (users.items.isEmpty) {
                return const EmptyState(
                  message: 'لا مستخدمين مطابقين.',
                  icon: NzIcons.badge,
                );
              }

              return Column(
                children: [
                  Expanded(
                    child: ListView.separated(
                      padding: const EdgeInsets.symmetric(horizontal: 4),
                      itemCount: users.items.length,
                      separatorBuilder: (_, _) => const Divider(height: 1),
                      itemBuilder: (context, index) => _UserRow(
                        user: users.items[index],
                        roles: roles,
                        canManage: _canManage,
                        grantsInstituteManagement: _grantsInstituteManagement,
                        onChanged: _reload,
                      ),
                    ),
                  ),
                  PaginationBar(
                    page: users.page - 1,
                    pageSize: users.perPage,
                    total: users.total,
                    onPage: (page) {
                      _page = page;
                      _reload();
                    },
                  ),
                ],
              );
            },
          ),
        ),
      ),
    );
  }

  Future<void> _invite() async {
    final deps = AppScope.of(context);
    final roles = await deps.admin.loadRoles();

    if (!mounted) {
      return;
    }

    final form = await showUserForm(context, roles: roles);

    if (form == null || !mounted) {
      return;
    }

    IssuedCredentials? credentials;

    final ok = await runConnected(context, () async {
      credentials = await deps.admin.inviteUser(
        firstName: form.firstName,
        lastName: form.lastName,
        email: form.email,
        phone: form.phone,
        role: form.role!,
      );
    }, success: 'أُنشئ الحساب.');

    if (!ok || !mounted) {
      return;
    }

    _reload();

    // **تُعرَض مرّةً واحدة**: لا قناةَ بريدٍ في المشروع، والتسليمُ طباعةٌ ونسخٌ يدوي — وتبقى في
    // «بيانات الدخول» لمن يعلو صاحبَها رتبةً.
    if (credentials != null) {
      await showCredentialsDialog(context, credentials!);
    }
  }
}

/// ما يُكتب في نموذج الحساب — للإنشاء ([role] مطلوب) وللتعديل ([role] لا يُسأل عنه).
class UserFormResult {
  const UserFormResult({
    required this.firstName,
    required this.lastName,
    this.email,
    this.phone,
    this.role,
    this.managesInstitutes,
  });

  final String firstName;
  final String lastName;
  final String? email;
  final String? phone;
  final String? role;

  /// 🔄 1.1.0 — `null` حين لا يُسأل عنه (غيرُ المبرمج، أو حسابٌ ليس مشرفَ معاهد).
  final bool? managesInstitutes;
}

/// نموذجُ الحساب نفسه في الإنشاء والتعديل، كنافذتَي اللوحة: الاسمُ والكنية والبريد والجوال، والدورُ عند الإنشاء.
Future<UserFormResult?> showUserForm(
  BuildContext context, {
  List<RoleOption>? roles,
  AdminUser? editing,
  bool offerInstituteManagement = false,
}) {
  var managesInstitutes = editing?.managesInstitutes ?? true;
  final first = TextEditingController(text: editing?.firstName ?? '');
  final last = TextEditingController(text: editing?.lastName ?? '');
  final email = TextEditingController(text: editing?.email ?? '');
  final phone = TextEditingController(text: editing?.phone ?? '');
  var role = editing != null || roles == null || roles.isEmpty
      ? null
      : roles.first.name;

  return showDialog<UserFormResult>(
    context: context,
    builder: (dialogContext) => StatefulBuilder(
      builder: (dialogContext, setDialogState) => AlertDialog(
        title: Text(
          editing == null ? 'حساب جديد' : 'تعديل بيانات ${editing.name}',
        ),
        content: SizedBox(
          width: 440,
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              spacing: 16,
              children: [
                TextField(
                  controller: first,
                  autofocus: true,
                  onChanged: (_) => setDialogState(() {}),
                  decoration: const InputDecoration(
                    labelText: 'الاسم',
                    border: OutlineInputBorder(),
                  ),
                ),
                TextField(
                  controller: last,
                  onChanged: (_) => setDialogState(() {}),
                  decoration: const InputDecoration(
                    labelText: 'الكنية',
                    border: OutlineInputBorder(),
                  ),
                ),
                TextField(
                  controller: email,
                  keyboardType: TextInputType.emailAddress,
                  textDirection: TextDirection.ltr,
                  decoration: const InputDecoration(
                    labelText: 'البريد الإلكتروني (اختياري)',
                    border: OutlineInputBorder(),
                  ),
                ),
                TextField(
                  controller: phone,
                  keyboardType: TextInputType.phone,
                  textDirection: TextDirection.ltr,
                  decoration: const InputDecoration(
                    labelText: 'الجوال (اختياري)',
                    border: OutlineInputBorder(),
                  ),
                ),
                if (editing == null)
                  DropdownButtonFormField<String>(
                    initialValue: role,
                    isExpanded: true,
                    decoration: const InputDecoration(
                      labelText: 'الدور',
                      border: OutlineInputBorder(),
                    ),
                    // الكتالوجُ من الخادم: الأدوارُ الإدارية التي يحقّ لصاحب الحساب إسنادُها.
                    items: [
                      for (final option in roles ?? const <RoleOption>[])
                        DropdownMenuItem(
                          value: option.name,
                          child: Text(option.label),
                        ),
                    ],
                    onChanged: (value) => setDialogState(() => role = value),
                  ),
                if (offerInstituteManagement)
                  SwitchListTile(
                    contentPadding: EdgeInsets.zero,
                    title: const Text('يدير المعاهد التي يشرف عليها'),
                    subtitle: const Text(
                      'إضافةٌ وتعديلٌ وحذف في معاهده. وإطفاؤه يجعله يطّلع فقط.',
                    ),
                    value: managesInstitutes,
                    onChanged: (value) =>
                        setDialogState(() => managesInstitutes = value),
                  ),
                if (editing == null)
                  Text(
                    'حساباتُ الأساتذة وأولياء الأمور والطلاب يولّدها النظامُ مع سجلّاتها، وتُدار من «بيانات الدخول».',
                    style: Theme.of(dialogContext).textTheme.bodySmall,
                  )
                else
                  Text(
                    'كلمةُ المرور تُدار من «بيانات الدخول».',
                    style: Theme.of(dialogContext).textTheme.bodySmall,
                  ),
              ],
            ),
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(),
            child: const Text('إلغاء'),
          ),
          FilledButton(
            onPressed:
                first.text.trim().isEmpty ||
                    last.text.trim().isEmpty ||
                    (editing == null && role == null)
                ? null
                : () => Navigator.of(dialogContext).pop(
                    UserFormResult(
                      firstName: first.text.trim(),
                      lastName: last.text.trim(),
                      email: email.text.trim(),
                      phone: phone.text.trim(),
                      role: role,
                      managesInstitutes: offerInstituteManagement
                          ? managesInstitutes
                          : null,
                    ),
                  ),
            child: Text(editing == null ? 'إنشاء' : 'حفظ'),
          ),
        ],
      ),
    ),
  );
}

class _UserRow extends StatelessWidget {
  const _UserRow({
    required this.user,
    required this.roles,
    required this.canManage,
    required this.grantsInstituteManagement,
    required this.onChanged,
  });

  final AdminUser user;
  final List<RoleOption> roles;

  /// هل يدير صاحبُ الجلسة الحساباتِ أصلاً؟ وما يملكه على هذا الحساب في [AdminUser.canManage].
  final bool canManage;
  final bool grantsInstituteManagement;
  final VoidCallback onChanged;

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);
    final theme = Theme.of(context);

    // 🔄 1.1.0 — الحسابُ نفسُه يقول ما يُفعل به (AccountAdministration على الخادم): المديرُ يرى نظيرَه ولا يديره.
    final canManage =
        this.canManage && user.canManage && deps.session.can('users.manage');
    final revocable = [
      for (final role in user.roles)
        if (role.isAdministrative) role,
    ];

    final actions = [
      if (canManage)
        RowAction(
          icon: NzIcons.edit,
          label: 'تعديل البيانات',
          onPressed: () => _edit(context),
        ),
      if (canManage)
        RowAction(
          icon: NzIcons.shield,
          label: 'إسناد دور',
          onPressed: () => _assign(context),
        ),
      if (canManage)
        for (final role in revocable)
          RowAction(
            icon: NzIcons.close,
            label: role.institute == null
                ? 'سحب «${role.label}»'
                : 'سحب «${role.label}» (${role.institute})',
            destructive: true,
            onPressed: () => _revoke(context, role),
          ),
      // أمانةُ المكتبة للمشرف، يمنحها من يدير المكتبة — كاللوحة.
      if (canManage &&
          user.roles.any((role) => role.role == 'supervisor') &&
          AppScope.of(context).session.can('library.manage'))
        RowAction(
          icon: NzIcons.bookshelf,
          label: user.isLibrarian ? 'سحب أمانة المكتبة' : 'تعيينه أميناً للمكتبة',
          onPressed: () => _librarian(context),
        ),
      if (canManage)
        RowAction(
          icon: user.isActive ? NzIcons.lockClosed : NzIcons.lockOpen,
          label: user.isActive ? 'إقفال الحساب' : 'فتح الحساب',
          destructive: user.isActive,
          onPressed: () => _toggleActivation(context),
        ),
      if (canManage && user.canDelete)
        RowAction(
          icon: NzIcons.trash,
          label: 'حذف الحساب',
          destructive: true,
          onPressed: () => _delete(context),
        ),
    ];

    return ListTile(
      title: Row(
        spacing: 8,
        children: [
          Flexible(child: Text(user.name)),
          if (!user.isActive)
            Chip(
              label: const Text('مقفل', style: TextStyle(fontSize: 12)),
              padding: EdgeInsets.zero,
              visualDensity: VisualDensity.compact,
              backgroundColor: theme.colorScheme.errorContainer,
            ),
        ],
      ),
      subtitle: Text(
        [
          user.username ?? user.email ?? 'بلا اسم دخول',
          if (user.roles.isEmpty)
            'بلا دور'
          else
            user.roles
                .map(
                  (r) => r.institute == null
                      ? r.label
                      : '${r.label} (${r.institute})',
                )
                .join(' · '),
        ].join(' — '),
      ),
      // الأفعالُ في قائمةٍ بأسمائها على الشاشتين: صارت خمسةً أو أكثر بسحب الأدوار.
      trailing: actions.isEmpty ? null : RowActionsMenu(actions: actions),
    );
  }

  Future<void> _edit(BuildContext context) async {
    final form = await showUserForm(
      context,
      editing: user,
      offerInstituteManagement:
          grantsInstituteManagement && user.isRegionSupervisor,
    );

    if (form == null || !context.mounted) {
      return;
    }

    final ok = await runConnected(
      context,
      () => AppScope.of(context).admin.updateUser(
        userId: user.id,
        firstName: form.firstName,
        lastName: form.lastName,
        email: form.email,
        phone: form.phone,
        managesInstitutes: form.managesInstitutes,
      ),
      success: 'حُفظت بيانات الحساب.',
    );

    if (ok) {
      onChanged();
    }
  }

  Future<void> _librarian(BuildContext context) async {
    final grant = !user.isLibrarian;
    final ok = await runConnected(
      context,
      () => AppScope.of(context).admin.setLibrarian(user.id, grant: grant),
      success: grant ? 'صار ${user.name} أميناً للمكتبة.' : 'سُحبت أمانةُ المكتبة من ${user.name}.',
    );

    if (ok) {
      onChanged();
    }
  }

  /// 🔄 1.1.0 — حذفُ الحساب نهائياً؛ ويبقى ما كتبه في السجلّ بلا اسمه.
  Future<void> _delete(BuildContext context) async {
    final confirmed = await confirmAction(
      context,
      title: 'حذف الحساب',
      message:
          'سيُحذف حسابُ «${user.name}» نهائياً.\nويبقى ما كتبه في السجلّ بلا اسمه.',
      confirmLabel: 'حذف',
      destructive: true,
    );

    if (!confirmed || !context.mounted) {
      return;
    }

    final ok = await runConnected(
      context,
      () => AppScope.of(context).admin.deleteUser(user.id),
      success: 'حُذف الحساب.',
    );

    if (ok) {
      onChanged();
    }
  }

  Future<void> _assign(BuildContext context) async {
    final held = {for (final role in user.roles) role.role};

    final picked = await showDialog<String>(
      context: context,
      builder: (dialogContext) => SimpleDialog(
        title: Text('إسناد دور إلى ${user.name}'),
        children: [
          if (roles.isEmpty)
            const Padding(
              padding: EdgeInsets.all(16),
              child: Text('لا دور إدارياً تملك إسنادَه.'),
            ),
          for (final role in roles)
            SimpleDialogOption(
              onPressed: held.contains(role.name)
                  ? null
                  : () => Navigator.of(dialogContext).pop(role.name),
              child: Text(
                held.contains(role.name)
                    ? '${role.label} (مُسنَد)'
                    : role.label,
              ),
            ),
        ],
      ),
    );

    if (picked == null || !context.mounted) {
      return;
    }

    final ok = await runConnected(
      context,
      () =>
          AppScope.of(context).admin.assignRole(userId: user.id, role: picked),
      success: 'أُسند الدور.',
    );

    if (ok) {
      onChanged();
    }
  }

  Future<void> _revoke(BuildContext context, UserRoleAssignment role) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('سحب الدور'),
        content: Text(
          role.institute == null
              ? 'يُسحب دور «${role.label}» من ${user.name}.'
              : 'يُسحب دور «${role.label}» من ${user.name} في ${role.institute}.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('إلغاء'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('سحب'),
          ),
        ],
      ),
    );

    if (confirmed != true || !context.mounted) {
      return;
    }

    final ok = await runConnected(
      context,
      () => AppScope.of(context).admin.revokeRole(
        userId: user.id,
        role: role.role,
        instituteUuid: role.instituteUuid,
      ),
      success: 'سُحب الدور.',
    );

    if (ok) {
      onChanged();
    }
  }

  Future<void> _toggleActivation(BuildContext context) async {
    final closing = user.isActive;

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(closing ? 'إقفال الحساب' : 'فتح الحساب'),
        content: Text(
          closing
              // وهو أثرٌ لا يعرفه من لم يقرأ البروتوكول، فيُقال هنا.
              ? 'لن يدخل ${user.name} بعدها، ويُمسح مخزنُ جهازه عند أوّل '
                    'محاولةٍ يرفضها الخادم — فما لم يُزامَن من كتاباته يضيع.'
              : 'يعود ${user.name} إلى الدخول بكلمته الحالية.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('إلغاء'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: Text(closing ? 'إقفال' : 'فتح'),
          ),
        ],
      ),
    );

    if (confirmed != true || !context.mounted) {
      return;
    }

    final ok = await runConnected(
      context,
      () =>
          AppScope.of(context).admin
              .setActivation(userId: user.id, active: !closing),
      success: closing ? 'أُقفل الحساب.' : 'فُتح الحساب.',
    );

    if (ok) {
      onChanged();
    }
  }
}

/// شاشةٌ تقرأ من الشبكة تحتاج حالةَ فشلٍ صريحة — و**تمييزَ الانقطاع من الرفض**:
/// «لا شبكة» عملٌ يُعاد، و«ليس لك ذلك» حكمٌ لا تُجدي إعادتُه.
class _NetworkError extends StatelessWidget {
  const _NetworkError({required this.error, required this.onRetry});

  final Object error;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return EmptyState(
      message: isOffline(error)
          ? 'هذا البابُ يحتاج اتصالاً: الحساباتُ لا تُزامَن ولا تُخزَّن على الجهاز.\n'
                'أعِد المحاولة حين تعود الشبكة.'
          : messageFor(error),
      icon: isOffline(error) ? NzIcons.offline : NzIcons.exclamationCircle,
      onRetry: onRetry,
    );
  }
}
