<?php

namespace App\Actions;

use App\Models\Device;
use App\Models\SyncDevice;
use App\Models\User;
use App\Support\ApiScope;
use App\Support\InstituteDatabase;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;

/**
 * تسجيل جهاز عند أول تشغيل للتطبيق أو أول دخول: يفتح له مؤشّر مزامنة (sync_devices)،
 * وإن أرسل fcm_token يسجَّل أيضاً في devices لاستقبال الإشعارات الفورية (مؤجَّلة للمرحلة 7).
 */
class RegisterDevice
{
    /**
     * وصفُ الجهاز لإحصاءات المطوّر — كلُّه اختياري، فالنسخُ القديمة تسجّل بدونه.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function detailRules(): array
    {
        return [
            'app_build' => ['nullable', 'integer', 'min:0'],
            'device_type' => ['nullable', Rule::in(['phone', 'tablet', 'desktop'])],
            'manufacturer' => ['nullable', 'string', 'max:64'],
            'brand' => ['nullable', 'string', 'max:64'],
            'model' => ['nullable', 'string', 'max:96'],
            'os_version' => ['nullable', 'string', 'max:64'],
            'sdk_int' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'screen' => ['nullable', 'string', 'max:16'],
            'locale' => ['nullable', 'string', 'max:16'],
            'memory_mb' => ['nullable', 'integer', 'min:0'],
            'is_physical' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes  device_uuid وapp مطلوبان، والباقي اختياري
     */
    public function handle(User $user, array $attributes): SyncDevice
    {
        $syncDevice = $this->inInstituteFile($user)
            ? $this->recordSyncDevice($user, $attributes)
            // حسابٌ بلا معهدٍ أصلاً: مؤشّرُ المزامنة إحصاءٌ يُبنى مع أوّل سحبٍ في معهد، والتوكنُ يُحفظ مع ذلك.
            : new SyncDevice(['device_uuid' => $attributes['device_uuid'], 'last_pulled_seq' => 0]);

        if (! blank($attributes['fcm_token'] ?? null)) {
            $token = $user->currentAccessToken();

            Device::updateOrCreate(
                ['user_id' => $user->id, 'app' => $attributes['app'], 'fcm_token' => $attributes['fcm_token']],
                [
                    'platform' => $attributes['platform'] ?? null,
                    'last_seen_at' => now(),
                    // 🔄 1.3.0 — الخروجُ بهذا التوكن يحذف الإشعار (AuthController::logout).
                    'personal_access_token_id' => $token instanceof PersonalAccessToken ? $token->getKey() : null,
                ],
            );
        }

        return $syncDevice;
    }

    /**
     * ✅ 2026-11-30 — `sync_devices` في ملف المعهد في `per_institute`، والمسارُ خارج `institute.scope` (يُسجَّل الجهازُ
     * بعد الدخول مباشرةً): يُفتح هنا ملفُّ معهد صاحب الطلب كما يفتحه الوسيط. كان يُكتب في المركزية فيسقط لكل حساب،
     * ومعه توكنُ الإشعارات الذي يليه.
     */
    private function inInstituteFile(User $user): bool
    {
        if (! InstituteDatabase::isPerInstitute() || app(InstituteDatabase::class)->current() !== null) {
            return true;
        }

        try {
            ApiScope::for($user)->institute();
        } catch (RuntimeException) {
            return false;
        }

        return app(InstituteDatabase::class)->current() !== null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function recordSyncDevice(User $user, array $attributes): SyncDevice
    {
        return SyncDevice::updateOrCreate(
            ['device_uuid' => $attributes['device_uuid']],
            [
                'user_id' => $user->id,
                'app' => $attributes['app'],
                'platform' => $attributes['platform'] ?? null,
                'app_version' => $attributes['app_version'] ?? null,
                ...Arr::only($attributes, array_keys(self::detailRules())),
            ],
        );
    }
}
