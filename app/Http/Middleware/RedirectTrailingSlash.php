<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RedirectTrailingSlash
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodCacheable() && str_ends_with($request->getPathInfo(), '/')
            && $request->routeIs('find', 'catalog.plan', 'catalog.service', 'intermediaries.*', 'tools', 'cards.*', 'profiles.*', 'sitemap')) {
            $path = '/'.ltrim($request->path(), '/');
            $query = $request->getQueryString();

            return redirect()->to($path.($query === null ? '' : '?'.$query), 301);
        }

        return $next($request);
    }
}
