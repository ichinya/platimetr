<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Cards\CardCatalog;
use Illuminate\Contracts\View\View;

final class CardController extends Controller
{
    public function index(CardCatalog $catalog): View
    {
        return view('cards.index', ['services' => $catalog->services()]);
    }

    public function show(CardCatalog $catalog, string $service): View
    {
        $services = $catalog->services();
        abort_unless(isset($services[$service]), 404);

        return view('cards.show', ['service' => $services[$service], 'services' => $services]);
    }
}
