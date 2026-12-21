<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Parsers\Contracts\CatalogParser;
use App\Parsers\ParserRegistry;
use App\Parsers\ParserRunner;
use Illuminate\Http\RedirectResponse;

final class SyncParserController extends Controller
{
    public function __invoke(string $key, ParserRegistry $registry, ParserRunner $runner): RedirectResponse
    {
        $parser = $registry->find($key);
        abort_unless($parser instanceof CatalogParser, 404);

        return redirect()->route('moonshine.page', ['pageUri' => 'parsers', 'history' => $key])
            ->with('catalog_sync', [$key => $runner->sync($parser)]);
    }
}
