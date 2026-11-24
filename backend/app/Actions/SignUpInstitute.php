<?php

namespace App\Actions;

use App\Enums\PanelRole;
use App\Enums\RegistrationStatus;
use App\Models\Institute;
use App\Models\MosqueRegistration;
use App\Models\User;
use App\Support\InstituteDatabase;
use App\Support\SyncRecorder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * ✅ م.11.6 — «أنشئ معهدك»: مديرُ المعهد ينشئ معهدَه وحسابَه بنفسه، بلا رجوعٍ إلى الإدارة (قرارُ المالك: SaaS).
 *
 * بالترتيب: المعهدُ ودورتُه الأولى وملفُّه (CreateInstitute)، ثم في معاملةٍ واحدة: حسابُ المدير بالاسم وكلمة المرور
 * اللذين اختارهما، ودورُه «مدير معهد»، وبطاقةُ المعهد في SaaS (المصدرُ والمؤسِّسُ والمكانُ والحدودُ الافتراضية)، وسجلٌّ
 * في «طلبات التسجيل» مربوطٌ بالمعهد — فيرى الفريقُ المعاهدَ الجديدة ويرحّب بأصحابها.
 *
 * والمعهدُ لا ينشأ إلا كاملاً: إن فشل ما بعده مُحي المعهدُ وملفُّه، فلا يبقى معهدٌ بلا مدير يملأ القائمة.
 */
class SignUpInstitute
{
    public function __construct(
        private readonly CreateInstitute $createInstitute,
        private readonly AssignUserRole $assignRole,
        private readonly InstituteDatabase $databases,
        private readonly SyncRecorder $recorder,
    ) {}

    /**
     * @param  array{institute_name: string, manager_first_name: string, manager_last_name: string, phone: string, governorate: string, area: string, audience: string, username: string, password: string}  $data
     * @return array{institute: Institute, user: User}
     */
    public function handle(array $data, ?string $ip = null): array
    {
        $institute = $this->createInstitute->handle(['name' => trim($data['institute_name']), 'is_active' => true]);

        try {
            $user = DB::transaction(fn (): User => $this->complete($institute, $data, $ip));
        } catch (Throwable $exception) {
            $this->databases->forget($institute);
            $this->recorder->without(fn () => $institute->forceDelete());

            throw $exception;
        }

        return ['institute' => $institute->refresh(), 'user' => $user];
    }

    /**
     * @param  array<string, string>  $data
     */
    private function complete(Institute $institute, array $data, ?string $ip): User
    {
        $user = User::create([
            'first_name' => trim($data['manager_first_name']),
            'last_name' => trim($data['manager_last_name']),
            'username' => $data['username'],
            'password' => $data['password'],
            // الرقمُ فريدٌ في users، ومديرٌ رقمُه لأستاذٍ في معهدٍ آخر شائع: يبقى في سجلّ التسجيل ويُخلى من الحساب.
            'phone' => User::query()->where('phone', $data['phone'])->exists() ? null : $data['phone'],
            'is_active' => true,
        ]);

        $this->assignRole->system($user, PanelRole::Admin, $institute);

        // أعمدةُ الفريق مخفيّةٌ عن الأجهزة (Institute::$hidden)، فلا معنى لصفٍّ في تيّار المعهد من أجلها.
        $this->recorder->without(fn () => $institute->forceFill([
            'source' => 'self_signup',
            'owner_user_id' => $user->id,
            'governorate' => $data['governorate'],
            'area' => trim($data['area']),
            'audience' => $data['audience'],
            'limits' => config('nuzuln.tenancy.limits.defaults'),
            'signed_up_at' => now(),
            'last_activity_at' => now(),
            'signup_ip' => $ip,
        ])->save());

        MosqueRegistration::create([
            'mosque_name' => $institute->name,
            'manager_name' => $user->first_name.' '.$user->last_name,
            'whatsapp' => $data['phone'],
            'governorate' => $data['governorate'],
            'area' => trim($data['area']),
            'audience' => $data['audience'],
            'status' => RegistrationStatus::Accepted,
            'ip_address' => $ip,
            'institute_id' => $institute->id,
            'possible_duplicate' => $this->looksLikeADuplicate($institute, $data),
        ]);

        return $user;
    }

    /**
     * علامةٌ لا منع: الرقمُ نفسُه سبق، أو المسجدُ نفسُه في المنطقة نفسها — يراها الفريقُ في «المعاهد الجديدة».
     *
     * @param  array<string, string>  $data
     */
    private function looksLikeADuplicate(Institute $institute, array $data): bool
    {
        return MosqueRegistration::query()
            ->where(fn ($query) => $query
                ->where('whatsapp', $data['phone'])
                ->orWhere(fn ($same) => $same->where('mosque_name', $institute->name)->where('area', trim($data['area']))))
            ->exists();
    }
}
