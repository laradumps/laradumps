<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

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

    public static function tab(): Response
    {
        $app = e(Lens::assetHash('app.js'));
        $icon = 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1024 1024"><rect x="8" y="8" width="1008" height="1008" rx="180" fill="#f8c62f"/><path fill="#383838" fill-rule="evenodd" d="M95 310 143 272H527V646H239L95 534ZM158 352V514L260 593H465V326H190Z"/><path fill="#000" d="M550 372 592 329H887L929 372V455H845V413H634V497H887L929 540V710L887 751H230L163 667H845V583H592L550 552Z"/></svg>');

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
            <laradumps-lens data-lens-tab></laradumps-lens>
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
