<?php

namespace Tests\Feature;

use App\Actions\AssignUserRole;
use App\Enums\PanelRole;
use App\Models\Guardian;
use App\Models\Institute;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesInstituteFiles;
use Tests\TestCase;

/**
 * ✅ م.11.2b — مسحُ كلِّ صفحةٍ ونقطةٍ بلا معاملاتٍ في المسار، في تخطيط `per_institute`: لا يسقط منها شيءٌ
 * بخطأ خادم. الغايةُ ما يقرأ جدولاً قبل أن يُحسم ملفُّ المعهد، أو يقرأ معهداً من ملف غيره — لا صحّةُ
 * محتوى كل صفحة، فتلك لها اختباراتُها في التخطيط `single`.
 */
class PerInstituteRouteSweepTest extends TestCase
{
    use UsesInstituteFiles;

    private Institute $institute;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpInstituteFiles();
        $this->institute = $this->createInstituteWithFile('معهد النور');
        $this->createInstituteWithFile('معهد الفرقان');
    }

    protected function tearDown(): void
    {
        $this->tearDownInstituteFiles();

        parent::tearDown();
    }

    public function test_every_panel_page_renders_for_an_institute_director(): void
    {
        $this->assertPanelPagesRender($this->account(PanelRole::Admin));
    }

    public function test_every_panel_page_renders_for_a_developer(): void
    {
        $developer = User::factory()->create();
        $developer->assignGlobalRole(PanelRole::Developer->value);

        $this->assertPanelPagesRender($developer);
    }

    /**
     * ✅ 2026-11-30 — الصفحاتُ العامة على المركزية وحدها: الرئيسيةُ سقطت بـ500 في الإنتاج بعد النقل لأن أرقامها كانت تعدّ
     * جداولَ المعاهد في المركزية، والمسحُ كان يمرّ على ما خلف الدخول وحده.
     */
    public function test_every_public_page_renders_for_a_visitor(): void
    {
        $this->instituteDatabases()->run($this->institute, fn () => Student::factory()->count(2)->create(['institute_id' => $this->institute->id]));

        $failures = [];

        foreach ($this->parameterlessGetRoutes(authenticated: false) as $uri) {
            $response = $this->get('/'.$uri);
            // صفحةٌ أو ملفٌّ يُنزَّل (تطبيقٌ أو خريطةُ موقع): الرمزُ من الاستجابة الأصلية في الحالين.
            $status = $response->baseResponse->getStatusCode();

            if ($status >= 500) {
                $failures[] = "{$uri} → {$status}: ".mb_substr((string) ($response->exception?->getMessage() ?? ''), 0, 200);
            }
        }

        $this->assertSame([], $failures);
    }

    public function test_every_api_endpoint_answers_for_an_institute_director(): void
    {
        $this->assertApiAnswers($this->account(PanelRole::Admin));
    }

    public function test_every_api_endpoint_answers_for_a_teacher(): void
    {
        $teacher = $this->instituteDatabases()->run($this->institute, fn (): Teacher => Teacher::factory()->create(['institute_id' => $this->institute->id]));

        $this->assertApiAnswers(User::query()->findOrFail($teacher->user_id));
    }

    public function test_every_api_endpoint_answers_for_a_guardian(): void
    {
        $guardian = $this->instituteDatabases()->run($this->institute, fn (): Guardian => Guardian::factory()->create(['institute_id' => $this->institute->id]));

        $this->assertApiAnswers(User::query()->findOrFail($guardian->user_id));
    }

    private function assertApiAnswers(User $user): void
    {
        Sanctum::actingAs($user, ['*']);

        $failures = [];

        foreach ($this->parameterlessGetRoutes('api/') as $uri) {
            $status = $this->getJson('/'.$uri)->status();

            if ($status >= 500) {
                $failures[] = "{$uri} → {$status}: ".mb_substr((string) ($this->getJson('/'.$uri)->exception?->getMessage() ?? ''), 0, 200);
            }
        }

        $this->assertSame([], $failures);
    }

    private function assertPanelPagesRender(User $user): void
    {
        $failures = [];

        foreach ($this->parameterlessGetRoutes() as $uri) {
            $response = $this->actingAs($user)->get('/'.$uri);

            if ($response->status() >= 500) {
                $failures[] = "{$uri} → {$response->status()}: ".mb_substr((string) ($response->exception?->getMessage() ?? ''), 0, 200);
            }
        }

        $this->assertSame([], $failures);
    }

    private function account(PanelRole $role): User
    {
        $user = User::factory()->create();
        $this->app->make(AssignUserRole::class)->system($user, $role, $this->institute);

        return $user;
    }

    /**
     * مساراتُ GET بلا معاملات، خلف الدخول — عدا ما يُنزِّل ملفّاً أو يخرج من الجلسة.
     *
     * @return list<string>
     */
    private function parameterlessGetRoutes(string $prefix = '', bool $authenticated = true): array
    {
        return collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => in_array('GET', $route->methods(), true))
            ->filter(fn (Route $route): bool => ! str_contains($route->uri(), '{'))
            ->filter(fn (Route $route): bool => $prefix === '' ? ! str_starts_with($route->uri(), 'api/') : str_starts_with($route->uri(), $prefix))
            ->filter(fn (Route $route): bool => $authenticated === collect($route->gatherMiddleware())->contains(fn ($middleware): bool => is_string($middleware) && str_starts_with($middleware, 'auth')))
            ->reject(fn (Route $route): bool => (bool) preg_match('#(csv|print|export|template|download|logout|livewire|sanctum|_boost|storage|^flux/)#', $route->uri()))
            ->map(fn (Route $route): string => $route->uri())
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}
