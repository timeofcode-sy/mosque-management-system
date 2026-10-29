<?php

namespace App\Support;

/**
 * عناوينُ الموقع العام وبياناتُه المنظّمة (JSON-LD) لمحرّكات البحث.
 *
 * العنوانُ الرسمي يُبنى من `app.url` لا من الطلب: من وصل من www أو من عنوانٍ آخر يُحال إلى
 * الرسمي (CanonicalHost)، والرابطُ القانوني (canonical) وخريطةُ الموقع يشيران إليه وحده.
 */
final class PublicSite
{
    /** جذرُ الموقع الرسمي بلا شَرطةٍ أخيرة: https://nuzuln.com */
    public static function base(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /** الرابطُ الرسمي لمسارٍ مسمّى: https://nuzuln.com/about */
    public static function url(string $route): string
    {
        return self::base().route($route, [], false);
    }

    /** الرابطُ الرسمي للصفحة الحالية بلا معاملات استعلام. */
    public static function canonical(): string
    {
        $path = trim(request()->path(), '/');

        return self::base().'/'.$path;
    }

    public static function absolute(string $path): string
    {
        return str_starts_with($path, 'http') ? $path : self::base().'/'.ltrim($path, '/');
    }

    /**
     * المطوِّر والمالك: Time of Code، بروابطه العامة من config/developer.php.
     *
     * @return array<string, mixed>
     */
    public static function organization(): array
    {
        $contacts = collect(config('developer.contacts'))->keyBy('label');

        return [
            '@type' => 'Organization',
            '@id' => self::base().'/#developer',
            'name' => config('developer.name'),
            'alternateName' => config('developer.arabic_name'),
            'url' => $contacts['الموقع']['url'] ?? self::base(),
            'logo' => self::absolute(config('developer.logo')),
            'description' => config('developer.about'),
            'address' => [
                '@type' => 'PostalAddress',
                'addressLocality' => 'دمشق',
                'addressCountry' => 'SY',
            ],
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'contactType' => 'customer support',
                'telephone' => '+'.preg_replace('/\D/', '', $contacts['الهاتف']['url'] ?? ''),
                'email' => $contacts['البريد']['value'] ?? null,
                'availableLanguage' => ['ar'],
            ],
            'sameAs' => collect(config('developer.contacts'))
                ->pluck('url')
                ->filter(fn (string $url) => str_starts_with($url, 'https://'))
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function website(): array
    {
        return [
            '@type' => 'WebSite',
            '@id' => self::base().'/#website',
            'url' => self::base().'/',
            'name' => config('site.name'),
            'description' => config('site.tagline'),
            'inLanguage' => 'ar',
            'publisher' => ['@id' => self::base().'/#developer'],
        ];
    }

    /**
     * النظامُ نفسُه بواجهاته: تطبيقُ الهاتف وبرنامجُ الإدارة ولوحةُ التحكم.
     *
     * @return array<string, mixed>
     */
    public static function softwareApplication(): array
    {
        return [
            '@type' => 'SoftwareApplication',
            '@id' => self::base().'/#app',
            'name' => config('site.name'),
            'alternateName' => 'Nuzuln',
            'url' => self::base().'/',
            'image' => self::absolute(config('site.og_image')),
            'description' => 'نظامٌ لإدارة حلقات تحفيظ القرآن الكريم في المساجد والمعاهد: التفقّد والتسميع والنقاط والتقارير، على الهاتف والحاسوب، حتى دون اتصال.',
            'applicationCategory' => 'EducationalApplication',
            'operatingSystem' => 'Android, Windows, Web',
            'inLanguage' => 'ar',
            'featureList' => [
                'تفقّد الحضور بنقرة لكل طالب',
                'تسجيل التسميع والمراجعة بتقديراتها',
                'نقاط وترتيب للطلاب والحلقات',
                'العمل دون اتصال والمزامنة التلقائية',
                'متابعة وليّ الأمر وتقديم أعذار الغياب',
                'تقارير وإحصائيات تُطبع أو تُحفظ PDF',
            ],
            'publisher' => ['@id' => self::base().'/#developer'],
        ];
    }

    /**
     * @param  array<int, array{question: string, answer: string}>  $faqs
     * @return array<string, mixed>
     */
    public static function faqPage(array $faqs): array
    {
        return [
            '@type' => 'FAQPage',
            '@id' => self::canonical().'#faq',
            'mainEntity' => collect($faqs)->map(fn (array $faq) => [
                '@type' => 'Question',
                'name' => $faq['question'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['answer']],
            ])->values()->all(),
        ];
    }

    /**
     * مسارُ الصفحة من الرئيسية: [نصّ => اسمُ المسار]، والأخيرُ الصفحةُ نفسها.
     *
     * @param  array<string, string>  $trail
     * @return array<string, mixed>
     */
    public static function breadcrumbs(array $trail): array
    {
        $items = ['الرئيسية' => 'home', ...$trail];

        return [
            '@type' => 'BreadcrumbList',
            '@id' => self::canonical().'#breadcrumb',
            'itemListElement' => collect($items)->keys()->map(fn (string $label, int $index) => [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $label,
                'item' => self::url($items[$label]),
            ])->all(),
        ];
    }

    /**
     * رسمُ الصفحة كاملاً: الموقعُ ومالكُه والصفحةُ، ثم ما تضيفه الصفحة (أسئلة، تطبيق…).
     *
     * @param  array<string, string>  $breadcrumbs
     * @param  array<int, array<string, mixed>>  $extra
     * @return array<string, mixed>
     */
    public static function graph(string $title, ?string $description, string $pageType, array $breadcrumbs, array $extra): array
    {
        $page = [
            '@type' => $pageType,
            '@id' => self::canonical().'#webpage',
            'url' => self::canonical(),
            'name' => $title,
            'description' => $description,
            'inLanguage' => 'ar',
            'isPartOf' => ['@id' => self::base().'/#website'],
            'primaryImageOfPage' => self::absolute(config('site.og_image')),
        ];

        $nodes = [self::organization(), self::website(), $page];

        if ($breadcrumbs !== []) {
            $page['breadcrumb'] = ['@id' => self::canonical().'#breadcrumb'];
            $nodes[2] = $page;
            $nodes[] = self::breadcrumbs($breadcrumbs);
        }

        return ['@context' => 'https://schema.org', '@graph' => [...$nodes, ...$extra]];
    }
}
