<?php

declare(strict_types=1);

namespace App\MoonShine\Pages;

use App\Domains\Seo\PageContent;
use App\Domains\Seo\PublicPages;
use Illuminate\Support\Facades\DB;
use MoonShine\Laravel\Pages\Page;
use MoonShine\UI\Components\FlexibleRender;

final class SeoPages extends Page
{
    public function getTitle(): string
    {
        return 'SEO страниц';
    }

    protected function components(): iterable
    {
        if (! PageContent::available()) {
            return [FlexibleRender::make('Для редактирования SEO примените миграцию seo_pages. Автоматические заголовки и описания уже работают.')];
        }

        $pages = app(PublicPages::class)->all();
        $path = request()->query('path', '/');
        abort_unless(is_string($path) && isset($pages[$path]), 404);

        return [
            FlexibleRender::make(view('moonshine.seo-pages', [
                'pages' => $pages,
                'path' => $path,
                'saved' => DB::table('seo_pages')->pluck('path')->flip(),
                'content' => PageContent::load([$path])[$path],
            ])),
        ];
    }
}
