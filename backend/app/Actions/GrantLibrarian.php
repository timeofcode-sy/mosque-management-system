<?php

namespace App\Actions;

use App\Enums\PanelRole;
use App\Models\Institute;
use App\Models\User;
use App\Support\AccountAdministration;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\UnauthorizedException;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * «أمينُ المكتبة» — م.10.2: مديرُ المعهد يمنح مشرفاً بعينه إدارةَ المكتبة، أو يسحبها.
 *
 * صلاحيةٌ مباشرة (`library.manage`) **داخل فريق المعهد**: `model_has_permissions.institute_id`
 * يحصرها في معهدها، فأمينُ مكتبة عمر الفاروق لا يدير مكتبةَ النور. وهي أوّلُ صلاحيةٍ مباشرة في
 * النظام؛ وما سواها من أدوار. والمدير ومن فوقه يملكونها بأدوارهم، فلا معنى لمنحهم إياها.
 */
class GrantLibrarian
{
    public const PERMISSION = 'library.manage';

    public function handle(User $target, Institute $institute, User $actor, bool $grant): void
    {
        $registrar = App::make(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($institute->id);

        try {
            if (! $actor->can('users.manage') || ! $actor->can(self::PERMISSION)) {
                throw new UnauthorizedException('منحُ أمانة المكتبة لمديرِ المعهد.');
            }

            if (! AccountAdministration::canManage($actor, $target)) {
                throw new UnauthorizedException('لا تدير هذا الحساب.');
            }

            if (! $target->hasRole(PanelRole::Supervisor->value)) {
                throw new RuntimeException('أمانةُ المكتبة تُمنح للمشرف.');
            }

            $grant ? $target->givePermissionTo(self::PERMISSION) : $target->revokePermissionTo(self::PERMISSION);
            $registrar->forgetCachedPermissions();
            $target->unsetRelation('permissions');
        } finally {
            $registrar->setPermissionsTeamId($previous);
        }
    }

    /**
     * أهو أمينُ مكتبةٍ في المعهد؟ — للصفّ في شاشة المستخدمين.
     */
    public static function holds(User $user, Institute $institute): bool
    {
        return $user->permissions()
            ->where('name', self::PERMISSION)
            ->wherePivot(config('permission.column_names.team_foreign_key', 'institute_id'), $institute->id)
            ->exists();
    }
}
