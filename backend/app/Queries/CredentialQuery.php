<?php

namespace App\Queries;

use App\Actions\AssignUserRole;
use App\Enums\EnrollmentStatus;
use App\Enums\PanelRole;
use App\Models\Institute;
use App\Models\User;
use App\Support\ArabicSearch;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * بيانات دخول منتسبي معهد، جاهزةً للعرض والطباعة والتصدير.
 *
 * ثلاثة قيود تحكم ما يُرى: المعهد (من إسناد الدور فيه)، والرتبة (لا يرى أحدٌ بيانات
 * من يساويه أو يعلوه، فلا يطّلع مشرفٌ على كلمة مشرفٍ نظيره)، ووجودُ نسخة مقروءة من
 * كلمة المرور — فمن بدّل كلمته بنفسه لا تُعرض كلمتُه بل يُقال إنها مُغيَّرة.
 *
 * حاملُ دورٍ عابر للمعاهد مستثنى كلّه: هؤلاء لا تُطبع لهم بطاقات.
 */
class CredentialQuery
{
    /**
     * الأدوار التي تُطبع بطاقاتها.
     *
     * @return array<int, PanelRole>
     */
    public static function roles(): array
    {
        // 🔄 1.1.0: ومشرفُ المعاهد — صارت كلماتُ المرور كلُّها تُدار من هنا لا من «المستخدمين».
        return [PanelRole::Student, PanelRole::Guardian, PanelRole::Teacher, PanelRole::Supervisor, PanelRole::Admin, PanelRole::RegionSupervisor];
    }

    /**
     * @return Collection<int, array{id: int, name: string, role: string, username: ?string, password: ?string, is_active: bool, detail: ?string}>
     */
    public function rows(
        Institute $institute,
        User $viewer,
        string $role = '',
        string $search = '',
        ?int $courseCircleId = null,
    ): Collection {
        $query = $this->query($institute, $viewer, $role, $search, $courseCircleId);

        return $query === null ? new Collection : $query->get()->map(fn (User $user): array => $this->row($user))->values();
    }

