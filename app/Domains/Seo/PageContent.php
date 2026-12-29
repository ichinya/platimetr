<?php

declare(strict_types=1);

namespace App\Domains\Seo;

use App\Models\Faq;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final readonly class PageContent
{
    /**
     * @param  list<array{heading:string,text:string}>  $blocks
     * @param  array<string,string>  $related
     * @param  Collection<int,Faq>  $faqs
     */
    public function __construct(
        public ?string $title,
        public ?string $description,
        public ?string $heading,
        public array $blocks,
        public array $related,
        public Collection $faqs,
    ) {}

    public function hasSections(): bool
    {
        return $this->blocks !== [] || $this->related !== [] || $this->faqs->isNotEmpty();
    }

    /** PushHard activates the release before the manual migration creates this table. */
    public static function available(): bool
    {
        return Schema::hasTable('seo_pages');
    }

    /**
     * @param  list<string>  $paths
     * @return array<string,self>
     */
    public static function load(array $paths): array
    {
        $published = Faq::query()->where('is_published', true)->orderBy('sort_order')->orderBy('id');
        try {
            /** @var Collection<string,object{title:?string, description:?string, heading:?string, blocks:string, related:string}> $settings */
            $settings = DB::table('seo_pages')->whereIn('path', $paths)->get()->keyBy('path');
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '42S02' || self::available()) {
                throw $exception;
            }

            /** @var Collection<int,Faq> $empty */
            $empty = collect();
            $defaults = array_fill_keys($paths, new self(null, null, null, [], [], $empty));
            if (isset($defaults['/'])) {
                $defaults['/'] = new self(null, null, null, [], [], $published->get());
            }

            return $defaults;
        }

        $faqs = $published->whereIn('page_path', $paths)->get()->groupBy('page_path');
        $links = [];
        $requested = [];
        foreach ($settings as $path => $setting) {
            /** @var list<string> $urls */
            $urls = json_decode($setting->related, true, flags: JSON_THROW_ON_ERROR);
            $links[$path] = array_diff($urls, [$path]);
            $requested += array_flip($links[$path]);
        }
        $pages = $requested === [] ? [] : app(PublicPages::class)->all(array_keys($requested));

        $results = [];
        foreach ($paths as $path) {
            $row = $settings->get($path);
            $related = [];
            foreach ($links[$path] ?? [] as $url) {
                if (! isset($pages[$url])) {
                    continue;
                }
                $related[$url] = $pages[$url];
            }

            /** @var list<array{heading:string,text:string}> $blocks */
            $blocks = $row === null ? [] : json_decode($row->blocks, true, flags: JSON_THROW_ON_ERROR);
            /** @var Collection<int,Faq> $questions */
            $questions = $faqs->get($path, collect());
            $results[$path] = new self(
                $row?->title, $row?->description, $row?->heading,
                $blocks, $related, $questions,
            );
        }

        return $results;
    }
}
