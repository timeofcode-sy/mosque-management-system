import 'package:drift/drift.dart';

/// نظيرُ جدول `library_loans` الخادمي — م.10.4، **قراءةً فقط**.
///
/// يصل بالسحب كي يطابق مجموعُ النقاط المحسوبُ على الجهاز (تقريرُ النقاط في برنامج
/// الإدارة) رقمَ الخادم: نقاطُ المكتبة مصدرٌ سادس فيه، مجمَّدةٌ في `points` يومَ
/// الإرجاع. والكتابةُ كلُّها REST من باب المكتبة.
@DataClassName('LibraryLoanRow')
class LibraryLoans extends Table {
  IntColumn get id => integer().autoIncrement()();
  TextColumn get uuid => text().unique()();
  IntColumn get studentId => integer()();
  DateTimeColumn get loanedOn => dateTime()();
  DateTimeColumn get returnedOn => dateTime().nullable()();
  TextColumn get level => text().nullable()();
  RealColumn get points => real().withDefault(const Constant(0))();
}
