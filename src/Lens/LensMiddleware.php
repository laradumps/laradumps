<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\{Cookie, Response as SymfonyResponse};

class LensMiddleware
{
    public function handle(Request $request, Closure $next): mixed
    {
        $path = ltrim($request->getPathInfo(), '/');
        LensGuard::restoreRoutes($path);

        if (! Lens::debug() || Lens::ignoredPath($path) || ! Lens::allowedRequest($request)) {
            return $next($request);
        }

        $lensStart = hrtime(true);
        $requestId = bin2hex(random_bytes(8));
        $startedAt = microtime(true);
        $paused = $request->cookies->get(Lens::PAUSE_COOKIE) === '1';

        if (! $paused) {
            $this->beginCapture($request, $requestId, $startedAt, $lensStart);
        }

        $page = $this->validPage($request->headers->get('X-LaraDumps-Page'));
        $browser = $this->validPage($request->cookies->get(Lens::BROWSER_COOKIE));
        $request->attributes->set(LensTabs::GONE_COOKIE, LensTabs::gone($request));

        Lens::addOverhead(hrtime(true) - $lensStart);

        LensProfiler::start($request);

        $response = $next($request);
        LensProfiler::finalize();
        $this->finalizeResponse($request, $response, $requestId, $page, $browser, $paused, $startedAt, $lensStart);

        return $response;
    }

    public function terminate(Request $request, mixed $response): void
    {
        app()->terminating(fn () => $this->store($request, $response));
    }

    public function isInjectable(Request $request, mixed $response): bool
    {
        return (LensTabs::isNavigation($request) || $request->headers->has('X-LaraDumps-Page'))
            && LensHtmlInjector::isInjectable($request, $response);
    }

    public function kindOf(Request $request, mixed $response): string
    {
        if ($response instanceof SymfonyResponse && $response->isRedirection() && $response->headers->has('Location')) {
            return 'redirect';
        }
        if ($request->headers->has('X-Livewire')) {
            return 'livewire';
        }
        if ($request->headers->has('X-Inertia')) {
            return 'inertia';
        }
        if (LensRecordBuilder::isAsset($request, $response)) {
            return 'asset';
        }
        if ($request->isXmlHttpRequest()) {
            return 'ajax';
        }

        if ($request->headers->get('Sec-Fetch-Dest') === 'empty') {
            return 'fetch';
        }

        return $request->headers->has('Sec-Fetch-Dest') || str_starts_with((string) $request->userAgent(), 'Mozilla/') ? 'ajax' : 'api';
    }

    private function beginCapture(Request $request, string $requestId, float $startedAt, int $lensStart): void
    {
        Lens::begin($requestId, $startedAt, $lensStart, Lens::mutedTabs($request->cookies->get(Lens::MUTE_COOKIE)));
        Lens::setViewsVendor($request->cookies->get('laradumps_lens_views_vendor') === '1');
        LensDebugTools::switchOff($request->cookies->get(LensDebugTools::COOKIE));

        $overrides = Lens::parseFlagsCookie($request->cookies->get(Lens::FLAGS_COOKIE));
        if ($overrides !== []) {
            Lens::setFlagOverrides($overrides);
        }

        LensFlags::hook($overrides);
    }

    private function finalizeResponse(
        Request $request,
        mixed $response,
        string $requestId,
        ?string $page,
        ?string $browser,
        bool $paused,
        float $startedAt,
        int $startedHr,
    ): void {
        $lensPost = hrtime(true);

        try {
            LensScreens::respond($request, $response);
            if ($response instanceof SymfonyResponse) {
                $response->headers->set('X-LaraDumps-Request', $requestId);
            }

            if ($response instanceof SymfonyResponse && $this->isInjectable($request, $response)) {
                $this->injectAndSetCookies($request, $response, $requestId, $browser, $paused);
            } else {
                $this->recordNonHtmlResponse($request, $response, $page, $browser, $paused);

                if (! $paused && $page === null && $browser === null && $response instanceof SymfonyResponse) {
                    $response->headers->set('X-LaraDumps-Lens', url('/_laradumps/lens/tab').'#request='.$requestId);
                }
            }

            Lens::addOverhead(hrtime(true) - $lensPost);
            $this->attachServerTiming($response, $startedAt, $startedHr);
        } catch (\Throwable) {
        }
    }

