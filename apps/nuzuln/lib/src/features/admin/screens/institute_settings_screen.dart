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

/// بياناتُ المعهد وإعداداتُه — فوق `GET`/`PUT /admin/institute`.
///
/// 🔄 1.1.0 — **كلُّ ما في نموذج اللوحة** (`InstituteForm`): البياناتُ الأساسية، ومهلةُ التأخير، وعلامةُ النجاح في
/// السبر ونقاطُ سبر الجزء، ونقاطُ الحفظ والتلاوة والحديث والمتون، ونقاطُ الحضور لكل حالة، ومعاملُ التقدير. وكانت
/// الشاشةُ تحمل البياناتِ ومهلةَ التأخير وحدها.
///
/// **وتُقرأ من الخادم لا من اللقطة**: هذه إعداداتٌ حسّاسة تحسب النقاطَ والنجاح لكل طالب، فتُحرَّر متّصلةً على آخر
/// ما حُفظ — لا على لقطةٍ قديمة في الجهاز يكتب حفظُها فوق ما غيّره غيرُه. وبلا اتصالٍ لا تُفتح، وتقول ذلك. وبعد
/// الحفظ تُعاد اللقطةُ فوراً فيعمل الجهازُ بالقيم الجديدة.
///
/// وألوانُ المعهد ليست هنا: لم تعد تصبغ التطبيقاتِ ولا اللوحة (`MousqeTheme`)، ولا تُرسل فيبقى ما في الخادم.
///
/// **والشعارُ بابٌ مستقلٌّ عن «حفظ»** — يُكتب لحظةَ اختياره في الطابور لا في `PUT`: يعمل أوف-لاين، ويُرفع
/// multipart بعد الدفعة ([MediaRepository]).
class InstituteSettingsScreen extends StatefulWidget {
  const InstituteSettingsScreen({super.key});

  /// حالاتُ الحضور ومعاملاتُ التقدير بترتيب اللوحة (`AttendanceStatus` و`RecitationGrade`).
  static const attendanceLabels = {
    'present': 'حاضر',
    'late': 'متأخّر',
    'excused': 'غائب بعذر',
    'absent': 'غائب',
  };

  static const gradeLabels = {
    'excellent': 'ممتاز',
    'very_good': 'جيد جداً',
    'good': 'جيد',
  };

  @override
  State<InstituteSettingsScreen> createState() =>
      _InstituteSettingsScreenState();
}

class _InstituteSettingsScreenState extends State<InstituteSettingsScreen> {
  final _formKey = GlobalKey<FormState>();
  final _controllers = <String, TextEditingController>{};

  bool _loading = true;
  String? _loadError;
  bool _saving = false;
  bool _pickingLogo = false;