    /**
     * صفحةٌ من الصفوف — يُقطّعها الاستعلامُ نفسه، فلا تُجلب حساباتُ المعهد كلُّها ولا تُفكّ كلماتُها
     * لعرض خمسةٍ وعشرين (1.1.0: كانت الشاشةُ تُبطئ بالمئات). والتصديرُ والطباعة يقرآن rows() كاملةً.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(
        Institute $institute,
        User $viewer,
        string $role = '',
        string $search = '',
        ?int $courseCircleId = null,
        int $perPage = 25,
        int $page = 1,
    ): LengthAwarePaginator {
        $query = $this->query($institute, $viewer, $role, $search, $courseCircleId);

        if ($query === null) {
            return new Paginator([], 0, $perPage, $page);
        }

        return $query->paginate($perPage, ['*'], 'page', $page)
            ->through(fn (User $user): array => $this->row($user));
    }

    /**
     * @return Builder<User>|null `null` حين لا يعلو الناظرُ أيَّ دورٍ مطلوب
     */
    private function query(Institute $institute, User $viewer, string $role, string $search, ?int $courseCircleId): ?Builder
    {
        $names = $this->visibleRoleNames($role, AssignUserRole::rankOf($viewer));

        if ($names === []) {
            return null;
        }

        return User::query()
            ->with([
                'teacher:id,user_id,display_name',
                'guardian:id,user_id,full_name',
                'student:id,user_id,first_name,father_name,family_name,registration_no',
            ])
            ->addSelect(['panel_role' => $this->assignmentQuery($institute, $names)->select($this->rolesTable().'.name')->limit(1)])
            ->whereNotNull('username')
            ->whereExists(fn ($query) => $this->assignmentQuery($institute, $names, $query))
            ->whereNotExists(fn ($query) => $this->assignmentQuery(null, User::GLOBAL_ROLES, $query))
            // البحثُ عربيٌّ متسامح («احمد» يجد «أحمد»): ArabicSearch.
            ->tap(fn ($query) => ArabicSearch::constrain($query, $search, ['first_name', 'last_name', 'father_name', 'username', 'phone']))
            ->when($courseCircleId !== null, fn ($query) => $query->whereHas(
                'student.enrollments',
                fn ($enrollment) => $enrollment->where('course_circle_id', $courseCircleId)->where('status', EnrollmentStatus::Active),
            ))
            ->orderBy('first_name')
            ->orderBy('last_name');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $this->displayName($user),
            'role' => PanelRole::labelOf((string) $user->panel_role),
            'username' => $user->username,
            'password' => $password = $this->readablePassword($user),
            // الأستاذ وولي الأمر والطالب لا يبدّلون كلماتهم بأنفسهم، فغياب النسخة المقروءة
            // عندهم يعني أن كلمةً لم تُصدَر بعد (حسابٌ وُلّد بلا كلمة) لا أن صاحبها غيّرها.
            'pending' => $password === null && in_array($user->panel_role, [
                PanelRole::Teacher->value, PanelRole::Guardian->value, PanelRole::Student->value,
            ], true),
            'is_active' => (bool) $user->is_active,
            'detail' => $this->detail($user),
        ];
    }

    /**
     * النسخةُ المقروءة من كلمة المرور، أو `null` إن تعذّر فكّها.
     *
     * العمودُ مشفَّر بـ APP_KEY. فإذا تبدّل المفتاح (نسخُ `.env.example` فوق `.env` ثم `key:generate`،
     * أو نقلُ قاعدةٍ إلى خادمٍ بمفتاحٍ آخر) صار فكُّ كل صفٍّ يرمي «The MAC is invalid» فتسقط الشاشةُ كلُّها
     * بخطأ 500. وكلمةٌ لا تُقرأ تُعامَل كالمُغيَّرة: تُعرض «مُغيَّرة» ويبقى للمشرف أن يعيّن لصاحبها كلمةً جديدة.
     */
    private function readablePassword(User $user): ?string
    {
        try {
            return $user->generated_password;
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * الأدوار المعروضة: المطلوبُ منها إن حُدّد، وكلُّها إن لم يُحدّد — ثم يُطرح منها
     * ما لا يعلوه الناظرُ رتبةً.
     *
     * @return array<int, string>
     */
    private function visibleRoleNames(string $role, int $viewerRank): array
    {
        return array_values(array_map(
            fn (PanelRole $case): string => $case->value,
            array_filter(
                self::roles(),
                fn (PanelRole $case): bool => $case->rank() > $viewerRank && ($role === '' || $case->value === $role),
            ),
        ));
    }

    /**
     * إسنادُ أيٍّ من هذه الأدوار داخل المعهد — أو خارج المعاهد كلها إن كان null.
     *
     * @param  array<int, string>  $names
     */
    private function assignmentQuery(?Institute $institute, array $names, $query = null)
    {
        $pivotTable = config('permission.table_names.model_has_roles');
        $rolesTable = $this->rolesTable();

        $query ??= DB::query();

        return $query->from($pivotTable)
            ->join($rolesTable, "{$rolesTable}.id", '=', $pivotTable.'.'.(config('permission.column_names.role_pivot_key') ?: 'role_id'))
            ->whereColumn($pivotTable.'.'.config('permission.column_names.model_morph_key'), 'users.id')
            ->where("{$pivotTable}.model_type", (new User)->getMorphClass())
            ->where($pivotTable.'.'.config('permission.column_names.team_foreign_key'), $institute?->id ?? User::GLOBAL_TEAM_ID)
            ->whereIn("{$rolesTable}.name", $names);
    }

    private function rolesTable(): string
    {
        return config('permission.table_names.roles');
    }

    /**
     * اسم السجلّ لا اسم الحساب: الحساب مشتقٌّ منه وقد قُسّم عند أول فراغ.
     */
    private function displayName(User $user): string
    {
        return match (true) {
            $user->student !== null => trim("{$user->student->first_name} {$user->student->father_name} {$user->student->family_name}"),
            $user->teacher !== null => $user->teacher->display_name,
            $user->guardian !== null => $user->guardian->full_name,
            default => $user->name,
        };
    }

    private function detail(User $user): ?string
    {
        return $user->student?->registration_no ?? $user->phone;
    }
}
