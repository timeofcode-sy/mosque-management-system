<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * خريطةُ الموقع: صفحاتُ config/site.php بعناوينها الرسمية، ولا شيءَ من اللوحة.
 */
class SitemapTest extends TestCase
{
    public function test_the_sitemap_lists_every_public_page_by_its_canonical_url(): void
    {
        config(['app.url' => 'https://nuzuln.com']);

        $response = $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $xml = simplexml_load_string($response->getContent());
        $locations = collect(iterator_to_array($xml->url, false))->map(fn ($url) => (string) $url->loc)->all();

        $this->assertCount(count(config('site.pages')), $locations);
        $this->assertContains('https://nuzuln.com/', $locations);
        $this->assertContains('https://nuzuln.com/about', $locations);
        $this->assertContains('https://nuzuln.com/contact', $locations);
        $this->assertContains('https://nuzuln.com/register-mosque', $locations);
        $this->assertContains('https://nuzuln.com/developer', $locations);
        $this->assertContains('https://nuzuln.com/privacy', $locations);

        $response->assertDontSee('dashboard')->assertDontSee('login');

        foreach ($xml->url as $url) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $url->lastmod);
        }
    }
}
