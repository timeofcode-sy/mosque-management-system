<?php

namespace App\Support;

use App\Enums\PanelRole;
use App\Models\Institute;
use App\Models\User;
use Illuminate\Support\Facades\App;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * 🔄 1.1.0 — من يرى مَن في «المستخدمون والأدوار»، ومن يدير مَن — قاعدةٌ واحدة للّوحة والـAPI وبرنامج الإدارة:
 *
 * | الفاعل | يرى | يضيف ويعدّل ويحذف |
 * |---|---|---|
 * | مشرف | المشرفين ومديري المعهد، في معهده وحده | لا شيء |
 * | مدير معهد | المشرفين ومديري المعهد، في معهده وحده | المشرفين في معهده |
 * | مشرف معاهد | الحسابات الإدارية كلّها في معاهده عدا المبرمج | المشرفين والمديرين فيها — إن أذن له المبرمج ([managesInstitutes]) |
 * | المشرف الأعلى | الحسابات كلّها عدا المبرمج | ما دون رتبته |
 * | المبرمج | الحسابات كلّها | الحسابات كلّها — والحسابُ الأساسي (`dev1000`) لا يُحذف |
 *
 * والحسابُ الذي يحمل دوراً لا يديره الفاعل (أو في معهدٍ ليس له) يُرى ولا يُدار.
 */
final class AccountAdministration
{
    /**
     * الأدوار التي تظهر حساباتُها لهذا الفاعل.
     *
     * @return array<int, PanelRole>
     */
    public static function visibleRoles(User $actor): array
    {
        return match (self::topRole($actor)) {
            PanelRole::Developer => self::administrative(),
            PanelRole::SuperAdmin => array_values(array_filter(self::administrative(), fn (PanelRole $role) => $role !== PanelRole::Developer)),
            PanelRole::RegionSupervisor => [PanelRole::RegionSupervisor, PanelRole::Admin, PanelRole::Supervisor],
            PanelRole::Admin, PanelRole::Supervisor => [PanelRole::Admin, PanelRole::Supervisor],
            default => [],
        };
    }

    /**
     * المعاهدُ التي تُقرأ منها الحسابات: `null` للدور العابر (كلّها)، ومعاهدُ مشرف المعاهد، والمعهدُ العامل لمديره
     * ومشرفه.
     *
     * @return array<int, int>|null
     */
    public static function visibleInstitutes(User $actor, ?Institute $current): ?array
    {
        if ($actor->hasGlobalRole()) {
            return null;
        }

        if (self::topRole($actor) === PanelRole::RegionSupervisor) {
            return $actor->instituteIds();
        }

        return $current === null ? [] : [$current->id];
    }

    /**
     * الأدوار التي يُنشئ هذا الفاعل حساباتها ويُسندها ويسحبها.
     *
     * @return array<int, PanelRole>
     */
    public static function manageableRoles(User $actor): array
    {
        return match (self::topRole($actor)) {
            PanelRole::Developer => self::administrative(),
            PanelRole::SuperAdmin => [PanelRole::RegionSupervisor, PanelRole::Admin, PanelRole::Supervisor],
            PanelRole::RegionSupervisor => $actor->manages_institutes === false ? [] : [PanelRole::Admin, PanelRole::Supervisor],
            PanelRole::Admin => [PanelRole::Supervisor],
            default => [],
        };
    }

    /**
     * هل يدير الفاعلُ هذا الحساب (تعديلٌ وإسنادٌ وسحبٌ وإقفالٌ وحذف)؟ كلُّ أدوار الحساب الإدارية مما يديره، وفي
     * معاهده — ونفسُه لا يديرها من هنا (يعدّل بياناته من «الملف الشخصي»).
     */
    public static function canManage(User $actor, User $target): bool
    {
        if ($actor->is($target)) {
            return false;
        }

        $manageable = self::manageableRoles($actor);

        if ($manageable === []) {
            return false;
        }

        $institutes = self::manageableInstitutes($actor);

        foreach (self::assignmentsOf($target) as [$role, $instituteId]) {
            if (! $role->isAdministrative()) {
                continue;
            }

            if (! in_array($role, $manageable, true)) {
                return false;
            }

            if ($institutes !== null && ! $role->isGlobal() && ! in_array($instituteId, $institutes, true)) {
                return false;
            }
        }

        return true;
    }

    public static function canDelete(User $actor, User $target): bool
    {
        return ! self::isPrimary($target) && self::canManage($actor, $target);
    }

    public static function assertManages(User $actor, User $target): void
    {
        if (! self::canManage($actor, $target)) {
            throw new RuntimeException('لا تملك إدارة هذا الحساب.');
        }
    }

    /**
     * الحسابُ الأساسيّ للمبرمج (`dev1000`) — لا يُحذف ولا يُنزع منه دورُه.
     */
    public static function isPrimary(User $user): bool
    {
        return $user->username !== null && $user->username === config('nuzuln.primary_developer', 'dev1000');
    }

    /**
     * أعلى أدوار الحساب الإدارية عبر المعاهد كلّها.
     */
    public static function topRole(User $user): ?PanelRole
    {
        $roles = array_filter(array_map(fn (string $name) => PanelRole::tryFrom($name), $user->allRoleNames()));

        usort($roles, fn (PanelRole $a, PanelRole $b) => $a->rank() <=> $b->rank());

        return $roles[0] ?? null;
    }

    /**
     * المعاهدُ التي يدير فيها الفاعلُ الحسابات: `null` للعابر، ومعاهدُ مشرف المعاهد، والمعهدُ العامل لغيرهما.
     *
     * @return array<int, int>|null
     */
    private static function manageableInstitutes(User $actor): ?array
    {
        if ($actor->hasGlobalRole()) {
            return null;
        }

        if (self::topRole($actor) === PanelRole::RegionSupervisor) {
            return $actor->instituteIds();
        }

        $team = App::make(PermissionRegistrar::class)->getPermissionsTeamId();

        return $team === null ? [] : [(int) $team];
    }

    /**
     * @return array<int, array{0: PanelRole, 1: int}>
     */
    private static function assignmentsOf(User $user): array
    {
        return collect($user->roleAssignments())
            ->map(fn (array $row): ?array => ($role = PanelRole::tryFrom($row['role'])) === null ? null : [$role, (int) $row['institute_id']])
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array<int, PanelRole>
     */
    private static function administrative(): array
    {
        return array_values(array_filter(PanelRole::cases(), fn (PanelRole $role) => $role->isAdministrative()));
    }
}
