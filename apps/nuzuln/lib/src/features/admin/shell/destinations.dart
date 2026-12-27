import 'package:flutter/material.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
import 'package:mousqe_core/mousqe_core.dart';

import '../screens/announcements_screen.dart';
import '../screens/attendance_hub_screen.dart';
import '../screens/badges_screen.dart';
import '../screens/catalog_screen.dart';
import '../screens/conflicts_screen.dart';
import '../screens/circles_screen.dart';
import '../screens/contact_messages_screen.dart';
import '../screens/credentials_screen.dart';
import '../screens/curricula_screen.dart';
import '../screens/dashboard_screen.dart';
import '../screens/enrollments_screen.dart';
import '../screens/exams_screen.dart';
import '../screens/excuses_screen.dart';
import '../screens/fields_traits_screen.dart';
import '../screens/institute_data_screen.dart';
import '../screens/institute_settings_screen.dart';
import '../screens/institutes_screen.dart';
import '../screens/lessons/lessons_screen.dart';
import '../screens/library_screen.dart';
import '../screens/oversight_screens.dart';
import '../screens/registrations_screen.dart';
import '../screens/reports_screen.dart';
import '../screens/stats_screen.dart';
import '../screens/server_backups_screen.dart';
import '../screens/students_screen.dart';
import '../screens/system_screens.dart';
import '../screens/teachers_screen.dart';
import '../screens/users_screen.dart';

/// عائلاتُ الأبواب في القائمة الجانبية — عناوينُ تجميعٍ لا شاشات.
enum SectionGroup {
  overview('الاطّلاع'),
  circle('الحلقة والتفقّد'),
  daily('الإدارة اليومية'),
  institute('المعهد'),
  system('النظام');

  const SectionGroup(this.label);

  final String label;
}

/// بابٌ في القائمة الجانبية: عنوانُه، وأيقونتُه، و**الصلاحيةُ التي تفتحه**.
class DesktopSection {
  const DesktopSection({
    required this.id,
    required this.label,
    required this.icon,
    required this.group,
    required this.permissions,
    required this.builder,
  });

  final String id;
  final String label;
  final String icon;
  final SectionGroup group;

  /// يُفتح البابُ بـ**واحدةٍ** من هذه لا بكلّها: «الطلاب» يراها من يملك
  /// `students.view` قارئاً، ومن يملك `students.manage` كاتباً — والفرقُ بينهما
  /// داخلَ الشاشة لا في ظهورها. وقائمةٌ فارغة تعني باباً يفتحه كلُّ من دخل.
  final List<String> permissions;

  final WidgetBuilder builder;

  bool isVisibleTo(BootstrapSnapshot? snapshot) {
    if (permissions.isEmpty) {
      return true;
    }

    return snapshot?.canAny(permissions) ?? false;
  }
}

