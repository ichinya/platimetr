<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Seo\PageContent;
use App\Domains\Seo\PublicPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class UpdateSeoPageController extends Controller
{
    public function __invoke(Request $request, PublicPages $pages): RedirectResponse
    {
        abort_unless(PageContent::available(), 503);
        $allowed = array_keys($pages->all());
        /** @var array{path:string,title?:?string,description?:?string,heading?:?string,blocks?:array<int,array{heading?:?string,text?:?string}>,related?:list<string>} $values */
        $values = $request->validate([
            'path' => ['required', 'string', Rule::in($allowed)],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'heading' => ['nullable', 'string', 'max:255'],
            'blocks' => ['array', 'max:12'],
            'blocks.*' => ['array:heading,text'],
            'blocks.*.heading' => ['nullable', 'required_with:blocks.*.text', 'string', 'max:255'],
            'blocks.*.text' => ['nullable', 'required_with:blocks.*.heading', 'string', 'max:10000'],
            'related' => ['array', 'max:12'],
            'related.*' => ['string', 'distinct:strict', 'different:path', Rule::in($allowed)],
        ], [
            'required_with' => 'Заполните заголовок и текст раздела или очистите оба поля.',
            'related.*.in' => 'Связанная страница больше не опубликована.',
            'related.max' => 'Выберите до 12 связанных страниц.',
        ]);

        $blocks = array_values(array_filter($values['blocks'] ?? [], static fn (array $block): bool => isset($block['heading'], $block['text'])));
        $related = array_values($values['related'] ?? []);
        $fields = [
            'title' => $values['title'] ?? null,
            'description' => $values['description'] ?? null,
            'heading' => $values['heading'] ?? null,
        ];
        $response = redirect()->route('moonshine.page', ['pageUri' => 'seo-pages', 'path' => $values['path']])
            ->with('seo_saved', true);
        if ($blocks === [] && $related === [] && array_filter($fields, static fn (?string $value): bool => $value !== null) === []) {
            DB::table('seo_pages')->where('path', $values['path'])->delete();

            return $response;
        }

        DB::table('seo_pages')->upsert([['path' => $values['path']] + $fields + [
            'blocks' => json_encode($blocks, JSON_THROW_ON_ERROR),
            'related' => json_encode($related, JSON_THROW_ON_ERROR),
        ]], ['path']);

        return $response;
    }
}
