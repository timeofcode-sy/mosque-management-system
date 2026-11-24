import 'dart:typed_data';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/sync_bar.dart';

/// ✅ م.11.8 — المديرُ وبياناتُ معهده كلِّها، كصفحة «الاستيراد والتصدير» في اللوحة: يصدّرها في Excel، ويضيف إليها
/// من مصنّفٍ بعد تحقّقٍ لا يكتب شيئاً، ويغلق المعهدَ بكتابة اسمه.
///
/// كلُّه متّصل: الملفُّ يُبنى ويُقرأ على الخادم، والإضافةُ تعود إلى الجهاز في السحب كأيّ تغيير.
class InstituteDataScreen extends StatelessWidget {
  const InstituteDataScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final session = AppScope.of(context).session;

    return Scaffold(
      appBar: AppBar(title: const Text('الاستيراد والتصدير'), actions: const [PhoneSyncAction()]),
      body: ListView(
        padding: const EdgeInsets.all(NzSpace.s4),
        children: [
          if (session.can('institute.export')) const _ExportCard(),
          if (session.can('institute.import')) const _ImportCard(),
          if (session.can('institute.close')) const _CloseCard(),
        ],
      ),
    );
  }
}

/// يحفظ ملفاً نزّله من الخادم حيث يختار المستخدم، ويقول ما جرى.
Future<void> _save(BuildContext context, Future<Uint8List> Function() download, String title, String fileName) async {
  final messenger = ScaffoldMessenger.of(context);

  try {
    final bytes = await download();
    final saved = await FilePicker.saveFile(
      dialogTitle: title,
      fileName: fileName,
      bytes: bytes,
    );

    if (saved != null) {
      messenger.showSnackBar(const SnackBar(content: Text('حُفظ الملف.')));
    }
  } on Object catch (error) {
    messenger.showSnackBar(SnackBar(content: Text(messageFor(error))));
  }
}

class _ExportCard extends StatefulWidget {
  const _ExportCard();

  @override
  State<_ExportCard> createState() => _ExportCardState();
}

class _ExportCardState extends State<_ExportCard> {
  bool _busy = false;

  Future<void> _export() async {
    final admin = AppScope.of(context).admin;
    final today = DateTime.now().toIso8601String().substring(0, 10);

    setState(() => _busy = true);
    await _save(context, admin.exportInstituteWorkbook, 'حفظ بيانات المعهد', 'institute-$today.xlsx');

    if (mounted) {
      setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Card(
      key: const ValueKey('export-card'),
      child: Padding(
        padding: const EdgeInsets.all(NzSpace.s4),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: NzSpace.s3,
          children: [
            Text('تصدير المعهد', style: NzType.title),
            const Text(
              'مصنّفٌ واحد فيه المعهدُ ودواماته، والأساتذة، وورقةٌ لكل حلقةٍ بطلابها، وأولياءُ الأمور، وأسماءُ الدخول '
              '(بلا كلمات المرور). احفظه نسخةً لك، أو انقل به بياناتك إلى حيث تشاء.',
            ),
            FilledButton.icon(
              onPressed: _busy ? null : _export,
              icon: const NzIcon(NzIcons.download, size: 18),
              label: Text(_busy ? 'يُجهَّز الملف…' : 'تنزيل بيانات المعهد (xlsx)'),
            ),
          ],
        ),
      ),
    );
  }
}

class _ImportCard extends StatefulWidget {
  const _ImportCard();

  @override
  State<_ImportCard> createState() => _ImportCardState();
}

class _ImportCardState extends State<_ImportCard> {
  PlatformFile? _file;
  WorkbookImportReport? _report;
  bool _checked = false;
  bool _busy = false;
  String? _error;

  Future<void> _pick() async {
    final files = await FilePicker.pickFiles(
      dialogTitle: 'اختر المصنّف',
      type: FileType.custom,
      allowedExtensions: const ['xlsx'],
    );

    if (files.isNotEmpty && mounted) {
      setState(() {
        _file = files.first;
        _report = null;
        _error = null;
      });
    }
  }

