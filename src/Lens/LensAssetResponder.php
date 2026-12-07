<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\{Cookie, Response};

final class LensAssetResponder
{
    public static function script(string $file): Response
    {
        $path = __DIR__.'/../../resources/lens/'.$file;
        $content = file_exists($path) ? file_get_contents($path) : false;
        if ($content === false) {
            abort(404);
        }

        return new Response($content, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    public static function app(Request $request): Response
    {
        $path = __DIR__.'/../../resources/lens/app.js';
        [$file, $encoding] = self::resolveCompressedApp((string) $request->header('Accept-Encoding'), $path);
        $content = @file_get_contents($file);
        if ($content === false) {
            abort(404);
        }

        return new Response($content, 200, array_filter([
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Content-Encoding' => $encoding,
            'Vary' => 'Accept-Encoding',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ], static fn (mixed $value): bool => $value !== null));
    }

    public static function tabFor(Request $request): Response
    {
        $browser = $request->cookies->get(Lens::BROWSER_COOKIE);
        $browser = is_string($browser) && preg_match('/^[a-f0-9]{32}$/', $browser) === 1 ? $browser : bin2hex(random_bytes(16));
        $page = bin2hex(random_bytes(16));
        $token = Lens::token($page, $browser);

        if ($token === null || ! LensStore::open($page)) {
            return self::tab();
        }

        $response = self::tab($page, $token);
        $response->headers->setCookie(new Cookie(Lens::BROWSER_COOKIE, $browser, time() + 31536000, '/', null, $request->isSecure(), true, false, 'lax'));

        return $response;
    }

    public static function tab(?string $page = null, ?string $token = null): Response
    {
        $app = e(Lens::assetHash('app.js'));
        $boot = $page !== null && $token !== null ? ' data-page="'.e($page).'" data-token="'.e($token).'"' : '';
        $icon = 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1024 1024"><style>.ld-d{display:none}@media (prefers-color-scheme: dark){.ld-l{display:none}.ld-d{display:inline}}</style><g class="ld-l" transform="translate(512 512) scale(.92) translate(-512 -511.5)"><path fill="#383838" fill-rule="evenodd" d="M95 310 143 272H527V646H239L95 534ZM192 378V498L274 562H435V356H214Z"/><path fill="#000" d="M550 372 592 329H887L929 372V455H845V413H634V497H887L929 540V710L887 751H230L163 667H845V583H592L550 552Z"/></g><g class="ld-d"><rect width="1024" height="1024" rx="170" fill="#0D0D0C"/><circle cx="160" cy="110" r="34" fill="#5A5A54"/><circle cx="235" cy="110" r="34" fill="#5A5A54"/><circle cx="310" cy="110" r="34" fill="#F5B70A"/><g transform="translate(512 566) scale(.92) translate(-512 -511.5)"><path fill="#C48A00" fill-rule="evenodd" d="M95 310 143 272H527V646H239L95 534ZM192 378V498L274 562H435V356H214Z"/><path fill="#F5B70A" d="M550 372 592 329H887L929 372V455H845V413H634V497H887L929 540V710L887 751H230L163 667H845V583H592L550 552Z"/><path fill="#E3342F" d="M163 667H845V751H230Z"/></g></g></svg>');

        return new Response(<<<HTML
            <!DOCTYPE html>
            <html lang="en">
            <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <meta name="robots" content="noindex">
            <title>LaraDumps Lens</title>
            <link rel="manifest" href="manifest.webmanifest">
            <link rel="icon" type="image/svg+xml" href="{$icon}">
            <meta name="theme-color" content="#1f2128">
            <style>html, body { margin: 0; height: 100%; color-scheme: light dark; }</style>
            </head>
            <body>
            <laradumps-lens data-lens-tab{$boot}></laradumps-lens>
            <script src="app.js?v={$app}"></script>
            <script>if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js', { scope: './' }).catch(() => {});</script>
            </body>
            </html>
            HTML, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public static function manifest(): Response
    {
        $appName = config('app.name');
        $nameSuffix = is_string($appName) && $appName !== '' ? $appName : 'Laravel';

        return new Response((string) json_encode([
            'name' => 'LaraDumps Lens · '.$nameSuffix,
            'short_name' => 'Lens',
            'id' => 'tab',
            'start_url' => 'tab',
            'scope' => './',
            'display' => 'standalone',
            'background_color' => '#1f2128',
            'theme_color' => '#1f2128',
            'icons' => [
                ['src' => 'icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => 'icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
            ],
        ], JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'no-cache',
        ]);
    }

    public static function serviceWorker(): Response
    {
        return new Response("self.addEventListener('fetch', () => {});\n", 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'Service-Worker-Allowed' => '/_laradumps/lens/',
        ]);
    }

    public static function icon(string $size): Response
    {
        $content = @file_get_contents(__DIR__."/../../resources/lens/icon-{$size}.png");
        if ($content === false) {
            abort(404);
        }

        return new Response($content, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /** @return array{0: string, 1: ?string} */
    private static function resolveCompressedApp(string $accept, string $path): array
    {
        if (str_contains($accept, 'br') && is_file($path.'.br')) {
            return [$path.'.br', 'br'];
        }

        if (str_contains($accept, 'gzip') && is_file($path.'.gz')) {
            return [$path.'.gz', 'gzip'];
        }

        return [$path, null];
    }
}
