<?php

namespace Tests\Feature\Livewire;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * 🔄 1.3.0 — صلاحيةٌ نُزعت تسقط عن الصفحة المفتوحة أيضاً، لا عند إعادة تحميلها وحده.
 *
 * طلبُ التحديث (`/livewire/update`) لا يمرّ بوسطاء المسار؛ يعيد Livewire منها ما في قائمته «الدائمة»، ولم
 * يكن فيها وسيطُ Spatie (AppServiceProvider::configureLivewire).
 */
class RevokedPermissionTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
    }

    public function test_the_permission_middleware_runs_on_every_livewire_update(): void
    {
        $this->assertContains(PermissionMiddleware::class, Livewire::getPersistentMiddleware());
    }

    public function test_an_open_page_answers_while_its_permission_holds(): void
    {
        [, $update] = $this->openStatsAsSupervisor();

        $update()->assertOk();
    }

    public function test_an_open_page_stops_answering_once_its_permission_is_revoked(): void
    {
        [$supervisor, $update] = $this->openStatsAsSupervisor();

        App::make(PermissionRegistrar::class)->setPermissionsTeamId($this->institute->id);
        $supervisor->removeRole('supervisor');
        App::make(PermissionRegistrar::class)->forgetCachedPermissions();

        $update()->assertForbidden();
    }

    /**
     * يفتح «الإحصائيات» بحساب مشرف، ويعيد طلبَ تحديثٍ لأوّل مكوّنٍ فيها كما يرسله المتصفّح.
     *
     * طلبٌ واحد لكل اختبار: Livewire لا يعيد الوسطاءَ لمسارٍ طبّقها عليه في الطلب السابق، ولا يُفرّغ ذلك بين
     * طلبات الاختبار كما يُفرّغ بين طلبات المتصفّح.
     *
     * @return array{0: User, 1: \Closure(): TestResponse}
     */
    private function openStatsAsSupervisor(): array
    {
        $supervisor = User::factory()->create();
        $this->assignRole($supervisor, 'supervisor');
        $this->actingAs($supervisor);

        $html = $this->get(route('stats.index'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/wire:snapshot="([^"]+)"/', $html, $match));
        $snapshot = html_entity_decode($match[1], ENT_QUOTES);

        return [$supervisor, fn () => $this->withHeaders(['X-Livewire' => '1'])->postJson(Livewire::getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => []]],
        ])];
    }
}
