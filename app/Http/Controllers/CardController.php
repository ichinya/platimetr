<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Cards\CardCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class CardController extends Controller
{
    private const array VERIFICATION = ['with' => true, 'without' => false];

    public function index(CardCatalog $catalog, Request $request): View
    {
        $verification = $this->verificationFilter($request);

        return view('cards.index', [
            'services' => $catalog->services($verification === null ? null : self::VERIFICATION[$verification]),
            'verification' => $verification,
        ]);
    }

    public function show(CardCatalog $catalog, Request $request, string $service): View
    {
        $verification = $this->verificationFilter($request);
        $services = $catalog->services($verification === null ? null : self::VERIFICATION[$verification]);
        $page = $services[$service] ?? ($verification !== null ? ($catalog->services()[$service] ?? null) : null);
        abort_if($page === null, 404);

        return view('cards.show', [
            'service' => $page, 'services' => $services, 'verification' => $verification,
            'noMatchingPlans' => ! isset($services[$service]),
        ]);
    }

    private function verificationFilter(Request $request): ?string
    {
        $value = $request->query('verification');

        return is_string($value) && isset(self::VERIFICATION[$value]) ? $value : null;
    }
}