  Future<void> _run({required bool dryRun}) async {
    final file = _file;

    if (file == null) {
      setState(() => _error = 'اختر المصنّف أولاً.');

      return;
    }

    if (!dryRun &&
        await showDialog<bool>(
              context: context,
              builder: (context) => AlertDialog(
                title: const Text('الإضافة إلى المعهد'),
                content: const Text('تُضاف حلقاتُ المصنّف وطلابُه إلى المعهد الآن. متابعة؟'),
                actions: [
                  TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('إلغاء')),
                  FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('أضِف')),
                ],
              ),
            ) !=
            true) {
      return;
    }

    if (!mounted) {
      return;
    }

    final deps = AppScope.of(context);

    setState(() {
      _busy = true;
      _error = null;
    });

    try {
      final report = await deps.admin.importInstituteWorkbook(await file.readAsBytes(), file.name, dryRun: dryRun);

      if (report.imported) {
        // ما أُضيف يصل إلى الجهاز في السحب كأيّ تغيير.
        deps.sync.syncNow().ignore();
      }

      if (mounted) {
        setState(() {
          _report = report;
          _checked = dryRun;
          _busy = false;

          if (report.imported) {
            _file = null;
          }
        });
      }
    } on Object catch (error) {
      if (mounted) {
        setState(() {
          _busy = false;
          _error = messageFor(error);
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final report = _report;
    final admin = AppScope.of(context).admin;

    return Card(
      key: const ValueKey('import-card'),
      child: Padding(
        padding: const EdgeInsets.all(NzSpace.s4),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: NzSpace.s3,
          children: [
            Text('الإضافة من Excel', style: NzType.title),
            const Text(
              'يضيف إلى معهدك حلقاتٍ جديدة بطلابها وأوليائهم، وأساتذةً ودوامات. الحلقةُ الموجودة باسمها تُرفض ولا تُدمج، '
              'وخطأٌ واحد يُلغي الإضافة كلَّها ويُسرد مع غيره بموضعه. ابدأ من النموذج الفارغ.',
            ),
            Wrap(
              spacing: NzSpace.s2,
              runSpacing: NzSpace.s2,
              children: [
                OutlinedButton.icon(
                  onPressed: () => _save(context, admin.instituteWorkbookTemplate, 'حفظ النموذج الفارغ', 'institute-template.xlsx'),
                  icon: const NzIcon(NzIcons.download, size: 18),
                  label: const Text('النموذج الفارغ'),
                ),
                OutlinedButton.icon(
                  key: const ValueKey('pick-workbook'),
                  onPressed: _busy ? null : _pick,
                  icon: const NzIcon(NzIcons.upload, size: 18),
                  label: Text(_file?.name ?? 'اختر المصنّف'),
                ),
              ],
            ),
            if (_error != null) Text(_error!, style: NzType.label.copyWith(color: c.danger)),
            if (report != null) _ReportBox(report: report, checked: _checked),
            Wrap(
              spacing: NzSpace.s2,
              runSpacing: NzSpace.s2,
              children: [
                OutlinedButton(
                  key: const ValueKey('check-workbook'),
                  onPressed: _busy ? null : () => _run(dryRun: true),
                  child: const Text('تحقّق بلا حفظ'),
                ),
                FilledButton(
                  key: const ValueKey('run-import'),
                  onPressed: _busy ? null : () => _run(dryRun: false),
                  child: const Text('أضِف إلى المعهد'),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _ReportBox extends StatelessWidget {
  const _ReportBox({required this.report, required this.checked});

  final WorkbookImportReport report;
  final bool checked;

  @override
  Widget build(BuildContext context) {
    final c = context.nz;
    final valid = report.isValid;
    final counts = report.counts.map((row) => '${row.label}: ${row.count}').join(' · ');

    return Container(
      padding: const EdgeInsets.all(NzSpace.s3),
      decoration: BoxDecoration(
        color: valid ? c.successSoft : c.dangerSoft,
        borderRadius: BorderRadius.circular(NzRadius.sm),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 4,
        children: [
          Text(
            valid
                ? (checked ? 'المصنّف سليم — لم يُحفظ شيء بعد.' : 'أُضيف المصنّف إلى المعهد. وزّع بيانات دخول الحسابات الجديدة.')
                : 'لم يُضف شيء — صحّح المصنّف ثم أعد (${report.errors.length}):',
            style: NzType.label.copyWith(color: valid ? c.success : c.danger),
          ),
          if (valid && counts.isNotEmpty) Text(counts, style: NzType.caption),
          for (final error in report.errors) Text('• $error', style: NzType.caption.copyWith(color: c.danger)),
          for (final warning in report.warnings) Text('تنبيه: $warning', style: NzType.caption.copyWith(color: c.warning)),
        ],
      ),
    );
  }
}

/// ✅ م.11.8c — إغلاقُ المعهد: يُؤرشف فوراً، ويُحذف بعد المهلة ما لم يعده الفريق. وبعده يخرج المديرُ من التطبيق:
/// كلُّ طلبٍ بعده 403 `institute_archived`، ولا معنى لمخزنٍ لمعهدٍ أغلقه صاحبُه.
class _CloseCard extends StatelessWidget {
  const _CloseCard();

  Future<void> _close(BuildContext context) async {
    final deps = AppScope.of(context);
    final purgeAfter = await showDialog<String>(
      context: context,
      builder: (_) => _CloseDialog(admin: deps.admin, name: deps.session.snapshot?.institute.name ?? ''),
    );

    if (purgeAfter == null || !context.mounted) {
      return;
    }

    await showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('أُغلق المعهد'),
        content: Text(
          'أُرشف المعهد، وتُحذف بياناتُه نهائياً بعد $purgeAfter. '
          'إن غيّرت رأيك قبل ذلك فتواصل مع فريق نزلاً ليعيده كما كان.',
        ),
        actions: [FilledButton(onPressed: () => Navigator.pop(context), child: const Text('حسناً'))],
      ),
    );

    await deps.session.signOut();
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return Card(
      key: const ValueKey('close-card'),
      shape: RoundedRectangleBorder(
        side: BorderSide(color: c.danger.withValues(alpha: 0.4)),
        borderRadius: BorderRadius.circular(NzRadius.md),
      ),
      child: Padding(
        padding: const EdgeInsets.all(NzSpace.s4),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: NzSpace.s3,
          children: [
            Text('إغلاق المعهد', style: NzType.title.copyWith(color: c.danger)),
            const Text(
              'يُؤرشف المعهدُ فوراً فلا يدخله أحدٌ من أهله، وتتوقّف تطبيقاتُهم. ويبقى مدّةً يستطيع فريقُ نزلاً في أثنائها '
              'إعادتَه كما كان، ثم تُحذف بياناتُه نهائياً. نزّل بيانات المعهد قبل الإغلاق إن أردت الاحتفاظ بها.',
            ),
            OutlinedButton.icon(
              key: const ValueKey('open-close-institute'),
              style: OutlinedButton.styleFrom(foregroundColor: c.danger),
              onPressed: () => _close(context),
              icon: const NzIcon(NzIcons.archive, size: 18),
              label: const Text('إغلاق المعهد…'),
            ),
          ],
        ),
      ),
    );
  }
}

class _CloseDialog extends StatefulWidget {
  const _CloseDialog({required this.admin, required this.name});

  final AdminRepository admin;
  final String name;

  @override
  State<_CloseDialog> createState() => _CloseDialogState();
}

class _CloseDialogState extends State<_CloseDialog> {
  final _confirmation = TextEditingController();
  final _reason = TextEditingController();
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _confirmation.dispose();
    _reason.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() {
      _busy = true;
      _error = null;
    });

    try {
      final purgeAfter = await widget.admin.closeInstitute(confirmation: _confirmation.text, reason: _reason.text);

      if (mounted) {
        Navigator.pop(context, purgeAfter ?? '');
      }
    } on Object catch (error) {
      if (mounted) {
        setState(() {
          _busy = false;
          _error = messageFor(error);
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.nz;

    return AlertDialog(
      title: Text('إغلاق «${widget.name}»'),
      content: SizedBox(
        width: 420,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: NzSpace.s3,
          children: [
            const Text('للتأكيد، اكتب اسم المعهد كما هو.'),
            TextField(
              key: const ValueKey('close-confirmation'),
              controller: _confirmation,
              decoration: const InputDecoration(labelText: 'اسم المعهد'),
              onChanged: (_) => setState(() {}),
            ),
            TextField(
              controller: _reason,
              decoration: const InputDecoration(labelText: 'السبب (اختياري)'),
              maxLines: 2,
            ),
            if (_error != null) Text(_error!, style: NzType.label.copyWith(color: c.danger)),
          ],
        ),
      ),
      actions: [
        TextButton(onPressed: _busy ? null : () => Navigator.pop(context), child: const Text('تراجع')),
        FilledButton(
          key: const ValueKey('confirm-close-institute'),
          style: FilledButton.styleFrom(backgroundColor: c.danger),
          // الاسمُ يُطابَق على الخادم، والزرُّ يُفتح حين يُكتب شيءٌ وحده.
          onPressed: _busy || _confirmation.text.trim().isEmpty ? null : _submit,
          child: const Text('أغلق المعهد'),
        ),
      ],
    );
  }
}