/// كتالوجُ الأبواب كاملاً — وترتيبُه هو ترتيبُ القائمة الجانبية.
///
/// أُعلنت الأبوابُ كلُّها في م.6.3 وشاشاتُها placeholder، **ومُلئت آخرُها في
/// م.6.6**. ولماذا أُعلنت قبل شاشاتها؟ لأن هذه القائمة هي **عقدُ الصلاحيات**
/// نفسُه: أن يرى المشرفُ ما يخصّه ولا يرى ما لا يخصّه. ولو أُخّرت إلى شاشاتها
/// لَما اختُبر ترشيحُها قبل أن يكتمل نصفُ المرحلة. وبناءُ ذلك على `user.permissions` من `/bootstrap`
/// لا على اسم الدور هو القرار 3 في [PHASE-6-STAGES.MD §0] — نسخةٌ واحدة من
/// البرنامج، وواجهتُها تفترق بما يملكه فاتحُها.
const List<DesktopSection> desktopSections = [
  DesktopSection(
    id: 'dashboard',
    label: 'الصفحة الرئيسية',
    icon: NzIcons.grid,
    group: SectionGroup.overview,
    permissions: ['reports.view'],
    builder: _dashboard,
  ),
  DesktopSection(
    id: 'reports',
    label: 'التقارير والطباعة',
    icon: NzIcons.printer,
    group: SectionGroup.overview,
    permissions: ['reports.view', 'reports.export'],
    builder: _reports,
  ),
  // 🔄 1.1.0 — نظيرُ «الإحصائيات» في اللوحة، من محرّكها على الخادم.
  DesktopSection(
    id: 'stats',
    label: 'الإحصائيات',
    icon: NzIcons.trend,
    group: SectionGroup.overview,
    permissions: ['reports.view'],
    builder: _stats,
  ),
  DesktopSection(
    id: 'overview',
    label: 'مقارنة المعاهد',
    icon: NzIcons.mosque,
    group: SectionGroup.overview,
    permissions: ['institutes.overview'],
    builder: _overview,
  ),
  DesktopSection(
    id: 'attendance',
    label: 'التفقّد',
    icon: NzIcons.attendance,
    group: SectionGroup.circle,
    permissions: ['attendance.view'],
    builder: _attendance,
  ),
  DesktopSection(
    id: 'teacher-attendance',
    label: 'تفقّد الأساتذة',
    icon: NzIcons.clock,
    group: SectionGroup.circle,
    permissions: ['attendance.amend'],
    builder: _teacherAttendance,
  ),
  DesktopSection(
    id: 'circles',
    label: 'الحلقات',
    icon: NzIcons.halaqa,
    group: SectionGroup.circle,
    permissions: ['circles.view'],
    builder: _circles,
  ),
  // ✅ م.12.4 — الدروسُ الجماعية: لمن يديرها أو يسجّل حضورَها أو يطبع بطاقات الطلاب، وتُخفى إن أطفأها المعهد.
  DesktopSection(
    id: 'lessons',
    label: 'الدروس الجماعية',
    icon: NzIcons.mosque,
    group: SectionGroup.circle,
    permissions: ['lessons.manage', 'lessons.attendance', 'student_cards.print'],
    builder: _lessons,
  ),
  DesktopSection(
    id: 'students',
    label: 'الطلاب',
    icon: NzIcons.certificate,
    group: SectionGroup.daily,
    permissions: ['students.view', 'students.manage'],
    builder: _students,
  ),
  DesktopSection(
    id: 'teachers',
    label: 'الأساتذة',
    icon: NzIcons.user,
    group: SectionGroup.daily,
    permissions: ['teachers.manage'],
    builder: _teachers,
  ),
  DesktopSection(
    id: 'enrollments',
    label: 'التسجيل والنقل',
    icon: NzIcons.review,
    group: SectionGroup.daily,
    permissions: ['enrollments.manage', 'transfers.manage'],
    builder: _enrollments,
  ),
  DesktopSection(
    id: 'exams',
    label: 'الاختبارات',
    icon: NzIcons.certificate,
    group: SectionGroup.daily,
    // لطاقم المعهد: `progress.view` يملكها الطالبُ ووليُّ الأمر أيضاً.
    permissions: ['progress.manage'],
    builder: _exams,
  ),
  DesktopSection(
    id: 'excuses',
    label: 'أعذار الغياب',
    icon: NzIcons.envelopeOpen,
    group: SectionGroup.daily,
    permissions: ['excuses.review'],
    builder: _excuses,
  ),
  DesktopSection(
    id: 'announcements',
    label: 'الإعلانات',
    icon: NzIcons.announcement,
    group: SectionGroup.daily,
    permissions: ['announcements.manage'],
    builder: _announcements,
  ),
  // كتالوجُ الأوسمة: يراه من يمنحها، ويضيف إليه ويعدّله حاملُ badges.manage.
  DesktopSection(
    id: 'badges',
    label: 'الأوسمة',
    icon: NzIcons.medal,
    group: SectionGroup.daily,
    permissions: ['badges.manage', 'badges.award'],
    builder: _badges,
  ),
  // م.10.5 — المكتبة: لمدير المعهد ولمن منحه أمانتَها، وتُخفى إن لم يفعّلها المعهد.
  DesktopSection(
    id: 'library',
    label: 'المكتبة',
    icon: NzIcons.bookshelf,
    group: SectionGroup.daily,
    permissions: ['library.manage'],
    builder: _library,
  ),
  DesktopSection(
    id: 'catalog',
    label: 'الدورات وأوقات الدوام',
    icon: NzIcons.calendar,
    group: SectionGroup.institute,
    permissions: ['courses.manage', 'shifts.manage', 'circles.manage'],
    builder: _catalog,
  ),
  DesktopSection(
    id: 'curricula',
    label: 'المناهج',
    icon: NzIcons.mushaf,
    group: SectionGroup.institute,
    permissions: ['curricula.manage'],
    builder: _curricula,
  ),
  DesktopSection(
    id: 'users',
    label: 'المستخدمون والأدوار',
    icon: NzIcons.badge,
    group: SectionGroup.institute,
    permissions: ['users.view', 'users.manage', 'users.invite'],
    builder: _users,
  ),
  DesktopSection(
    id: 'credentials',
    label: 'بيانات الدخول',
    icon: NzIcons.key,
    group: SectionGroup.institute,
    permissions: ['credentials.export', 'credentials.manage'],
    builder: _credentials,
  ),
  DesktopSection(
    id: 'settings',
    label: 'بيانات المعهد',
    icon: NzIcons.settings,
    group: SectionGroup.institute,
    permissions: ['settings.manage'],
    builder: _settings,
  ),
  DesktopSection(
    id: 'fields',
    label: 'الواصفات والصفات',
    icon: NzIcons.list,
    group: SectionGroup.institute,
    permissions: ['settings.manage'],
    builder: _fields,
  ),
  // ✅ م.11.8 — بياناتُ المعهد في Excel وإغلاقُه، للمدير كصفحتها في اللوحة.
  DesktopSection(
    id: 'institute-data',
    label: 'الاستيراد والتصدير',
    icon: NzIcons.grid,
    group: SectionGroup.institute,
    permissions: ['institute.import', 'institute.export', 'institute.close'],
    builder: _instituteData,
  ),
  DesktopSection(
    id: 'institutes',
    label: 'المعاهد',
    icon: NzIcons.mosque,
    group: SectionGroup.institute,
    permissions: ['institutes.manage'],
    builder: _institutes,
  ),
  DesktopSection(
    id: 'registrations',
    label: 'طلبات التسجيل',
    icon: NzIcons.envelope,
    group: SectionGroup.institute,
    // ما وصل من «سجّل مسجدك» في الموقع — عند من يُنشئ المعاهد، كما في اللوحة.
    permissions: ['institutes.manage'],
    builder: _registrations,
  ),
  DesktopSection(
    id: 'messages',
    label: 'رسائل التواصل',
    icon: NzIcons.send,
    group: SectionGroup.institute,
    permissions: ['institutes.manage'],
    builder: _messages,
  ),
  DesktopSection(
    id: 'conflicts',
    label: 'التعارضات',
    icon: NzIcons.attendance,
    group: SectionGroup.system,
    permissions: ['conflicts.review'],
    builder: _conflicts,
  ),
  DesktopSection(
    id: 'backups',
    label: 'النسخ الاحتياطية',
    icon: NzIcons.server,
    group: SectionGroup.system,
    // تصديرُ قاعدة الخادم كاملةً — أداةُ المبرمج، كشاشتها في اللوحة. وحلّ محلَّ النسخ
    // المحلّي لملفّ drift: مصدرُ الحقيقة قاعدةُ الخادم لا مخزنُ الجهاز.
    permissions: ['system.debug'],
    builder: _backups,
  ),
  // أدواتُ المبرمج التي كانت في اللوحة وحدها.
  DesktopSection(
    id: 'devices',
    label: 'الأجهزة',
    icon: NzIcons.phone,
    group: SectionGroup.system,
    permissions: ['system.debug'],
    builder: _devices,
  ),
  DesktopSection(
    id: 'change-log',
    label: 'سجل التغييرات',
    icon: NzIcons.list,
    group: SectionGroup.system,
    permissions: ['system.debug'],
    builder: _changeLog,
  ),
  DesktopSection(
    id: 'app-releases',
    label: 'إصدارات التطبيقات',
    icon: NzIcons.download,
    group: SectionGroup.system,
    permissions: ['system.debug'],
    builder: _releases,
  ),
];

