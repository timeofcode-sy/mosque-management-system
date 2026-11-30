<?php

namespace Tests\Feature;

use App\Actions\AssignUserRole;
use App\Enums\PanelRole;
use App\Models\Institute;
use App\Models\Student;
use App\Models\User;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Tests\Concerns\UsesInstituteFiles;
use Tests\TestCase;

/**
 * ✅ 2026-11-30 — ذهابُ Livewire وإيابُه عبر HTTP كاملاً في `per_institute`: تُفتح الصفحة، ثم يُرسل طلبُ التحديث كما
 * يرسله المتصفّح (بطاقات الطلاب ← «إلغاء التحديد»). يمرّ طلبُ التحديث بوسائط اللوحة كلِّها، فيُفتح ملفُّ المعهد قبل أن
 * تُستعاد حالةُ المكوّن.
 */
class PerInstituteLivewireRoundTripTest extends TestCase
{
    use UsesInstituteFiles;

    private Institute $institute;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpInstituteFiles();
        $this->institute = $this->createInstituteWithFile('معهد النور');
    }

    protected function tearDown(): void
    {
        $this->tearDownInstituteFiles();

        parent::tearDown();
    }

    public function test_deselecting_student_cards_round_trips_through_the_update_endpoint(): void
    {
        $this->instituteDatabases()->run($this->institute, fn () => Student::factory()->count(3)->create(['institute_id' => $this->institute->id]));

        $director = User::factory()->create();
        $this->app->make(AssignUserRole::class)->system($director, PanelRole::Admin, $this->institute);

        $page = $this->actingAs($director)->get(route('student-cards.index'))->assertOk();

        preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
        $snapshot = collect($matches[1])
            ->map(fn (string $raw): string => html_entity_decode($raw, ENT_QUOTES))
            ->first(fn (string $json): bool => str_contains((string) (json_decode($json, true)['memo']['name'] ?? ''), 'students.cards'));
        $this->assertNotNull($snapshot, 'الصفحةُ تحمل حالةَ مكوّن البطاقات');
        $match = [1 => $snapshot];

        $response = $this->actingAs($director)
            ->withHeaders(['X-Livewire' => '1'])
            ->postJson(EndpointResolver::updatePath(), [
                '_token' => csrf_token(),
                'components' => [[
                    'snapshot' => $match[1],
                    'updates' => (object) [],
                    'calls' => [['path' => '', 'method' => 'selectNone', 'params' => []]],
                ]],
            ]);

        $this->assertSame(200, $response->baseResponse->getStatusCode(), mb_substr((string) ($response->exception?->getMessage() ?? $response->getContent()), 0, 300));
        $this->assertFalse($response->isRedirect(), 'لا تحويلَ لطلب التحديث');
    }
}
