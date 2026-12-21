<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RestoreProxyHost
{
    /**
     * The local HTTPS tunnel forwards the scheme but replaces Host with its loopback target.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isFromTrustedProxy() && $request->isSecure()
            && in_array($request->getHost(), ['127.0.0.1', '[::1]', 'localhost'], true)) {
            $origin = parse_url((string) config('app.url'));

            if (($origin['scheme'] ?? null) === 'https' && isset($origin['host'])) {
                $port = isset($origin['port']) ? ':'.$origin['port'] : '';
                $request->headers->set('Host', $origin['host'].$port);
            }
        }

        return $next($request);
    }
}
