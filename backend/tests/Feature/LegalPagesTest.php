<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * سياسة الخصوصية والشروط على الموقع: عامّتان بلا دخول (رابطُ الخصوصية يُعطى لمتجر Google Play)،
 * ونصُّهما من config/legal.php — نسخةِ `mousqe_ui/lib/src/about/legal.dart`.
 */
class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function documents(): array
    {
        return ['privacy' => ['privacy'], 'terms' => ['terms']];
    }

    #[DataProvider('documents')]
    public function test_the_document_is_public_and_shows_every_section(string $key): void
    {
        $document = config("legal.$key");

        $response = $this->get(route($key))
            ->assertOk()
            ->assertSee('data-test="legal-document"', false)
            ->assertSee($document['title'])
            ->assertSee(config('legal.updated'))
            ->assertSee('التواصل معنا')
            ->assertSee(config('developer.address'))
            ->assertSee('mailto:Contact@timeofcode.com', false)
            // العنصرُ النائب يُستبدل باسم المطوِّر فلا يظهر للقارئ.
            ->assertDontSee(':developer');

        foreach ($document['sections'] as $section) {
            $response->assertSee($section['heading']);

            foreach ([...$section['points'] ?? [], ...$section['paragraphs'] ?? []] as $line) {
                $response->assertSee(str_replace(':developer', config('developer.name'), $line));
            }
        }
    }

    public function test_the_privacy_policy_names_the_developer(): void
    {
        $this->get(route('privacy'))->assertSee('تطوّره وتملكه شركة '.config('developer.name'));
    }

    public function test_the_site_footer_links_both_documents(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('privacy'), false)
            ->assertSee(route('terms'), false);
    }

    public function test_the_panel_footer_links_both_documents(): void
    {
        $this->blade('<x-panel-footer />')
            ->assertSee(route('privacy'), false)
            ->assertSee(route('terms'), false);
    }

    public function test_the_login_page_links_both_documents(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee(route('privacy'), false)
            ->assertSee(route('terms'), false);
    }
}
