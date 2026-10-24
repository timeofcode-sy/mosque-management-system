import 'dart:async';

import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../media/image_picking.dart';
import '../widgets/adaptive.dart';
import '../widgets/connected_action.dart';
import '../widgets/form_section.dart';
import '../widgets/photo_field.dart';
import '../widgets/sync_bar.dart';

/// بياناتُ المعهد ومهلةُ التأخير — ✅ م.6.5، فوق `PUT /admin/institute`.
///
/// 🔄 أُزيلت ألوانُ المعهد الثلاثة من هذه الشاشة: لم تعد تصبغ التطبيقاتِ ولا اللوحة (`MousqeTheme`)،
/// فحقلٌ يُعدَّل ولا يغيّر شيئاً يُضلّل صاحبَه. ولا تُرسل في الحمولة، فيبقى ما في الخادم كما هو.
///
/// **والقيمُ تُقرأ من اللقطة لا من الشبكة**: `institutes` جدولٌ يُزامَن، ولقطةُ
/// `/bootstrap` تحمل المعهدَ أصلاً — ولذلك لا `GET` في
/// `InstituteAdminController`. وما ينقص هو الكتابةُ وحدها.
///
/// **والحمولةُ الجزئية لا تمسح ما قبلها**: قواعدُ `InstituteForm` تطلب الألوانَ
/// والتفقّدَ والنقاطَ كاملةً لأن اللوحة ترسل النموذج كلَّه، وهذه الشاشةُ ترسل
/// بابين. فبدل تليين القاعدة تُكمَّل الحمولةُ على الخادم من الحالة المخزَّنة قبل
/// التحقّق ([CHECKPOINT-PHASE-6.2.MD §3.4](../../../../../docs/checkpoints/CHECKPOINT-PHASE-6.2.MD)).
///
/// **والشعارُ بابٌ مستقلٌّ عن «حفظ»** — يُكتب لحظةَ اختياره في الطابور لا في `PUT`:
/// يعمل أوف-لاين، ويُرفع multipart بعد الدفعة ([MediaRepository]). وكان خارجَ الشاشة
/// منذ م.6.2 لأن عقدَ الرفع لم يكن مفتوحاً في الـ API ([API.md §3.10.7]).
class InstituteSettingsScreen extends StatefulWidget {
  const InstituteSettingsScreen({super.key});

  @override
  State<InstituteSettingsScreen> createState() =>
      _InstituteSettingsScreenState();
}

class _InstituteSettingsScreenState extends State<InstituteSettingsScreen> {
  final _name = TextEditingController();
  final _shortName = TextEditingController();
  final _phone = TextEditingController();
  final _email = TextEditingController();
  final _address = TextEditingController();

  late int _grace;

