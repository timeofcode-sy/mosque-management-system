<?php

namespace Tests\Feature\Api;

use App\Models\Device;
use App\Models\SyncDevice;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

class DeviceRegistrationTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
    }

    public function test_registering_a_device_creates_a_sync_cursor(): void
    {
        $this->actingAsTeacher($this->institute);
        $deviceUuid = (string) Str::uuid7();

        $response = $this->postJson('/api/v1/devices/register', [
            'device_uuid' => $deviceUuid,
            'app' => 'teacher',
            'platform' => 'android',
            'app_version' => '1.0.0',
        ]);

        $response->assertCreated();
        $this->assertSame(1, SyncDevice::query()->where('device_uuid', $deviceUuid)->count());
        $this->assertSame(0, Device::query()->count());
    }

    /** 🔄 1.3.0 — `app` من قيم تطبيقاتنا لا نصٌّ حرّ، في التسجيل وفي السحب. */
    public function test_the_app_is_one_of_ours(): void
    {
        $this->actingAsTeacher($this->institute);

        $this->postJson('/api/v1/devices/register', ['device_uuid' => (string) Str::uuid7(), 'app' => 'anything'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('app');
        $this->getJson('/api/v1/sync/pull?since=0&app=anything')->assertUnprocessable();

        foreach (['teacher', 'admin_mobile', 'admin_desktop'] as $app) {
            $this->postJson('/api/v1/devices/register', ['device_uuid' => (string) Str::uuid7(), 'app' => $app])->assertCreated();
        }
    }

    /**
     * 🔄 1.3.0 — الخروجُ يوقف إشعاراتِ ذلك الجهاز: كان يُبطل التوكنَ وحده، فيبقى هاتفُ العائلة يتلقّى إشعاراتِ
     * أبٍ خرج منه. والإشعارُ مربوطٌ بتوكن الدخول الذي سجّله، فلا يمسّ الخروجُ جهازاً آخر للحساب نفسه.
     */
    public function test_signing_out_stops_the_notifications_of_that_device_only(): void
    {
        $guardian = $this->actingAsGuardian();
        $user = $guardian->user;
        $phone = $user->createToken('phone')->plainTextToken;
        $tablet = $user->createToken('tablet')->plainTextToken;
        $this->app['auth']->forgetGuards();

        foreach ([$phone => 'fcm-phone', $tablet => 'fcm-tablet'] as $token => $fcm) {
            $this->withToken($token)->postJson('/api/v1/devices/register', [
                'device_uuid' => (string) Str::uuid7(),
                'app' => 'guardian',
                'fcm_token' => $fcm,
            ])->assertCreated();
            $this->app['auth']->forgetGuards();
        }

        $this->withToken($phone)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertSame(['fcm-tablet'], Device::query()->pluck('fcm_token')->all());
    }

    public function test_registering_with_an_fcm_token_also_stores_a_push_device(): void
    {
        $this->actingAsTeacher($this->institute);

        $response = $this->postJson('/api/v1/devices/register', [
            'device_uuid' => (string) Str::uuid7(),
            'app' => 'teacher',
            'fcm_token' => 'fake-fcm-token',
        ]);

        $response->assertCreated();
        $this->assertSame(1, Device::query()->where('fcm_token', 'fake-fcm-token')->count());
    }

    public function test_registering_the_same_device_uuid_twice_updates_instead_of_duplicating(): void
    {
        $this->actingAsTeacher($this->institute);
        $deviceUuid = (string) Str::uuid7();

        $this->postJson('/api/v1/devices/register', ['device_uuid' => $deviceUuid, 'app' => 'teacher', 'app_version' => '1.0.0'])->assertCreated();
        $this->postJson('/api/v1/devices/register', ['device_uuid' => $deviceUuid, 'app' => 'teacher', 'app_version' => '1.1.0'])->assertCreated();

        $this->assertSame(1, SyncDevice::query()->where('device_uuid', $deviceUuid)->count());
        $this->assertSame('1.1.0', SyncDevice::query()->where('device_uuid', $deviceUuid)->sole()->app_version);
    }

    public function test_the_device_description_is_stored_for_the_developer_statistics(): void
    {
        $this->actingAsGuardian();
        $deviceUuid = (string) Str::uuid7();

        $this->postJson('/api/v1/devices/register', [
            'device_uuid' => $deviceUuid,
            'app' => 'guardian',
            'platform' => 'android',
            'app_version' => '1.0.0-beta.7',
            'app_build' => 7,
            'device_type' => 'phone',
            'manufacturer' => 'samsung',
            'model' => 'SM-A155F',
            'os_version' => 'Android 14',
            'sdk_int' => 34,
            'screen' => '384x854',
            'is_physical' => true,
        ])->assertCreated();

        $device = SyncDevice::query()->where('device_uuid', $deviceUuid)->sole();
        $this->assertSame('samsung', $device->manufacturer);
        $this->assertSame(34, $device->sdk_int);
        $this->assertSame(7, $device->app_build);
        $this->assertTrue($device->is_physical);

        // نوعٌ خارج الثلاثة يُرفض لا يُخزَّن.
        $this->postJson('/api/v1/devices/register', [
            'device_uuid' => $deviceUuid,
            'app' => 'guardian',
            'device_type' => 'toaster',
        ])->assertUnprocessable();
    }
}
