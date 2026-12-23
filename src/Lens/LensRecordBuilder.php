<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final class LensRecordBuilder
{
    /**
     * @param  array{id: string, payloads: list<array<string, mixed>>, dropped: int, summary: array<string, mixed>, timeline: list<array{label: string, start: float, ms: float}>, duration_ms: float, started_at: float, start_hrtime: int, page: ?string, tab: array{browser?: string, url?: ?string, referer?: ?string, location?: ?string, navigation?: bool, gone?: list<string>}, kind: string}  $pending
     * @return array<string, mixed>
     */
    public static function build(Request $request, mixed $response, array $pending): array
    {
        $routeObj = $request->route();
        $routeName = $routeObj?->getName();
        $route = $routeName !== null && $routeName !== '' ? $routeName : $routeObj?->getActionName();

        return [
            'id' => $pending['id'],
            'kind' => $pending['kind'],
            'method' => $request->getMethod(),
            'path' => self::pathWithQuery($request),
            'route' => $route,
            'status' => $response instanceof SymfonyResponse ? $response->getStatusCode() : 200,
            'duration_ms' => $pending['duration_ms'],
            'memory' => memory_get_peak_usage(),
            'started_at' => $pending['started_at'],
            'payloads' => $pending['payloads'],
            'dropped' => $pending['dropped'],
            'summary' => $pending['summary'],
            'timeline' => $pending['timeline'],
            'route_uri' => $routeObj?->uri(),
            'action' => $routeObj?->getActionName(),
            'git' => LensGit::head(),
            'lens_ms' => Lens::overheadMs(),
            'debug_tools' => LensDebugTools::active(),
            'auth' => self::authInfo(),
            'flags' => Lens::flags(),
        ];
    }

    public static function isAsset(Request $request, mixed $response): bool
    {
        if ($response instanceof SymfonyResponse
            && preg_match('#^(?:[^;]*javascript|text/css|font/|image/|application/(?:font|x-font|vnd\.ms-fontobject))#i', (string) $response->headers->get('Content-Type')) === 1) {
            return true;
        }

        return ! $request->isXmlHttpRequest()
            && preg_match('/\.(?:js|mjs|css|map|png|jpe?g|gif|svg|webp|ico|woff2?|ttf|eot|otf)$/i', $request->getPathInfo()) === 1;
    }

    private static function pathWithQuery(Request $request): string
    {
        $path = '/'.ltrim($request->getBaseUrl().$request->getPathInfo(), '/\\');
        $qs = $request->getQueryString();

        return ($qs !== null && $qs !== '') ? $path.'?'.$qs : $path;
    }

    /** @return array{id: string|int|null, label: string, guard: string}|null */
    private static function authInfo(): ?array
    {
        try {
            if (! app()->bound('auth')) {
                return null;
            }

            $auth = auth();
            $guard = $auth->guard();
            $user = $guard->hasUser() ? $guard->user() : null;
            if ($user === null) {
                return null;
            }

            $id = $user->getAuthIdentifier();
            $candidate = data_get($user, 'email') ?? data_get($user, 'name') ?? $id ?? $user::class;
            $label = is_string($candidate) || is_int($candidate) ? (string) $candidate : $user::class;

            return [
                'id' => is_int($id) || is_string($id) ? $id : null,
                'label' => $label,
                'guard' => $auth->getDefaultDriver(),
            ];
        } catch (\Throwable) {
            return null;
        }
    }
}
