<?php

namespace App\Support;

use App\Models\Institute;
use App\Models\User;
use Spatie\Permission\PermissionRegistrar;

/**
 * ✅ م.11.5c — ميزاتُ المعهد: الميزةُ المطفأة تحجب صلاحياتها عن أهل المعهد العامل.
 *
 * الحجبُ في Gate::before قبل Spatie (AppServiceProvider::configureInstituteFeatures)، فيسري على كل فحصٍ دون لمس
 * شاشة: وسيطُ `permission:` على الطرق، و`@can` في الشريط الجانبي، وقائمةُ `permissions` التي يبني بها التطبيقُ
 * واجهتَه (ApiScope::permissions). والفريقُ (الدورُ العابر) لا يُحجب عنه شيء: يدير المعهدَ ليرى ما أُطفئ.
 *
 * الخريطةُ في `config/nuzuln.php` ← `tenancy.features`، وحالةُ كل معهد في `institutes.features`
 * (`{"library": false}`) — والغائبُ مفعّل، فلا يتغيّر معهدٌ قائمٌ بلا قرار.
 *
 * نسخةٌ لكل طلب (scoped): تحفظ ما حُجب في المعهد العامل فلا يُقرأ المعهدُ مع كل فحص صلاحية.
 */
class InstituteFeatures
{
    /** @var array<int, list<string>> */
    private array $withheld = [];

    /**
     * @return array<string, array{label: string, permissions: list<string>}>
     */
    public static function catalog(): array
    {
        return (array) config('nuzuln.tenancy.features', []);
    }

    public static function enabled(Institute $institute, string $feature): bool
    {
        return (($institute->features ?? [])[$feature] ?? true) !== false;
    }

    /**
     * صلاحياتُ الميزات المطفأة في هذا المعهد.
     *
     * @return list<string>
     */
    public static function withheldBy(Institute $institute): array
    {
        $withheld = [];

        foreach (self::catalog() as $feature => $definition) {
            if (! self::enabled($institute, $feature)) {
                array_push($withheld, ...$definition['permissions']);
            }
        }

        return array_values(array_unique($withheld));
    }

    /**
     * رأيُ الميزات في فحص صلاحية: false تمنع، و null «لا رأي» فيتابع الفحصُ طريقه.
     */
    public function gate(User $user, string $ability): ?bool
    {
        $instituteId = app(PermissionRegistrar::class)->getPermissionsTeamId();

        if ($instituteId === null || (int) $instituteId === User::GLOBAL_TEAM_ID) {
            return null;
        }

        if (! in_array($ability, $this->withheldIn((int) $instituteId), true) || $user->hasGlobalRole()) {
            return null;
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function withheldIn(int $instituteId): array
    {
        if (! array_key_exists($instituteId, $this->withheld)) {
            $institute = Institute::query()->find($instituteId);
            $this->withheld[$instituteId] = $institute === null ? [] : self::withheldBy($institute);
        }

        return $this->withheld[$instituteId];
    }
}
