<?php

namespace LaraDumps\LaraDumps\Lens;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LensGuard
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! Lens::debug() || ! Lens::allowedRequest($request)) {
            abort(404);
        }

        $response = $next($request);

        if ($response instanceof Response) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
