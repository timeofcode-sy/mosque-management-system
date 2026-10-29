<?php

namespace App\Http\Controllers;

use App\Support\PublicSite;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View;

/**
 * خريطةُ الموقع (/sitemap.xml) لمحرّكات البحث: صفحاتُ config/site.php بعناوينها الرسمية، وتاريخُ
 * آخر تعديلٍ لكلٍّ منها من قالبها. ولا شيءَ من اللوحة.
 */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $pages = collect(config('site.pages'))->map(fn (array $page, string $route) => [
            'loc' => PublicSite::url($route),
            'lastmod' => date('Y-m-d', (int) filemtime(View::getFinder()->find($page['view']))),
            'changefreq' => $page['changefreq'],
            'priority' => $page['priority'],
        ]);

        return response()
            ->view('sitemap', ['pages' => $pages], 200)
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
