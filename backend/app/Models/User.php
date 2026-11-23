<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\CurriculumType;
use App\Enums\PanelRole;
use App\Support\InstituteDatabase;
use App\Support\PointsSettings;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['username', 'first_name', 'last_name', 'father_name', 'date_birth', 'place_birth', 'email', 'phone', 'password', 'is_active', 'manages_institutes'])]
#[Hidden(['password', 'generated_password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * مفتاح الفريق الذي تُسنَد تحته الأدوار العابرة للمعاهد.
     *
     * ليس معهداً — لا صفر في جدول institutes. واختير صفراً لا فراغاً لأن العمود
     * model_has_roles.institute_id جزءٌ من المفتاح الأساسي فلا يقبل NULL.
     */
    public const GLOBAL_TEAM_ID = 0;

    /**
     * أسماء الأدوار المسنَدة خارج كل معهد.
     *
     * @var array<int, string>
     */
    public const GLOBAL_ROLES = ['developer', 'super_admin'];

    /**
     * الحساب يولد مفتوحاً — والقيمة هنا لا في قاعدة البيانات وحدها، وإلا لقرأ
     * الوسيطُ is_active من نموذجٍ لم يُحدَّث بعد الإدراج فحسبه مقفلاً.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * ذاكرة الطلب الواحد: Gate::before يُستدعى مع كل فحص صلاحية، ولا يصحّ أن
     * يستعلم قاعدة البيانات في كل مرّة.
     *
     * @var array<int, string>|null
     */
    private ?array $globalRoles = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'date_birth' => DateOnly::class,
            'password' => 'hashed',
            'generated_password' => 'encrypted',
            'is_active' => 'boolean',
            'manages_institutes' => 'boolean',
        ];
    }

    /**
     * الاسم المعروض للمستخدم في الواجهات والتقارير.
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn (): string => trim("{$this->first_name} {$this->last_name}"));
    }

    /**
     * هل يسمّع هذا الحسابُ القسمَ في المعهد الحالي؟ القرآنُ للجميع، والحديثُ والمتون بصلاحيتهما:
     * بالدور للمشرف فما فوق، وبإذن البطاقة للأستاذ (AppServiceProvider::configureRecitationPermissions).
     */
    public function mayRecite(CurriculumType $type): bool
    {
        return match ($type) {
            CurriculumType::Quran => true,
            CurriculumType::Hadith, CurriculumType::Mutun => $this->can(Teacher::recitePermission($type)),
            CurriculumType::Custom => false,
        };
    }

    public function teacher(): HasOne
    {
        return $this->hasOne(Teacher::class);
    }

    public function guardian(): HasOne
    {
        return $this->hasOne(Guardian::class);
    }

    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    /**
     * أسماء أدوار المستخدم كلها عبر كل المعاهد.
     *
     * لا تُقرأ من علاقة spatie: تلك مقيّدة بالمعهد الحالي بحكم وضع الفرق، فتُخفي
     * أدواره في بقيّة المعاهد وأدوارَه العابرة معاً.
     *
     * @return array<int, string>
     */
    public function allRoleNames(): array
    {
        if (! $this->exists) {
            return [];
        }

        return $this->roleAssignmentQuery()
            ->pluck(config('permission.table_names.roles').'.name')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * أدوار المستخدم كقيم PanelRole — يُهمَل ما لا يقابله دورٌ معروف.
     *
     * @return array<int, PanelRole>
     */
    public function panelRoles(): array
    {
        return array_values(array_filter(array_map(
            fn (string $name): ?PanelRole => PanelRole::tryFrom($name),
            $this->allRoleNames(),
        )));
    }

    /**
     * هل يكتب الصفاتِ العامّة المشتركة بين المعاهد؟ المشرفُ الأعلى والمبرمجُ ومشرفُ المعاهد —
     * أمّا مديرُ المعهد فيكتب صفاتِ معهده وحدها.
     */
    public function managesGlobalTraits(): bool
    {
        return $this->hasGlobalRole()
            || in_array(PanelRole::RegionSupervisor->value, $this->allRoleNames(), true);
    }

    public function isAdministrative(): bool
    {
        foreach ($this->panelRoles() as $role) {
            if ($role->isAdministrative()) {
                return true;
            }
        }

        return false;
    }

    /**
     * هل يبدّل المستخدم كلمة مروره بنفسه؟
     *
     * المنعُ يقع على حاملي الأدوار المولَّدة (أستاذ، ولي أمر، طالب) لا غير: كلماتهم
     * مطبوعةٌ موزَّعة، ولو غيّرها صاحبُها لبطلت النسخة التي بيد المشرف من حيث لا
     * يدري. وتُدار من شاشة «بيانات الدخول» بدلاً من ذلك.
     */
    public function managesOwnPassword(): bool
    {
        foreach ($this->panelRoles() as $role) {
            if (! $role->isAdministrative()) {
                return false;
            }
        }

        return true;
    }

    /**
     * أسماء الأدوار العابرة للمعاهد المسنَدة لهذا المستخدم.
     *
     * استعلامٌ مباشر على model_has_roles لا عبر علاقة spatie: تلك مقيَّدة بالمعهد
     * الحالي بحكم وضع الفرق، وهذه الأدوار مسنَدة خارج كل معهد.
     *
     * @return array<int, string>
     */
    public function globalRoleNames(): array
    {
        if ($this->globalRoles !== null) {
            return $this->globalRoles;
        }

        if (! $this->exists) {
            return $this->globalRoles = [];
        }

        return $this->globalRoles = $this->roleAssignmentQuery()
            ->where(config('permission.table_names.model_has_roles').'.'.config('permission.column_names.team_foreign_key'), self::GLOBAL_TEAM_ID)
            ->pluck(config('permission.table_names.roles').'.name')
            ->all();
    }

    /**
     * هل يحمل المستخدم دوراً عابراً للمعاهد؟ عليها يقوم Gate::before.
     *
     * @param  array<int, string>|string  $roles
     */
    public function hasGlobalRole(array|string $roles = self::GLOBAL_ROLES): bool
    {
        return array_intersect((array) $roles, $this->globalRoleNames()) !== [];
    }

    /**
     * إسناد دور خارج نطاق كل معهد، ثم إعادة مفتاح الفريق كما كان حتى لا يتسرّب
     * النطاق العام إلى ما بعد الاستدعاء.
     */
    public function assignGlobalRole(string $role): void
    {
        $this->withGlobalTeam(fn () => $this->assignRole($role));
    }

    /**
     * سحب دور عابر للمعاهد.
     */
    public function removeGlobalRole(string $role): void
    {
        $this->withGlobalTeam(fn () => $this->removeRole($role));
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->first_name.' '.$this->last_name)
            ->explode(' ')
            ->take(2)
            ->map(fn ($word) => Str::substr($word, 0, 1))
            ->implode('');
    }

    /**
     * معاهد هذا المستخدم: معهدُ سجلّه المرتبط، ومعاهدُ أدواره المسنَدة.
     *
     * 🔄 م.6.1: كانت هذه المعرفة حبيسةَ PanelScope، فلم يعرف الـ API إلا أصحاب
     * السجلّات الثلاثة (أستاذ/ولي أمر/طالب) — وحسابُ مدير المعهد والمشرف بلا سجلّ
     * عمداً، فكان يُرفض بـ422. وهي ليست معرفةً «لوحية» أصلاً بل صفةٌ في المستخدم
     * نفسه، فموضعُها هنا ليقرأها السطحان معاً.
     *
     * ✅ م.11.1 — في التخطيط `per_institute` الأدوارُ وحدها: سجلُّ الأستاذ أو الطالب في ملف معهده، ولا
     * يُقرأ ملفٌّ قبل أن يُعرف أيُّه. والأدوارُ تكفي، فـ GenerateAccount يُسند دورَ صاحب السجلّ في معهده.
     *
     * @return array<int, int>
     */
    public function instituteIds(): array
    {
        if (InstituteDatabase::isPerInstitute()) {
            return $this->roleInstituteIds();
        }

        $ids = array_filter([
            $this->teacher?->institute_id,
            $this->guardian?->institute_id,
            $this->student?->institute_id,
            ...$this->roleInstituteIds(),
        ]);

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * ما يحقّ لهذا المستخدم توزيعُه من النقاط في اليوم — و`null` لمن لا حدَّ عليه.
     *
     * الحدُّ على الأستاذ وحده: من يملك معه تصحيحَ التفقّد (مشرفٌ يدرّس حلقة) إدارةٌ لا يُقيَّد.
     */
    public function dailyPointsLimit(Institute $institute): ?int
    {
        if (! $this->hasRole(PanelRole::Teacher->value) || $this->can('attendance.amend')) {
            return null;
        }

        return PointsSettings::for($institute)->teacherDailyLimit() ?: null;
    }

    /**
     * معهدُ المستخدم الأصلي — سجلُّه أولاً، ثم أوّلُ معهدٍ أُسند له فيه دور.
     *
     * ✅ م.11.1 — في `per_institute` أوّلُ معهدٍ له فيه دور، لما في instituteIds().
     */
    public function homeInstituteId(): ?int
    {
        if (InstituteDatabase::isPerInstitute()) {
            return $this->roleInstituteIds()[0] ?? null;
        }

        return $this->teacher?->institute_id
            ?? $this->guardian?->institute_id
            ?? $this->student?->institute_id
            ?? $this->roleInstituteIds()[0]
            ?? null;
    }

    /**
     * هل يعمل هذا المستخدم في هذا المعهد؟ حاملُ الدور العابر يعمل في كلّها.
     */
    public function canAccessInstitute(Institute $institute): bool
    {
        return $this->hasGlobalRole() || in_array($institute->id, $this->instituteIds(), true);
    }

    /**
     * معاهد الأدوار المسنَدة، عدا الإسناد العابر للمعاهد.
     *
     * استعلامٌ مباشر على model_has_roles لا عبر علاقة spatie: تلك مقيَّدة بالمعهد
     * الحالي بحكم وضع الفرق، فتُخفي أدوارَ المستخدم في بقيّة معاهده.
     *
     * @return array<int, int>
     */
    public function roleInstituteIds(): array
    {
        if (! $this->exists) {
            return [];
        }

        $teamKey = config('permission.column_names.team_foreign_key');

        return $this->roleAssignmentQuery()
            ->where(config('permission.table_names.model_has_roles').'.'.$teamKey, '!=', self::GLOBAL_TEAM_ID)
            ->orderBy(config('permission.table_names.model_has_roles').'.'.$teamKey)
            ->pluck(config('permission.table_names.model_has_roles').'.'.$teamKey)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * إسنادات أدوار هذا المستخدم في جدول الربط مباشرةً — غير مقيّدة بمعهد.
     */
    /**
     * 🔄 1.1.0 — إسناداتُ الأدوار كلّها: الدورُ ومعهدُه (`GLOBAL_TEAM_ID` للعابر). عليها تقوم AccountAdministration.
     *
     * @return array<int, array{role: string, institute_id: int}>
     */
    public function roleAssignments(): array
    {
        if (! $this->exists) {
            return [];
        }

        $teamKey = config('permission.table_names.model_has_roles').'.'.config('permission.column_names.team_foreign_key');

        return $this->roleAssignmentQuery()
            ->select([config('permission.table_names.roles').'.name as role', $teamKey.' as institute_id'])
            ->get()
            ->map(fn ($row): array => ['role' => (string) $row->role, 'institute_id' => (int) $row->institute_id])
            ->all();
    }

    private function roleAssignmentQuery(): Builder
    {
        $pivotTable = config('permission.table_names.model_has_roles');
        $rolesTable = config('permission.table_names.roles');

        return DB::table($pivotTable)
            ->join($rolesTable, "{$rolesTable}.id", '=', $pivotTable.'.'.(config('permission.column_names.role_pivot_key') ?: 'role_id'))
            ->where("{$pivotTable}.model_type", $this->getMorphClass())
            ->where($pivotTable.'.'.config('permission.column_names.model_morph_key'), $this->getKey());
    }

    private function withGlobalTeam(callable $callback): void
    {
        $registrar = App::make(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();

        $registrar->setPermissionsTeamId(self::GLOBAL_TEAM_ID);

        try {
            $callback();
        } finally {
            $registrar->setPermissionsTeamId($previous);
        }

        $this->globalRoles = null;
        $this->unsetRelation('roles');
    }
}
