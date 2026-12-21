<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Parsers\Merchants\BolotoStore;
use App\Parsers\ParserRegistry;
use App\Parsers\ParserRunner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class CheckParserController extends Controller
{
    public function __invoke(string $key, Request $request, ParserRegistry $registry, ParserRunner $runner): RedirectResponse
    {
        $parser = $registry->find($key);
        abort_if($parser === null, 404);

        $snapshot = $parser instanceof BolotoStore ? $request->input('buttons') : null;
        $result = $runner->check($parser, 'admin', is_string($snapshot) ? $snapshot : null);

        return redirect()->route('moonshine.page', ['pageUri' => 'parsers', 'history' => $key])
            ->with('parser_busy', $result['status'] === 'busy' ? $result['error'] : null);
    }
}
