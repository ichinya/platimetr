<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Parsers\ParserRegistry;
use App\Parsers\ParserRunner;
use Illuminate\Http\RedirectResponse;

final class CheckParserGroupController extends Controller
{
    public function __invoke(string $service, ParserRegistry $registry, ParserRunner $runner): RedirectResponse
    {
        $parsers = $registry->byService()[$service] ?? [];
        abort_if($parsers === [], 404);

        $failed = 0;
        $busy = [];
        foreach ($parsers as $key => $parser) {
            $result = $runner->check($parser, 'admin');
            if ($result['status'] === 'busy') {
                $busy[$key] = $result['error'];

                continue;
            }
            if ($result['status'] === 'failed' || ($result['sync']['error'] ?? false)) {
                $failed++;
            }
        }

        return redirect()->route('moonshine.page', ['pageUri' => 'parsers'])
            ->withFragment('parsers-'.$service)
            ->with('parser_group', [$service => [
                'successful' => count($parsers) - $failed - count($busy),
                'failed' => $failed,
                'busy' => $busy,
            ]]);
    }
}