/// ما يظهر منها لصاحب هذه اللقطة — **ما لا يملكه المستخدم لا يظهر أصلاً**.
///
/// لا إخفاءٌ بتعطيلٍ ولا رسالةُ «لا تملك الصلاحية» عند الضغط: بابٌ مقفلٌ ظاهر
/// يجعل نصفَ البرنامج حائطاً أمام المشرف، وهو لا يعنيه أصلاً.
List<DesktopSection> visibleSections(BootstrapSnapshot? snapshot) {
  return [
    for (final section in desktopSections)
      // م.10.5 — بابُ المكتبة لا يظهر لمعهدٍ لم يفعّلها، إلا لمديره: منه يفعّلها (1.2.3).
      if (section.isVisibleTo(snapshot) &&
          (section.id != 'library' || (snapshot?.libraryEnabled ?? false) || (snapshot?.can('settings.manage') ?? false)) &&
          // ✅ م.12.4 — البطاقاتُ وحدها تبقى إن أُطفئت الدروس: صلاحيتُها خارج مفتاح الميزة.
          (section.id != 'lessons' || (snapshot?.lessonsEnabled ?? false) || (snapshot?.can('student_cards.print') ?? false)))
        section,
  ];
}

// ✅ م.6.6 — الأربعةُ الأخيرة: فصار الخمسةَ عشرَ باباً كلُّها مفتوحةً، **ولم يبقَ
// بابٌ واحد على `PlaceholderScreen`**.
Widget _dashboard(BuildContext context) => const DashboardScreen();