  /// 🔄 1.6.5 — جنسُ استمارة الطالب الجديد: `null` من خادمٍ أقدم، فلا يُرسل ويبقى ما فيه.
  String? _defaultGender;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    for (final controller in _controllers.values) {
      controller.dispose();
    }
    super.dispose();
  }

  TextEditingController _c(String key) =>
      _controllers.putIfAbsent(key, TextEditingController.new);

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _loadError = null;
    });

    try {
      final data = await AppScope.of(context).admin.loadInstituteSettings();

      if (!mounted) {
        return;
      }

      final points = (data['points'] as Map?) ?? const {};

      for (final key in ['name', 'short_name', 'phone', 'email', 'address']) {
        _c(key).text = data[key] as String? ?? '';
      }

      _c('attendance.late_grace_minutes').text = _number(
        (data['attendance'] as Map?)?['late_grace_minutes'],
      );
      _c('sabr.pass_mark').text = _number((data['sabr'] as Map?)?['pass_mark']);
      _defaultGender = (data['students'] as Map?)?['default_gender'] as String?;

      for (final key in [
        'teacher_daily_limit',
        'quran_hifz_per_page',
        'quran_tilawah_per_page',
        'hadith_per_item',
        'mutun_per_bayt',
        'quran_exam_per_juz',
      ]) {
        _c('points.$key').text = _number(points[key]);
      }

      // خادمٌ أقدم لا يبعثه، وحقلٌ مطلوبٌ فارغ كان سيوقف حفظَ الإعدادات كلِّها.
      if (_c('points.teacher_daily_limit').text.isEmpty) {
        _c('points.teacher_daily_limit').text = '100';
      }

      for (final status in InstituteSettingsScreen.attendanceLabels.keys) {
        _c('points.attendance.$status').text = _number(
          (points['attendance'] as Map?)?[status],
        );
      }

      for (final grade in InstituteSettingsScreen.gradeLabels.keys) {
        _c('points.grade_multiplier.$grade').text = _number(
          (points['grade_multiplier'] as Map?)?[grade],
        );
      }

      setState(() => _loading = false);
    } on Object catch (error) {
      if (mounted) {
        setState(() => _loadError = messageFor(error));
      }
    }
  }

  /// `10.0` تُعرض `10`، و`2.5` كما هي.
  static String _number(Object? value) {
    if (value is! num) {
      return '';
    }

    return value == value.roundToDouble() ? value.toInt().toString() : '$value';
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return Scaffold(
        appBar: AppBar(title: const Text('بيانات المعهد')),
        body: _loadError == null
            ? const Center(child: CircularProgressIndicator())
            : EmptyState(
                message:
                    '$_loadError\nإعداداتُ المعهد تُقرأ من الخادم وتُحفظ فيه مباشرةً، فتحتاج اتصالاً.',
                icon: NzIcons.offline,
                onRetry: _load,
              ),
      );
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
      body: Form(
        key: _formKey,
        child: ListView(
          padding: EdgeInsets.all(context.gutter(24)),
          children: [
            FormSection(
              title: 'البيانات الأساسية',
              children: [
                _text('name', 'اسم المعهد', width: 380, required: true),
                _text('short_name', 'الاسم المختصر'),
                _text('phone', 'الهاتف'),
                _text('email', 'البريد الإلكتروني'),
                _text('address', 'العنوان', width: 640),
              ],
            ),
            FormSection(title: 'شعار المعهد', child: _logo(context)),
            FormSection(
              title: 'التفقّد',
              children: [
                _numeric(
                  'attendance.late_grace_minutes',
                  'فترة السماح · دقائق',
                  min: 0,
                  max: 240,
                  integer: true,
                  helper: 'يُحسب التأخيرُ من بداية الدوام بعد هذه الدقائق.',
                ),
              ],
            ),
            if (_defaultGender != null)
              FormSection(
                title: 'الطلاب',
                children: [
                  SizedBox(
                    width: 300,
                    child: DropdownButtonFormField<String>(
                      key: const ValueKey('default_gender'),
                      initialValue: _defaultGender,
                      isExpanded: true,
                      decoration: const InputDecoration(
                        labelText: 'الجنس الافتراضي',
                        helperText: 'تأتي به كلُّ استمارة طالبٍ جديد.',
                        isDense: true,
                        border: OutlineInputBorder(),
                      ),
                      items: [
                        for (final entry in genderLabels.entries)
                          DropdownMenuItem(
                            value: entry.key,
                            child: Text(entry.value),
                          ),
                      ],
                      onChanged: (value) =>
                          setState(() => _defaultGender = value),
                    ),
                  ),
                ],
              ),
            FormSection(
              title: 'سبر الأجزاء',
              children: [
                _numeric(
                  'sabr.pass_mark',
                  'علامة النجاح · من 100',
                  min: 0,
                  max: 100,
                  integer: true,
                  helper: 'ينجح في سبر الجزء من بلغ هذه العلامة.',
                ),
                _numeric(
                  'points.quran_exam_per_juz',
                  'نقاط سبر الجزء',
                  min: 0,
                  max: 1000,
                  helper: 'تُضرب في علامة السبر، ولا نقاط لمن لم ينجح.',
                ),
              ],
            ),
            FormSection(
              title: 'النقاط',
              children: [
                _numeric(
                  'points.quran_hifz_per_page',
                  'القرآن · نقاط صفحة الحفظ',
                  min: 0,
                  max: 1000,
                ),
                _numeric(
                  'points.quran_tilawah_per_page',
                  'القرآن · نقاط صفحة التلاوة',
                  min: 0,
                  max: 1000,
                ),
                _numeric(
                  'points.hadith_per_item',
                  'الحديث · لكل حديث',
                  min: 0,
                  max: 1000,
                ),
                _numeric(
                  'points.mutun_per_bayt',
                  'المتون · لكل بيت',
                  min: 0,
                  max: 1000,
                ),
              ],
            ),
            FormSection(
              title: 'نقاط الحضور',
              children: [
                for (final entry
                    in InstituteSettingsScreen.attendanceLabels.entries)
                  _numeric(
                    'points.attendance.${entry.key}',
                    entry.value,
                    min: -100,
                    max: 100,
                    width: 150,
                  ),
              ],
            ),
            FormSection(
              title: 'معامل التقدير',
              children: [
                for (final entry in InstituteSettingsScreen.gradeLabels.entries)
                  _numeric(
                    'points.grade_multiplier.${entry.key}',
                    '${entry.value} %',
                    min: 0,
                    max: 200,
                    width: 150,
                  ),
                Text(
                  'نسبةٌ مئوية تُضرب في نقاط التسميع.',
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              ],
            ),
            FormSection(
              title: 'نقاط الأستاذ',
              children: [
                _numeric(
                  'points.teacher_daily_limit',
                  'الحدّ اليومي',
                  min: 0,
                  max: 100000,
                  integer: true,
                  helper: 'مجموعُ ما يمنحه الأستاذ يدوياً في اليوم. الخصمُ خارج الحدّ، وصفرٌ يعني بلا حدّ.',
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _text(
    String key,
    String label, {
    double width = 300,
    bool required = false,
  }) {
    return SizedBox(
      width: width,
      child: TextFormField(
        controller: _c(key),
        decoration: InputDecoration(
          labelText: required ? '$label *' : label,
          isDense: true,
          border: const OutlineInputBorder(),
        ),
        validator: required
            ? (value) => (value ?? '').trim().isEmpty ? 'حقلٌ مطلوب' : null
            : null,
      ),
    );
  }

  /// حقلٌ رقميّ بحدود `InstituteForm::rules` نفسِها — فيُقال الخطأ هنا قبل أن يرفضه الخادم.
  Widget _numeric(
    String key,
    String label, {
    required num min,
    required num max,
    bool integer = false,
    String? helper,
    double width = 300,
  }) {
    return SizedBox(
      width: width,
      child: TextFormField(
        controller: _c(key),
        keyboardType: TextInputType.numberWithOptions(
          decimal: !integer,
          signed: min < 0,
        ),
        textDirection: TextDirection.ltr,
        decoration: InputDecoration(
          labelText: label,
          helperText: helper,
          helperMaxLines: 2,
          isDense: true,
          border: const OutlineInputBorder(),
        ),
        validator: (value) {
          final parsed = num.tryParse((value ?? '').trim());

          if (parsed == null || (integer && parsed is! int)) {
            return integer ? 'رقمٌ صحيح' : 'رقمٌ مطلوب';
          }

          if (parsed < min || parsed > max) {
            return 'من ${_number(min)} إلى ${_number(max)}';
          }

          return null;
        },
      ),
    );
  }

  num _value(String key) => num.parse(_c(key).text.trim());

  String? _optional(String key) =>
      _c(key).text.trim().isEmpty ? null : _c(key).text.trim();

  /// يُعرض في رأس البرنامج وفي رأس التقارير المطبوعة — ويُحفظ لحظةَ اختياره، لا مع «حفظ».
  Widget _logo(BuildContext context) {
    final deps = AppScope.of(context);
    final institute = deps.session.snapshot?.institute;

    if (institute == null) {
      return const SizedBox.shrink();
    }

    return StreamBuilder<String?>(
      stream: deps.media.watchImage(
        MediaTarget.institute,
        institute.uuid,
        fallback: institute.logoPath,
      ),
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
        messenger.showSnackBar(
          const SnackBar(content: Text('حُفظ الشعار وصُفَّ للمزامنة.')),
        );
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

  Future<void> _save() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    setState(() => _saving = true);

    final deps = AppScope.of(context);

    await runConnected(context, () async {
      // النموذجُ كلُّه في كل حفظ كما في اللوحة: قُرئ من الخادم قبل لحظة، فلا يمحو حقلاً لم يظهر فيه.
      await deps.admin.updateInstitute({
        'name': _c('name').text.trim(),
        'short_name': _optional('short_name'),
        'phone': _optional('phone'),
        'email': _optional('email'),
        'address': _optional('address'),
        'attendance': {
          'late_grace_minutes': _value('attendance.late_grace_minutes'),
        },
        'sabr': {'pass_mark': _value('sabr.pass_mark')},
        if (_defaultGender != null)
          'students': {'default_gender': _defaultGender},
        'points': {
          for (final key in [
            'teacher_daily_limit',
            'quran_hifz_per_page',
            'quran_tilawah_per_page',
            'hadith_per_item',
            'mutun_per_bayt',
            'quran_exam_per_juz',
          ])
            key: _value('points.$key'),
          'attendance': {
            for (final status in InstituteSettingsScreen.attendanceLabels.keys)
              status: _value('points.attendance.$status'),
          },
          'grade_multiplier': {
            for (final grade in InstituteSettingsScreen.gradeLabels.keys)
              grade: _value('points.grade_multiplier.$grade'),
          },
        },
      });

      // اللقطةُ تُعاد فوراً فيحسب الجهازُ بالقيم الجديدة، ويظهر الاسمُ الجديد في الرأس و«حول التطبيق».
      await deps.session.refreshSnapshot();
    }, success: 'حُفظت بيانات المعهد وإعداداته.');

    if (mounted) {
      setState(() => _saving = false);
    }
  }
}
