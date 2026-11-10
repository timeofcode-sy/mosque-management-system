import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../di/app_scope.dart';
import '../widgets/sync_button.dart';
import 'attendance_screen.dart';

/// «حلقاتي» — الشاشة الأولى بعد الدخول.
///
/// تُقرأ من drift لا من `/teacher/circles`: اللقطة الأولى تصل في `/bootstrap`،
/// وما بعدها يصل في `sync/pull`، فالشاشة تعمل بلا شبكة من أول إقلاعٍ ثانٍ.
class CirclesScreen extends StatelessWidget {
  const CirclesScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final deps = AppScope.of(context);
    final session = deps.session;
    final snapshot = session.snapshot;
    final teacherUuid = session.teacherUuid;

    return Scaffold(
      appBar: AppBar(
        leadingWidth: 64,
        leading: const Center(child: BrandMark(size: 40)),
        title: Text(snapshot?.institute.name ?? 'حلقاتي'),
        // المزامنةُ زرٌّ يتبدّل شكلُه بالحال لا شريطٌ يأكل من الشاشة، وما لا يتّسع له شريطُ
        // هاتفٍ بعرض 360 في قائمة «المزيد».
        // سجلُّ الجلسات والإعلاناتُ و«المزيد» صارت ألسنةً في الشريط السفلي ([TeacherShell]).
        actions: const [AppSyncButton()],
      ),
      body: _body(context, teacherUuid, snapshot?.courseName),
    );
  }

  Widget _body(BuildContext context, String? teacherUuid, String? courseName) {
    final deps = AppScope.of(context);

    if (teacherUuid == null) {
      // حسابٌ ليس حساب أستاذ، أو لقطةٌ من خادمٍ أقدم لا يبعث `teacher_uuid`.
      return const EmptyState(
        message: 'هذا الحساب ليس حساب أستاذ، أو لم تصل بياناتُه بعد.\nجرّب المزامنة ثم أعد الفتح.',
        icon: NzIcons.userMinus,
      );
    }

    return StreamBuilder<List<CircleView>>(
      stream: deps.repository.watchCircles(teacherUuid),
      builder: (context, snapshot) {
        if (!snapshot.hasData) {
          return const Center(child: CircularProgressIndicator());
        }

        final circles = snapshot.data!;

        if (circles.isEmpty) {
          // قبل أوّل سحبٍ ناجح لا يُحكم بشيء: المخزنُ فارغٌ لأنه لم يمتلئ بعد، لا لأن الأستاذ بلا حلقة.
          return StreamBuilder<DateTime?>(
            stream: deps.sync.lastPulledAt,
            builder: (context, pulled) => pulled.data == null
                ? const Center(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      spacing: 16,
                      children: [
                        CircularProgressIndicator(),
                        Text('جارٍ تحميل حلقاتك وطلابها…'),
                      ],
                    ),
                  )
                : _noCircles(deps, courseName),
          );
        }

        // الحديثُ الذي سُمّي منه النظامُ في رأس الرئيسيّة، ثم الحلقات — في عمودٍ على الهاتف، وبطاقتين في
        // الصفّ على الحاسوب (🔄 1.3.0).
        return ListView(
          padding: const EdgeInsets.all(12),
          children: [
            const HomeHadith(padding: EdgeInsets.zero),
            const SizedBox(height: 16),
            AdaptiveColumns(children: [for (final circle in circles) _CircleCard(circle: circle)]),
          ],
        );
      },
    );
  }

  /// حالةٌ مفهومة لا شاشةٌ فارغة: لا دورة جارية أصلاً، أو لم تُسنَد حلقة بعد.
  Widget _noCircles(AppDependencies deps, String? courseName) => EmptyState(
        message: courseName == null
            ? 'لا دورة جارية في المعهد الآن.\nستظهر حلقاتك فور أن تبدأ الدورة.'
            : 'لم تُسنَد إليك حلقةٌ في «$courseName» بعد.',
        icon: NzIcons.certificate,
        onRetry: deps.sync.syncNow,
      );
}

class _CircleCard extends StatelessWidget {
  const _CircleCard({required this.circle});

  final CircleView circle;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Card(
      clipBehavior: Clip.antiAlias,
      child: ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
        title: Text(circle.circleName, style: theme.textTheme.titleMedium),
        subtitle: Padding(
          padding: const EdgeInsets.only(top: 4),
          child: Text(
            [
              '${circle.shiftName} · ${circle.shiftStartsAtLabel}',
              if (circle.room != null) _room(circle.room!),
              '${circle.studentsCount} طالباً',
            ].join(' — '),
          ),
        ),
        trailing: const NzIcon(NzIcons.chevronLeft),
        onTap: () => Navigator.of(context).push(
          MaterialPageRoute<void>(
            builder: (_) =>
                AttendanceScreen(circle: circle, date: DateTime.now()),
          ),
        ),
      ),
    );
  }
}

/// «قاعة 2» لا «قاعة القاعة 2».
///
/// الحقلُ نصٌّ حرٌّ يكتبه المعهد من اللوحة، فبعضُهم يكتب الرقم («2») وبعضُهم يكتب
/// الاسم كاملاً («القاعة 1»). فتُضاف الكلمةُ لمن لم يكتبها ولا تُكرَّر على من كتبها —
/// والفحصُ بالاحتواء لا بالبداية لأن التعريف يسبقها.
String _room(String room) => room.contains('قاعة') ? room : 'قاعة $room';