  bool _ready = false;
  bool _saving = false;
  bool _pickingLogo = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _fill());
  }

  @override
  void dispose() {
    for (final controller in [_name, _shortName, _phone, _email, _address]) {
      controller.dispose();
    }
    super.dispose();
  }

  void _fill() {
    final snapshot = AppScope.of(context).session.snapshot;
    final institute = snapshot?.institute;

    _name.text = institute?.name ?? '';
    _phone.text = institute?.phone ?? '';
    _email.text = institute?.email ?? '';
    _grace = snapshot?.lateGraceMinutes ?? 0;

    setState(() => _ready = true);
  }

  @override
  Widget build(BuildContext context) {
    if (!_ready) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }

    return Scaffold(
      appBar: AppBar(
        title: const Text('بيانات المعهد'),
        actions: [
          const PhoneSyncAction(),
          AdaptiveAction(
            icon: NzIcons.save,
            label: 'حفظ',
            filled: true,
            busy: _saving,
            onPressed: _saving ? null : _save,
          ),
        ],
      ),
      body: ListView(
        padding: EdgeInsets.all(context.gutter(24)),
        children: [
          FormSection(
            title: 'البيانات الأساسية',
            children: [
              _field(_name, 'اسم المعهد', width: 380),
              _field(_shortName, 'الاسم المختصر'),
              _field(_phone, 'الهاتف'),
              _field(_email, 'البريد الإلكتروني'),
              _field(_address, 'العنوان', width: 640),
            ],
          ),
          FormSection(
            title: 'التفقّد',
            children: [
              SizedBox(
                width: 300,
                child: TextFormField(
                  initialValue: _grace.toString(),
                  keyboardType: TextInputType.number,
                  decoration: const InputDecoration(
                    labelText: 'مهلة التأخير بالدقائق',
                    helperText: 'بعدها يُحسب الحاضرُ متأخّراً',
                    isDense: true,
                    border: OutlineInputBorder(),
                  ),
                  onChanged: (value) => _grace = int.tryParse(value) ?? _grace,
                ),
              ),
            ],
          ),
          FormSection(
            title: 'شعار المعهد',
            child: _logo(context),
          ),
        ],
      ),
    );
  }

  /// يُعرض في رأس البرنامج وفي رأس التقارير المطبوعة — ويُحفظ لحظةَ اختياره، لا مع «حفظ».
  Widget _logo(BuildContext context) {
    final deps = AppScope.of(context);
    final institute = deps.session.snapshot?.institute;

    if (institute == null) {
      return const SizedBox.shrink();
    }

    return StreamBuilder<String?>(
      stream: deps.media.watchImage(MediaTarget.institute, institute.uuid, fallback: institute.logoPath),
      builder: (context, logo) => StreamBuilder<bool>(
        stream: deps.media.watchPending(MediaTarget.institute, institute.uuid),
        builder: (context, pending) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 8,
          children: [
            PhotoField(
              target: MediaTarget.institute,
              image: MediaScope.imageOf(context, logo.data),
              busy: _pickingLogo,
              pending: pending.data ?? false,
              onPick: () => _pickLogo(institute.uuid),
              onRemove: () => _removeLogo(institute.uuid),
            ),
            Text(
              'يظهر في رأس البرنامج وفي التقارير المطبوعة. ويُحفظ لحظةَ اختياره ويُرفع مع المزامنة.',
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _pickLogo(String instituteUuid) async {
    final deps = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);

    setState(() => _pickingLogo = true);

    try {
      final image = await pickImage(context, MediaTarget.institute);

      if (image != null) {
        await deps.media.setImage(MediaTarget.institute, instituteUuid, image);
        messenger.showSnackBar(const SnackBar(content: Text('حُفظ الشعار وصُفَّ للمزامنة.')));
        unawaited(deps.sync.syncNow());
      }
    } on Object catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(imageErrorMessage(error))));
    } finally {
      if (mounted) {
        setState(() => _pickingLogo = false);
      }
    }
  }

  Future<void> _removeLogo(String instituteUuid) async {
    final confirmed = await confirmAction(
      context,
      title: 'حذف الشعار',
      message: 'سيُحذف شعارُ المعهد من التطبيقات والتقارير.',
      confirmLabel: 'حذف',
      destructive: true,
    );

    if (!confirmed || !mounted) {
      return;
    }

    final deps = AppScope.of(context);

    await deps.media.removeImage(MediaTarget.institute, instituteUuid);
    unawaited(deps.sync.syncNow());
  }

  Widget _field(
    TextEditingController controller,
    String label, {
    double width = 300,
  }) {
    return SizedBox(
      width: width,
      child: TextField(
        controller: controller,
        decoration: InputDecoration(
          labelText: label,
          isDense: true,
          border: const OutlineInputBorder(),
        ),
      ),
    );
  }

  Future<void> _save() async {
    setState(() => _saving = true);

    final deps = AppScope.of(context);

    await runConnected(context, () async {
      await deps.admin.updateInstitute({
        'name': _name.text.trim(),
        // الهاتفُ والبريد يُملآن من اللقطة فيُرسلان دائماً (وتفريغُهما مقصود). أما الاسمُ المختصر
        // والعنوان فليسا في اللقطة: يُرسلان إن كُتبا، وإلا غابا عن الحمولة فبقي ما في الخادم —
        // وكانا يُرسلان فارغَين فيمحوان القيمةَ المحفوظة عند كل حفظ.
        'short_name': ?_text(_shortName),
        'phone': _text(_phone),
        'email': _text(_email),
        'address': ?_text(_address),
        'attendance': {'late_grace_minutes': _grace},
      });

      // اللقطةُ تُعاد قراءتُها فيظهر الاسمُ والهاتفُ الجديدان في مكانهما — في الرأس و«حول التطبيق».
      await deps.session.refreshSnapshot();
    }, success: 'حُفظت بيانات المعهد.');

    if (mounted) {
      setState(() => _saving = false);
    }
  }

  static String? _text(TextEditingController controller) =>
      controller.text.trim().isEmpty ? null : controller.text.trim();
}
