<?php

namespace App\Queries;

use App\Enums\PanelRole;
use App\Models\Institute;
use App\Models\User;
use App\Support\ArabicSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * مستخدمو اللوحة وأدوارهم عبر المعاهد.
 *
 * الأدوار لا تُقرأ من علاقة spatie ($user->roles): تلك مقيّدة بالمعهد الحالي بحكم
 * وضع الفرق، فتُظهر بعض أدوار المستخدم وتُخفي بقيّتها — وهذه شاشةٌ غرضها بالضبط
 * رؤية إسناداته كلها ومعهدَ كلٍّ منها. لذلك تُجلب بضمّة واحدة من model_has_roles
 * لكل الصفحة، لا استعلاماً لكل صفّ.
 *
 * 🔄 1.1.0: والقائمةُ لمن يحمل دوراً إدارياً (المبرمج حتى المشرف) وحده. حساباتُ الأساتذة وأولياء الأمور
 * والطلاب تُدار مع سجلّاتها ومن «بيانات الدخول»، وكانت تملأ الشاشةَ بالمئات.
 */
class UserAdminQuery
{
    /**
     * 🔄 1.1.0 — [$visible] الأدوارُ التي يراها الفاعل (AccountAdministration::visibleRoles)، والحسابُ يظهر بإسنادٍ
     * واحدٍ يجمع الدورَ المرئيَّ والمعهدَ المرئيّ — فلا يظهر مديرُ معهدٍ آخر لأنه مشرفٌ في هذا.
     *
     * @param  int|array<int, int>|null  $institutes  معهدٌ واحد، أو معاهدُ صاحب اللوحة، أو كلُّها (null)
     * @param  array<int, string>|null  $visible  أسماءُ الأدوار المرئية؛ `null` الإداريةُ كلُّها
     * @return LengthAwarePaginator<int, User>
     */
    public function list(string $search = '', string $role = '', int|array|null $institutes = null, int $perPage = 20, ?array $visible = null): LengthAwarePaginator
    {
        $pivotTable = config('permission.table_names.model_has_roles');
        $rolesTable = config('permission.table_names.roles');
        $morphKey = config('permission.column_names.model_morph_key');
        $teamKey = config('permission.column_names.team_foreign_key');

        $matchesAssignment = fn ($query) => $query
            ->from($pivotTable)
            ->join($rolesTable, "{$rolesTable}.id", '=', $pivotTable.'.'.(config('permission.column_names.role_pivot_key') ?: 'role_id'))
            ->whereColumn($pivotTable.'.'.$morphKey, 'users.id')
            ->where("{$pivotTable}.model_type", (new User)->getMorphClass());

        $administrative = $visible ?? collect(PanelRole::cases())
            ->filter(fn (PanelRole $case): bool => $case->isAdministrative())
            ->map(fn (PanelRole $case): string => $case->value)
            ->values()
            ->all();

        $roles = $role === '' ? $administrative : array_values(array_intersect($administrative, [$role]));

        return User::query()
            ->with(['teacher:id,user_id,display_name', 'guardian:id,user_id,full_name', 'student:id,user_id,first_name,family_name'])
            ->whereExists(fn ($sub) => $matchesAssignment($sub)
                ->whereIn("{$rolesTable}.name", $roles)
                ->when($institutes !== null, fn ($inner) => $inner->whereIn($pivotTable.'.'.$teamKey, (array) $institutes)))
            ->tap(fn ($query) => ArabicSearch::constrain($query, $search, ['first_name', 'last_name', 'father_name', 'username', 'email']))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->paginate($perPage);
    }

    /**
     * إسنادات الأدوار لمجموعة مستخدمين: [معرّف المستخدم => [['role' => …, 'institute' => …], …]].
     *
     * @param  array<int, int>  $userIds
     * @return Collection<int, array<int, array{role: string, institute_id: int, institute: string|null, institute_uuid: string|null}>>
     */
    public function roleAssignments(array $userIds): Collection
    {
        if ($userIds === []) {
            return new Collection;
        }

        $pivotTable = config('permission.table_names.model_has_roles');
        $rolesTable = config('permission.table_names.roles');
        $teamKey = config('permission.column_names.team_foreign_key');

        $institutes = Institute::query()->pluck('name', 'id');
        $uuids = Institute::query()->pluck('uuid', 'id');

        return DB::table($pivotTable)
            ->join($rolesTable, "{$rolesTable}.id", '=', $pivotTable.'.'.(config('permission.column_names.role_pivot_key') ?: 'role_id'))
            ->where("{$pivotTable}.model_type", (new User)->getMorphClass())
            ->whereIn($pivotTable.'.'.config('permission.column_names.model_morph_key'), $userIds)
            ->select([
                $pivotTable.'.'.config('permission.column_names.model_morph_key').' as user_id',
                $pivotTable.'.'.$teamKey.' as institute_id',
                "{$rolesTable}.name as role",
            ])
            ->get()
            ->groupBy('user_id')
            ->map(fn (Collection $rows) => $rows->map(fn ($row): array => [
                'role' => (string) $row->role,
                'institute_id' => (int) $row->institute_id,
                'institute' => $institutes->get((int) $row->institute_id),
                'institute_uuid' => $uuids->get((int) $row->institute_id),
            ])->values()->all());
    }
}
