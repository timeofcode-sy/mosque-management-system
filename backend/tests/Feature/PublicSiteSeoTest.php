<?php

namespace Tests\Feature;

use App\Support\PublicSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * الموقع العام لمحرّكات البحث: كلُّ صفحةٍ في config/site.php تُفهرس بعنوانٍ ووصفٍ فريدين ورابطٍ قانوني
 * وبطاقةِ مشاركة وبياناتٍ منظّمة صالحة، والشريطُ العلوي صفحاتٌ لا أقسام. واللوحةُ والدخولُ خارج الفهرس.
 */
class PublicSiteSeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://nuzuln.com']);
    }

    /**
     * @return array<string, string>
     */
    private function pages(): array
    {
        return collect(config('site.pages'))->keys()->mapWithKeys(fn (string $route) => [$route => route($route)])->all();
    }

    private function meta(TestResponse $response, string $pattern): ?string
    {
        return preg_match($pattern, $response->getContent(), $match) ? html_entity_decode($match[1]) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function structuredData(TestResponse $response): array
    {
        preg_match('#<script type="application/ld\+json">(.+?)</script>#s', $response->getContent(), $match);

        $this->assertNotEmpty($match, 'لا بيانات منظّمة في الصفحة.');

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<int, string>
     */
    private function types(TestResponse $response): array
    {
        return collect($this->structuredData($response)['@graph'])->pluck('@type')->all();
    }

    public function test_every_public_page_is_indexable_with_one_heading_and_its_own_title_and_description(): void
    {
        $titles = [];
        $descriptions = [];

        foreach ($this->pages() as $route => $url) {
            $response = $this->get($url)->assertOk();
            $html = $response->getContent();

            $this->assertSame(1, substr_count($html, '<h1'), "{$route}: يُنتظر h1 واحد.");
            $this->assertStringNotContainsString('name="robots" content="noindex', $html, "{$route}: الصفحة العامة لا تحمل noindex.");

            $title = $this->meta($response, '#<title>(.+?)</title>#s');
            $description = $this->meta($response, '#<meta name="description" content="([^"]+)"#');

            $this->assertNotNull($title, "{$route}: بلا عنوان.");
            $this->assertStringNotContainsString("\n", $title, "{$route}: العنوان سطرٌ واحد.");
            $this->assertNotNull($description, "{$route}: بلا وصف.");

            $titles[$route] = $title;
            $descriptions[$route] = $description;
        }

        $this->assertSame(array_unique($titles), $titles, 'العناوين مكرّرة.');

        // الخصوصيةُ والشروطُ وحدهما بوصفين من config/legal.php؛ والبقيّةُ يجب ألّا يتكرّر وصفُها.
        $this->assertSame(array_unique($descriptions), $descriptions, 'الأوصاف مكرّرة.');
    }

    public function test_every_public_page_points_to_its_canonical_url_and_carries_a_share_card(): void
    {
        foreach ($this->pages() as $route => $url) {
            $response = $this->get($url)->assertOk();

            $this->assertSame(PublicSite::url($route), $this->meta($response, '#<link rel="canonical" href="([^"]+)"#'), "{$route}: الرابط القانوني.");
            $this->assertSame(PublicSite::url($route), $this->meta($response, '#<meta property="og:url" content="([^"]+)"#'));
            $this->assertSame('https://nuzuln.com/brand/og/nuzuln-og.png', $this->meta($response, '#<meta property="og:image" content="([^"]+)"#'));
            $this->assertSame('summary_large_image', $this->meta($response, '#<meta name="twitter:card" content="([^"]+)"#'));
            $this->assertSame('ar_SY', $this->meta($response, '#<meta property="og:locale" content="([^"]+)"#'));
        }

        $this->assertFileExists(public_path('brand/og/nuzuln-og.png'));
    }

    public function test_the_canonical_url_ignores_the_query_string(): void
    {
        $response = $this->get(route('about', ['utm_source' => 'whatsapp']))->assertOk();

        $this->assertSame('https://nuzuln.com/about', $this->meta($response, '#<link rel="canonical" href="([^"]+)"#'));
    }

    public function test_every_public_page_describes_the_site_and_its_owner_in_structured_data(): void
    {
        foreach ($this->pages() as $route => $url) {
            $graph = $this->structuredData($this->get($url));

            $this->assertSame('https://schema.org', $graph['@context']);

            $types = collect($graph['@graph'])->pluck('@type');
            $this->assertTrue($types->contains('Organization'), "{$route}: بلا Organization.");
            $this->assertTrue($types->contains('WebSite'), "{$route}: بلا WebSite.");

            if ($route !== 'home') {
                $this->assertTrue($types->contains('BreadcrumbList'), "{$route}: بلا مسار الصفحة.");
            }
        }
    }

    public function test_the_home_and_contact_pages_publish_their_questions_as_faq(): void
    {
        $this->assertContains('FAQPage', $this->types($this->get(route('home'))));
        $this->assertContains('SoftwareApplication', $this->types($this->get(route('home'))));
        $this->assertContains('FAQPage', $this->types($this->get(route('contact'))));
        $this->assertContains('ContactPage', $this->types($this->get(route('contact'))));
        $this->assertContains('AboutPage', $this->types($this->get(route('about'))));

        $faq = collect($this->structuredData($this->get(route('contact')))['@graph'])->firstWhere('@type', 'FAQPage');
        $this->assertCount(count(config('faq')), $faq['mainEntity']);

        $this->get(route('contact'))->assertSee(config('faq.0.question'))->assertSee(config('faq.0.answer'));
    }

    public function test_the_top_bar_links_to_the_five_pages_not_to_sections(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        preg_match('#<nav aria-label="صفحات الموقع" [^>]*data-test="site-nav">(.+?)</nav>#s', $html, $nav);
        $this->assertNotEmpty($nav);

        // ✅ م.11.6b — «أنشئ معهدك» في الشريط مكانَ «سجّل مسجدك»، وهذه في التذييل وفي صفحة التسجيل.
        foreach (['home', 'about', 'contact', 'signup', 'developer'] as $route) {
            $this->assertStringContainsString('href="'.route($route).'"', $nav[1]);
        }

        $this->assertStringNotContainsString('href="#', $nav[1]);
        $this->assertSame(5, substr_count($nav[1], '<a '));
    }

    public function test_the_current_page_is_marked_in_the_top_bar(): void
    {
        $html = $this->get(route('contact'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('contact'), '#').'" class="site-nav__link is-current"\s+aria-current="page"#', $html);
        $this->assertDoesNotMatchRegularExpression('#href="'.preg_quote(route('about'), '#').'" class="site-nav__link is-current"#', $html);
    }

    public function test_the_panel_and_sign_in_pages_are_kept_out_of_search(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_the_api_answers_with_a_noindex_header(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_every_image_on_a_public_page_has_alternative_text(): void
    {
        foreach ($this->pages() as $route => $url) {
            preg_match_all('#<img\s[^>]*>#', $this->get($url)->getContent(), $images);

            foreach ($images[0] as $image) {
                $this->assertMatchesRegularExpression('#\salt="[^"]+"#', $image, "{$route}: صورةٌ بلا نصٍّ بديل: {$image}");
            }
        }
    }

    public function test_the_home_page_does_not_repeat_a_link_text_or_a_bold_text(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();
        $body = substr($html, strpos($html, '<body'));

        // قائمةُ الجوال تُملأ من الشريط في site.js، فلا تحمل روابطَ في HTML.
        $this->assertMatchesRegularExpression('#<nav [^>]*data-menu-links></nav>#', $body);

        preg_match_all('#<a\s[^>]*>(.*?)</a>#s', $body, $links);
        $texts = collect($links[1])
            ->map(fn (string $inner) => trim(preg_replace('/\s+/u', ' ', strip_tags($inner))))
            ->filter()
            ->countBy()
            ->filter(fn (int $count) => $count > 1);

        $this->assertSame([], $texts->all(), 'نصوص روابط مكرّرة في الرئيسية.');

        preg_match_all('#<(b|strong)\b[^>]*>(.*?)</\1>#s', $body, $bold);
        $this->assertSame(count($bold[2]), count(array_unique($bold[2])), 'نصٌّ عريضٌ مكرّر في الرئيسية.');
    }

    public function test_the_words_of_the_home_heading_appear_in_its_text(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        preg_match('#<h1[^>]*>(.*?)</h1>#s', $html, $heading);
        $text = strip_tags(substr($html, strpos($html, '</h1>')));

        foreach (['تحتاجه', 'حلقتك', 'الحضور', 'الإجازة'] as $word) {
            $this->assertStringContainsString($word, strip_tags($heading[1]));
            $this->assertStringContainsString($word, $text, "«{$word}» من العنوان لا يرد في نصّ الصفحة.");
        }
    }

    public function test_the_indexnow_key_is_published_at_the_site_root(): void
    {
        $key = trim(file_get_contents(public_path('indexnow.txt')));

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $key);
    }

    public function test_robots_txt_allows_the_site_and_points_to_the_sitemap(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        $this->assertStringContainsString('Allow: /', $robots);
        $this->assertStringContainsString('Sitemap: https://nuzuln.com/sitemap.xml', $robots);
        $this->assertStringNotContainsString("Disallow: /\n", $robots);
    }
}