Widget _reports(BuildContext context) => const ReportsScreen();

Widget _stats(BuildContext context) => const StatsScreen();

// ✅ م.6.4 — أوّلُ بابين تُملأ شاشاتُهما.
Widget _attendance(BuildContext context) => const AttendanceHubScreen();

Widget _lessons(BuildContext context) => const LessonsScreen();

Widget _circles(BuildContext context) => const CirclesScreen();

// ✅ م.6.5 — الإدارةُ اليومية وسطحُ الإدارة: تسعةُ أبوابٍ تُملأ دفعةً واحدة.
Widget _students(BuildContext context) => const StudentsScreen();

Widget _enrollments(BuildContext context) => const EnrollmentsScreen();

Widget _excuses(BuildContext context) => const ExcusesScreen();

// سجلُّ السبر — يكتبه الأساتذةُ من تطبيقهم، ويُقرأ هنا من الشبكة.
Widget _exams(BuildContext context) => const ExamsScreen();

// ما كان في لوحة الويب وحدها: الأساتذةُ والإعلاناتُ والواصفاتُ والصفات.
Widget _teachers(BuildContext context) => const TeachersScreen();

Widget _announcements(BuildContext context) => const AnnouncementsScreen();

Widget _badges(BuildContext context) => const BadgesScreen();

Widget _library(BuildContext context) => const LibraryScreen();

Widget _instituteData(BuildContext context) => const InstituteDataScreen();

Widget _fields(BuildContext context) => const FieldsTraitsScreen();

Widget _catalog(BuildContext context) => const CatalogScreen();

Widget _curricula(BuildContext context) => const CurriculaScreen();

Widget _users(BuildContext context) => const UsersScreen();

Widget _credentials(BuildContext context) => const CredentialsScreen();

Widget _settings(BuildContext context) => const InstituteSettingsScreen();

Widget _institutes(BuildContext context) => const InstitutesScreen();

Widget _conflicts(BuildContext context) => const ConflictsScreen();

Widget _registrations(BuildContext context) => const RegistrationsScreen();

Widget _backups(BuildContext context) => const ServerBackupsScreen();

Widget _overview(BuildContext context) => const InstitutesOverviewScreen();

Widget _teacherAttendance(BuildContext context) => const TeacherAttendanceScreen();

Widget _messages(BuildContext context) => const ContactMessagesScreen();

Widget _devices(BuildContext context) => const DevicesScreen();

Widget _changeLog(BuildContext context) => const ChangeLogScreen();

Widget _releases(BuildContext context) => const AppReleasesScreen();
