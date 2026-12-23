<?php

namespace LaraDumps\LaraDumps\Lens;

use Closure;
use Illuminate\Http\Request;
use LaraDumps\LaraDumps\LaraDumpsServiceProvider;
use Symfony\Component\HttpFoundation\{IpUtils, Response};

class LensGuard
{
    private const array LOCAL_NETWORKS = [
        '127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '169.254.0.0/16', '198.18.0.0/15',
        '::1/128', 'fc00::/7', 'fe80::/10',
    ];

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

    public static function restoreRoutes(string $path): void
    {
        if (str_starts_with($path, '_laradumps/') && app()->routesAreCached()) {
            LaraDumpsServiceProvider::registerLensRoutes();
        }
    }

    public static function isLocalClient(object $request): bool
    {
        $address = $request instanceof Request ? $request->server->get('REMOTE_ADDR') : null;

        if (! is_string($address)) {
            return false;
        }

        return str_starts_with($address, 'unix:')
            || IpUtils::checkIp((string) preg_replace('/^::ffff:(?=\d+\.)/i', '', $address), self::LOCAL_NETWORKS);
    }
}