    private function injectAndSetCookies(
        Request $request,
        SymfonyResponse $response,
        string $requestId,
        ?string $browser,
        bool $paused,
    ): void {
        $newPage = bin2hex(random_bytes(16));
        $browser ??= bin2hex(random_bytes(16));
        $token = Lens::token($newPage, $browser) ?? '';
        $summary = $paused ? ['paused' => true] + Lens::summary() : Lens::summary();

        LensHtmlInjector::injectLoader($request, $response, $newPage, $token, $requestId, $summary, LensHtmlInjector::resolveNonce());

        $response->headers->setCookie(new Cookie(Lens::BROWSER_COOKIE, $browser, time() + 31536000, '/', null, $request->isSecure(), true, false, 'lax'));

        Lens::pending($newPage, ['browser' => $browser, 'url' => LensTabs::requestTarget($request)], 'page');
    }

    private function recordNonHtmlResponse(Request $request, mixed $response, ?string $page, ?string $browser, bool $paused): void
    {
        $tab = [];
        if ($browser !== null) {
            $tab = [
                'browser' => $browser,
                'url' => LensTabs::requestTarget($request),
                'referer' => LensTabs::target($request, $request->headers->get('Referer')),
                'location' => $response instanceof SymfonyResponse ? LensTabs::target($request, $response->headers->get('Location')) : null,
                'navigation' => LensTabs::isNavigation($request),
                'gone' => LensTabs::gone($request),
            ];
        }

        Lens::pending($page, $tab, $this->kindOf($request, $response));

        if (! $paused && $page !== null && $response instanceof SymfonyResponse) {
            $response->headers->set('X-LaraDumps-Summary', (string) json_encode(Arr::except(Lens::summary(), 'overflow_shapes')));
        }
    }

    private function attachServerTiming(mixed $response, float $startedAt, int $startedHr): void
    {
        if (! $response instanceof SymfonyResponse || $response->headers->has('Server-Timing')) {
            return;
        }

        $appMs = Lens::serverMsSince($startedAt, $startedHr);
        $lensMs = Lens::overheadMs();
        $response->headers->set('Server-Timing', sprintf('app;dur=%.2f;desc="Laravel", lens;dur=%.2f;desc="LaraDumps Lens"', $appMs, $lensMs));
    }

    private function validPage(mixed $page): ?string
    {
        return is_string($page) && preg_match('/^[a-f0-9]{32}$/', $page) === 1 ? $page : null;
    }

    private function store(Request $request, mixed $response): void
    {
        try {
            LensProfiler::flush();
            $pending = Lens::end();
            if ($pending === null || ($pending['payloads'] === [] && LensRecordBuilder::isAsset($request, $response))) {
                return;
            }

            $record = LensRecordBuilder::build($request, $response, $pending);
            if (LensHistory::enabled()) {
                LensHistory::append($record);
            }
            $tab = $pending['tab'];
            $browser = $tab['browser'] ?? null;

            if ($browser === null) {
                $this->storeWithoutBrowser($record, $pending['page']);

                return;
            }

            LensTabRouter::store($record, $pending['page'], $browser, $tab);
        } catch (\Throwable) {
        }
    }

    /** @param  array<string, mixed>  $record */
    private function storeWithoutBrowser(array $record, ?string $page): void
    {
        if ($page === null) {
            LensStore::appendBackend($record);

            return;
        }

        $record['cold'] = LensBaselines::observe($record);
        LensStore::append(page: $page, record: $record);
    }
}
