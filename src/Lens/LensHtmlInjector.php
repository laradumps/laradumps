<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\{Log, Vite};
use Symfony\Component\HttpFoundation\{BinaryFileResponse, JsonResponse, RedirectResponse, Response as SymfonyResponse, StreamedResponse};

final class LensHtmlInjector
{
    private static bool $cspWarningLogged = false;

    public static function isInjectable(Request $request, mixed $response): bool
    {
        if (! $response instanceof SymfonyResponse || self::isNonHtmlResponseType($response) || ! self::isHtmlStatus($response)) {
            return false;
        }

        if (str_starts_with(strtolower(ltrim((string) $response->headers->get('Content-Disposition'))), 'attachment')) {
            return false;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type'));
        if (! str_starts_with($contentType, 'text/html')) {
            return false;
        }

        $html = $response->getContent();
        if (! is_string($html) || strlen($html) > 5242880 || strripos($html, '</body>') === false) {
            return false;
        }

        if (self::hasSkipHeader($request)) {
            return false;
        }

        return self::checkCsp($response);
    }

    public static function resolveNonce(): ?string
    {
        if (class_exists(Vite::class) && method_exists(Vite::class, 'cspNonce')) {
            $nonce = Vite::cspNonce();
            if (is_string($nonce) && $nonce !== '') {
                return $nonce;
            }
        }

        return null;
    }

    /** @param array{dumps: int, queries: int, duplicates: int, dropped: int, off: list<string>, paused?: bool} $summary */
    public static function injectLoader(
        Request $request,
        SymfonyResponse $response,
        string $page,
        string $token,
        string $requestId,
        array $summary,
        ?string $nonce
    ): void {
        $html = (string) $response->getContent();
        $at = self::injectionOffset($html);
        if ($at === null) {
            return;
        }

        $script = self::buildLoaderScript($request, $html, $page, $token, $requestId, $summary, $nonce);
        $response->setContent(substr($html, 0, $at).$script.substr($html, $at));
        $response->headers->remove('Content-Length');
    }

    private static function isNonHtmlResponseType(SymfonyResponse $response): bool
    {
        return $response instanceof RedirectResponse
            || $response instanceof JsonResponse
            || $response instanceof StreamedResponse
            || $response instanceof BinaryFileResponse;
    }

    private static function isHtmlStatus(SymfonyResponse $response): bool
    {
        $status = $response->getStatusCode();

        return ($status >= 200 && $status < 300) || ($status >= 400 && $status < 600);
    }

    private static function hasSkipHeader(Request $request): bool
    {
        foreach (['X-Livewire', 'X-Inertia', 'HX-Request', 'Turbo-Frame', 'X-Requested-With'] as $header) {
            if ($request->headers->has($header)) {
                return true;
            }
        }

        return $request->isXmlHttpRequest()
            || $request->headers->get('Purpose') === 'prefetch'
            || $request->headers->get('Sec-Purpose') === 'prefetch';
    }

    private static function checkCsp(SymfonyResponse $response): bool
    {
        if (self::isCspAllowed($response)) {
            return true;
        }

        if (! self::$cspWarningLogged) {
            self::$cspWarningLogged = true;
            Log::warning('LaraDumps Lens: skipped injection due to strict CSP without nonce or \'self\'.');
        }

        return false;
    }

    private static function isCspAllowed(SymfonyResponse $response): bool
    {
        $csp = $response->headers->get('Content-Security-Policy')
            ?? $response->headers->get('content-security-policy');

        if ($csp === null || $csp === '' || self::resolveNonce() !== null) {
            return true;
        }

        if (preg_match('/(^|;)\s*(script-src|default-src)\b/i', $csp) !== 1) {
            return true;
        }

        if (str_contains($csp, "'strict-dynamic'")) {
            return false;
        }

        return preg_match('/script-src[^;]*\'self\'/i', $csp) === 1
            || (! str_contains($csp, 'script-src') && preg_match('/default-src[^;]*\'self\'/i', $csp) === 1);
    }

    private static function injectionOffset(string $html): ?int
    {
        if (preg_match('/<head\b[^>]*>/i', $html, $headMatch, PREG_OFFSET_CAPTURE) === 1) {
            return $headMatch[0][1] + strlen($headMatch[0][0]);
        }

        $at = strripos($html, '</body>');

        return $at === false ? null : $at;
    }

    /** @param array{dumps: int, queries: int, duplicates: int, dropped: int, off: list<string>, paused?: bool} $summary */
    private static function buildLoaderScript(
        Request $request,
        string $html,
        string $page,
        string $token,
        string $requestId,
        array $summary,
        ?string $nonce
    ): string {
        $paused = ($summary['paused'] ?? false) === true;
        $hash = Lens::assetHash('loader.js');
        $appHash = Lens::assetHash('app.js');
        $src = url('/_laradumps/lens/loader.js').'?v='.$hash;
        $appSrc = url('/_laradumps/lens/app.js').'?v='.$appHash;
        $nonceAttr = ($nonce !== null && $nonce !== '') ? ' nonce="'.htmlspecialchars($nonce, ENT_QUOTES).'"' : '';
        $summaryJson = htmlspecialchars((string) json_encode(Arr::except($summary, 'overflow_shapes')), ENT_QUOTES);

        $preload = ! $paused && $request->cookies->get('laradumps_lens_open') === '1'
            ? '<link rel="preload" as="script" href="'.htmlspecialchars($appSrc, ENT_QUOTES).'" fetchpriority="high">'
            : '';

        $tagging = $paused
            ? ''
            : '<script src="'.htmlspecialchars(url('/_laradumps/lens/page.js').'?v='.Lens::assetHash('page.js'), ENT_QUOTES).'"'
                .$nonceAttr
                .' data-lens-page="'.htmlspecialchars($page, ENT_QUOTES).'"></script>';

        $script = $tagging
            .$preload
            .'<script src="'.htmlspecialchars($src, ENT_QUOTES).'" async fetchpriority="high"'
            .$nonceAttr
            .' data-page="'.htmlspecialchars($page, ENT_QUOTES).'"'
            .' data-token="'.htmlspecialchars($token, ENT_QUOTES).'"'
            .' data-request="'.htmlspecialchars($requestId, ENT_QUOTES).'"'
            .' data-app="'.$appHash.'"'
            .' data-summary=\''.$summaryJson.'\'></script>';

        if (! $paused) {
            foreach (LensPlugins::clientScriptsForHtml($html) as $asset) {
                $script .= '<script src="'.htmlspecialchars(url('/_laradumps/lens/'.$asset).'?v='.Lens::assetHash($asset), ENT_QUOTES).'" defer'.$nonceAttr.'></script>';
            }
        }

        return $script;
    }
}
