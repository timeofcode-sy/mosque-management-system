import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
import 'package:printing/printing.dart';

import '../../di/app_scope.dart';
import '../../reports/report_fonts.dart';
import '../../reports/report_image.dart';
import '../../reports/report_logo.dart';
import '../../reports/student_cards_document.dart';

/// ✅ م.12.6 — بطاقاتُ الطلاب ذاتُ رمز QR: يُختار طلابُ حلقةٍ (أو المعهد كلّه) ثم تُعاين البطاقاتُ PDF وتُطبع أو تُشارك.
/// تُبنى من المخزن المحلي بلا شبكة.
class LessonCardsTab extends StatefulWidget {
  const LessonCardsTab({super.key});

  @override
  State<LessonCardsTab> createState() => _LessonCardsTabState();
}

class _LessonCardsTabState extends State<LessonCardsTab> {
  String? _circle;
  final Set<String> _selected = {};
  List<StudentListEntry>? _students;
  bool _seeded = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();

    if (_students == null) {
      AppScope.of(context).students.loadStudents().then((students) {
        if (!mounted) return;

        setState(() {
          _students = [for (final student in students) if (student.status == 'active') student];
          if (!_seeded) {
            _selected.addAll(_students!.map((student) => student.uuid));
            _seeded = true;
          }
        });
      });
    }
  }

  List<StudentListEntry> get _shown => [
        for (final student in _students ?? const <StudentListEntry>[])
          if (_circle == null || student.circleName == _circle) student,
      ];

  void _preview() {
    final deps = AppScope.of(context);
    final chosen = [for (final student in _shown) if (_selected.contains(student.uuid)) student];

    Navigator.of(context).push(MaterialPageRoute<void>(
      builder: (_) => Scaffold(
        appBar: AppBar(title: Text('بطاقات الطلاب (${chosen.length})')),
        body: PdfPreview(
          canDebug: false,
          canChangeOrientation: false,
          canChangePageFormat: false,
          pdfFileName: 'student-cards.pdf',
          actions: [
            PdfPreviewAction(
              icon: const NzIcon(NzIcons.image, semanticLabel: 'حفظ صورة'),
              onPressed: (context, build, format) => ReportImage.export(
                ScaffoldMessenger.of(context),
                pdf: Future.value(build(format)),
                baseName: 'student-cards',
              ),
            ),
          ],
          build: (format) async {
            final snapshot = deps.session.snapshot;
            // الصورُ معاً لا واحدةً بعد أخرى: صورةٌ لم تُحفظ على الجهاز تُجلب من الخادم بمهلةٍ، والغائبةُ ظِلٌّ.
            final photos = await Future.wait([
              for (final student in chosen)
                ReportLogo.image(deps.media, MediaTarget.student, student.uuid, fallback: student.photoPath),
            ]);
            final document = await StudentCardsDocument.build(
              cards: [
                for (final (i, student) in chosen.indexed)
                  StudentCardData(
                    uuid: student.uuid,
                    name: student.fullName,
                    circle: student.circleName,
                    registrationNo: student.registrationNo,
                    birthYear: student.birthDate?.year,
                    photo: photos[i],
                  ),
              ],
              fonts: await ReportFonts.load(),
              instituteName: snapshot?.institute.name ?? 'المعهد',
              theme: snapshot?.institute.theme,
              logo: await ReportLogo.of(deps.media, snapshot?.institute, trim: true),
            );

            return document.save();
          },
        ),
      ),
    ));
  }

  @override
  Widget build(BuildContext context) {
    final students = _students;

    if (students == null) {
      return const Center(child: CircularProgressIndicator());
    }

    final circles = {for (final student in students) ?student.circleName}.toList()..sort();
    final shown = _shown;
    final chosen = shown.where((student) => _selected.contains(student.uuid)).length;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
          child: Text(
            'بطاقةٌ على وجهين: بياناتُ الطالب في الوجه، ورمزُ QR في الظهر. اطبع بقلب الورقة على الحافة الطويلة.',
            style: TextStyle(color: context.nz.inkMuted),
          ),
        ),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
          child: Row(
            children: [
              Expanded(
                child: DropdownButtonFormField<String?>(
                  initialValue: _circle,
                  decoration: const InputDecoration(labelText: 'الحلقة', border: OutlineInputBorder()),
                  items: [
                    const DropdownMenuItem<String?>(value: null, child: Text('كل الحلقات')),
                    for (final circle in circles) DropdownMenuItem<String?>(value: circle, child: Text(circle)),
                  ],
                  onChanged: (value) => setState(() => _circle = value),
                ),
              ),
              const SizedBox(width: 8),
              TextButton(
                onPressed: () => setState(() => _selected.addAll(shown.map((student) => student.uuid))),
                child: const Text('تحديد الكل'),
              ),
              TextButton(
                onPressed: () => setState(() => _selected.removeAll(shown.map((student) => student.uuid))),
                child: const Text('إلغاء'),
              ),
            ],
          ),
        ),
        Expanded(
          child: ListView(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            children: [
              for (final student in shown)
                CheckboxListTile(
                  value: _selected.contains(student.uuid),
                  title: Text(student.fullName),
                  subtitle: Text([?student.circleName, ?student.registrationNo].join(' · ')),
                  onChanged: (on) => setState(() => on == true ? _selected.add(student.uuid) : _selected.remove(student.uuid)),
                ),
            ],
          ),
        ),
        Padding(
          padding: const EdgeInsets.all(16),
          child: FilledButton.icon(
            key: const ValueKey('print-cards'),
            onPressed: chosen == 0 ? null : _preview,
            icon: const NzIcon(NzIcons.printer, size: 20),
            label: Text('معاينة وطباعة $chosen بطاقة'),
          ),
        ),
      ],
    );
  }
}
