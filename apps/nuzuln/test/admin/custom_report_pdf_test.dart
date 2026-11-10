import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:nuzuln/src/features/admin/reports/report_documents.dart';
import 'package:nuzuln/src/features/admin/reports/report_fonts.dart';
import 'package:mousqe_core/mousqe_core.dart';

/// 🔄 1.1.0 — التقريرُ المخصّص يُبنى مستنداً بخطوطه العربية، بقسمٍ لكل حلقة عند التجميع.
///
/// و`REPORT_PDF_OUT` يحفظ المستندَ في مسارٍ يُعطى، فيُرسم صوراً ويُفحص بالعين (العربيةُ والاتجاهُ والجداول).
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('the custom report builds a PDF with a section per circle', () async {
    final report = CustomReport.fromJson({
      'entity': 'students',
      'type': 'points',
      'sort': 'desc',
      'group': 'circle',
      'from': '2026-10-01',
      'to': '2026-10-30',
      'course': 'دورة الشتاء 1447',
      'sort_key': 'total',
      'columns': [
        {'key': 'quran', 'label': 'القرآن'},
        {'key': 'hadith', 'label': 'الحديث'},
        {'key': 'mutun', 'label': 'المتون'},
        {'key': 'attendance', 'label': 'الحضور'},
        {'key': 'manual', 'label': 'يدوية'},
        {'key': 'total', 'label': 'المجموع'},
      ],
      'groups': [
        for (final circle in ['حلقة الفاروق', 'حلقة الصدّيق'])
          {
            'title': circle,
            'shift': 'الدوام الصباحي',
            'rows': [
              for (var i = 0; i < 12; i++)
                {
                  'name': 'محمد أحمد الطالب ${i + 1}',
                  'circle': circle,
                  'values': {
                    'quran': 120 - i * 5,
                    'hadith': 10,
                    'mutun': 4.5,
                    'attendance': 20,
                    'manual': 0,
                    'total': 154.5 - i * 5,
                  },
                },
            ],
          },
      ],
    });

    final document = await ReportDocuments.custom(
      report: report,
      fonts: await ReportFonts.load(),
      instituteName: 'معهد النور',
      institutePhone: '0933000000',
      generatedOn: DateTime(2026, 10, 30),
    );
    final bytes = await document.save();

    expect(bytes.length, greaterThan(1000));

    final out = Platform.environment['REPORT_PDF_OUT'];
    if (out != null) {
      File(out).writeAsBytesSync(bytes);
    }
  });

  test('the daily and points reports build right to left (1.1.0)', () async {
    final fonts = await ReportFonts.load();
    final day = DateTime(2026, 10, 29);

    final daily = await ReportDocuments.daily(
      report: CircleDailyReport(
        circleName: 'حلقة زيد بن ثابت',
        shiftName: 'الدوام الصباحي',
        room: 'القاعة 2',
        teachersLabel: 'الأستاذ إبراهيم الأحمد',
        date: day,
        sessionStatus: 'completed',
        names: const {
          AttendanceStatus.absent: ['حمزة سامر الخطيب'],
          AttendanceStatus.late: ['أحمد سامر الأحمد'],
        },
        breakdown: const StatusBreakdown(present: 2, absent: 1, late: 1, excused: 0),
        rate: 75,
        rank: 1,
        cumulativeRate: 92.9,
        sessionsCount: 6,
      ),
      fonts: fonts,
      instituteName: 'معهد النور',
      rows: const [
        DailySheetRow(name: 'أحمد سامر الأحمد', status: AttendanceStatus.late, points: 1, note: 'تأخّر  30 دقيقة'),
        DailySheetRow(
          name: 'أنس فادي القاسم',
          status: AttendanceStatus.present,
          recitations: ['حفظ: النبأ 1–40'],
          points: 6,
        ),
        DailySheetRow(name: 'حمزة سامر الخطيب', status: AttendanceStatus.absent),
      ],
    );

    final points = await ReportDocuments.points(
      report: PointsReport(
        circleName: 'حلقة زيد بن ثابت',
        shiftName: 'الدوام الصباحي',
        from: DateTime(2026, 10, 1),
        to: day,
        rows: const [
          PointsReportRow(
            studentId: 1,
            studentName: 'أنس فادي القاسم',
            quran: 120,
            hadith: 10,
            mutun: 4.5,
            attendance: 20,
            manual: 0,
            rank: 1,
          ),
        ],
      ),
      fonts: fonts,
      instituteName: 'معهد النور',
    );

    final dailyBytes = await daily.save();
    final pointsBytes = await points.save();

    expect(dailyBytes.length, greaterThan(1000));
    expect(pointsBytes.length, greaterThan(1000));

    final out = Platform.environment['REPORT_PDF_OUT'];
    if (out != null) {
      File(out.replaceFirst('.pdf', '-daily.pdf')).writeAsBytesSync(dailyBytes);
      File(out.replaceFirst('.pdf', '-points.pdf')).writeAsBytesSync(pointsBytes);
    }
  });
}
