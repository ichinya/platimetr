<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Seo\PublicPages;
use Ichinya\LaravelSitemap\SitemapUrls;
use Illuminate\Http\Response;

final class SitemapController extends Controller
{
    public function __invoke(PublicPages $pages): Response
    {
        $origin = rtrim(config()->string('app.url'), '/');
        $urls = new SitemapUrls;
        foreach (array_keys($pages->all()) as $path) {
            $urls->addUrl($origin.$path);
        }

        return response()->view('ichi-sitemap::sitemap', ['urls' => $urls->getList()], 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }
}
