<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * كل صلاحيات النظام مصنّفة حسب المجال.
     *
     * credentials.export و credentials.manage للمشرف فما فوق: هو من يطبع بطاقات
     * الدخول ويوزّعها على حلقته، ومن يعيد توليد كلمة نسيها طالب. لكنّهما مقيّدتان
     * بالرتبة في AssignUserRole::outranks فلا يبلغ بهما مَن فوقه.
     *
     * @var array<int, string>
     */
    private const PERMISSIONS = [
        'institutes.view', 'institutes.manage', 'institutes.overview',
        'courses.view', 'courses.manage',
        'shifts.manage',
        'circles.view', 'circles.manage',
        'students.view', 'students.manage',
        'teachers.view', 'teachers.manage',
        'guardians.view', 'guardians.manage',
        'enrollments.manage', 'transfers.manage',
        'attendance.view', 'attendance.take', 'attendance.amend', 'attendance.lock',
        'excuses.submit', 'excuses.review',
        'curricula.manage', 'progress.view', 'progress.manage',
        'exams.conduct', 'recitations.hadith', 'recitations.mutun',
        'evaluations.view', 'evaluations.manage',
        'reports.view', 'reports.export',
        'customfields.manage', 'tags.manage',
        'announcements.view', 'announcements.manage',
        'badges.manage', 'badges.award',
        // م.10.2: للمدير بالنجمة، ولمشرفٍ بعينه صلاحيةً مباشرة يمنحها المدير (GrantLibrarian).
        'library.manage',
        // ✅ م.12.1 — الدروسُ الجماعية: يديرها المدير، ويسجّل حضورَها المشرفُ والأستاذُ المأذون له (Teacher::PERMISSIONS)،
        // ويطبع بطاقاتِ الطلاب ذاتَ رمز QR المديرُ والمشرف.
        'lessons.manage', 'lessons.attendance', 'student_cards.print',
        'settings.manage', 'users.view', 'users.manage', 'users.invite',
        // ✅ م.11.8 — مديرُ المعهد يدير بياناتِ معهده بنفسه: يضيف إليها من Excel، ويصدّرها، ويطلب إغلاقه.
        'institute.import', 'institute.export', 'institute.close',
        'credentials.export', 'credentials.manage',
        'sync.pull', 'sync.push', 'conflicts.review',
        'system.debug',
    ];

    /**
     * الأدوار وما يملكه كل دور. النجمة تعني كل الصلاحيات.
     *
     * @var array<string, array<int, string>>
     */
    private const ROLES = [
        'developer' => ['*'],
        'super_admin' => ['*'],
        'region_supervisor' => ['*'],
        'admin' => ['*'],
        'supervisor' => [
            'institutes.view', 'courses.view', 'circles.view', 'students.view', 'students.manage',
            'teachers.view', 'guardians.view', 'enrollments.manage', 'transfers.manage',
            'attendance.view', 'attendance.take', 'attendance.amend', 'attendance.lock',
            'excuses.review', 'progress.view', 'progress.manage', 'exams.conduct', 'recitations.hadith', 'recitations.mutun',
            'evaluations.view', 'evaluations.manage',
            'reports.view', 'reports.export', 'announcements.view', 'announcements.manage',
            'credentials.export', 'credentials.manage',
            'sync.pull', 'sync.push', 'conflicts.review',
            // 🔄 1.1.0: يرى المشرفين ومديري معهده في «المستخدمون والأدوار» ولا يديرهم (AccountAdministration).
            'users.view',
            // م.10.1: يمنح الشارات اليدوية لأي طالب في معهده، ولا يحرّر الكتالوج.
            'badges.award',
            // م.12.1: يسجّل حضورَ الدروس الجماعية ويطبع بطاقاتِ الطلاب، ولا يدير الدروس.
            'lessons.attendance', 'student_cards.print',
        ],
        'teacher' => [
            'circles.view', 'students.view', 'attendance.view', 'attendance.take',
            'progress.view', 'progress.manage', 'evaluations.view', 'evaluations.manage',
            'excuses.review', 'reports.view', 'announcements.view',
            // م.10.1: لطلاب حلقاته وحدها وبما أذن به المعهد للأستاذ (AwardStudentBadge).
            'badges.award',
            'sync.pull', 'sync.push',
        ],
        // 🔄 م.7.1: **نُزعت `reports.view`** — كان يحملها منذ م.1 فيصل نظرياً إلى
        // شاشتَي التقارير والإحصائيات في **لوحة الويب** (وهي محروسة بها)، وفيهما
        // أرقامُ المعهد كلِّه لا أرقامُ ابنه. والـAPI لا يقرأ هذه الصلاحية إطلاقاً
        // فلا يفقد تطبيقُ ولي الأمر شيئاً: تقريرُه الدوري يُبنى من `/guardian/*`.
        //
        // 🔄 1.3.0 — **ونُزعت `sync.pull`** من وليّ الأمر والطالب. كانت باقيةً وإن لم يستدعِها
        // تطبيقُهما (القرار 0.1 في PHASE-7-STAGES.MD)، و`sync/pull` يبثّ سجلَّ المعهد كلِّه: أسماءَ الطلاب
        // وأولياءَ أمورهم وهواتفَهم وحضورَهم — فكان توكنُ أبٍ يسحبه بطلبٍ يكتبه بيده. ونقاطُهما
        // (`/guardian/*` و`/student/*`) تقرأ ما يخصّهما وحده (SyncAccessByRoleTest).
        'guardian' => [
            'students.view', 'attendance.view', 'progress.view', 'evaluations.view',
            'excuses.submit', 'announcements.view',
        ],
        'student' => [
            'attendance.view', 'progress.view', 'evaluations.view', 'announcements.view',
        ],
    ];

    /**
     * ما يُنزَع من الأدوار الشاملة — وهو وحده ما يميّز الثلاثة بعضها من بعض.
     *
     * المبرمج يملك كل شيء. المشرف الأعلى مثله عدا أدوات النظام التقنية. ومشرف المعاهد
     * مثله في المعاهد المسندة إليه وحدها: يقارن بينها في «لوحة المعاهد» ولا ينشئ معهداً.
     * ومدير المعهد مثلهم داخل معهده وحده: لا ينشئ معهداً ولا يقارن بين المعاهد.
     *
     * @var array<string, array<int, string>>
     */
    private const WITHHELD = [
        'super_admin' => ['system.debug'],
        'region_supervisor' => ['system.debug', 'institutes.manage'],
        'admin' => ['system.debug', 'institutes.manage', 'institutes.overview'],
    ];

    public function run(): void
    {
        $registrar = App::make(PermissionRegistrar::class);

        /** الأدوار عامة عبر كل المعاهد؛ الإسناد وحده هو المرتبط بمعهد بعينه */
        $registrar->setPermissionsTeamId(null);
        $registrar->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (self::ROLES as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, 'web');

            $role->syncPermissions($this->permissionsOf($roleName, $permissions));
        }
    }

    /**
     * @param  array<int, string>  $permissions
     * @return array<int, string>
     */
    private function permissionsOf(string $roleName, array $permissions): array
    {
        if ($permissions !== ['*']) {
            return $permissions;
        }

        return array_values(array_diff(self::PERMISSIONS, self::WITHHELD[$roleName] ?? []));
    }
}
