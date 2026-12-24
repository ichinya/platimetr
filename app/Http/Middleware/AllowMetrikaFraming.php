<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AllowMetrikaFraming
{
    /** Webvisor and the frame-ancestors list from https://yandex.com/support/metrica/ru/code/install-counter-csp */
    private const string FRAME_ANCESTORS = "'self' webvisor.com *.webvisor.com"
        .' metrika.yandex metrika.yandex.ru metrika.yandex.by metrika.yandex.kz metrika.yandex.uz'
        .' metrika.yandex.com metrika.yandex.com.tr metrika.ya.ru'
        .' metrica.yandex metrica.yandex.ru metrica.yandex.by metrica.yandex.kz'
        .' metrica.yandex.com metrica.yandex.com.tr metrica.ya.ru'
        .' metr.yandex.ru metr.yandex.by metr.yandex.kz metr.yandex.com metr.yandex.com.tr'
        .' analytics.yandex.ru analytics.yandex.by analytics.yandex.kz analytics.yandex.com analytics.yandex.com.tr';

    /**
     * Metrika draws click maps and form analytics over the site in an iframe.
     * Browsers ignore the server's X-Frame-Options when CSP frame-ancestors is present.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (config('services.yandex_metrika.id')) {
            $response->headers->set('Content-Security-Policy', 'frame-ancestors '.self::FRAME_ANCESTORS);
        }

        return $response;
    }
}
