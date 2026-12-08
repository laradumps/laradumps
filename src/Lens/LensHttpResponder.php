<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class LensHttpResponder
{
    public static function authorize(Request $request, string $page): void
    {
        if (preg_match('/^[a-f0-9]{32}$/', $page) !== 1) {
            abort(404);
        }

        $token = $request->query('token');
        $expected = Lens::token($page, $request->cookies->get(Lens::BROWSER_COOKIE));
        if (! is_string($token) || $expected === null || ! hash_equals($expected, $token)) {
            abort(404);
        }
    }

    /** @param array<string, mixed> $data */
    public static function json(Request $request, array $data, int $status = 200): Response
    {
        $body = LensEnvGuard::scrub((string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        $headers = [
            'Content-Type' => 'application/json; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
            'Vary' => 'Accept-Encoding',
        ];

        if (strlen($body) > 65536 && str_contains((string) $request->header('Accept-Encoding'), 'gzip')) {
            $gzipped = gzencode($body, 6);
            if ($gzipped !== false) {
                $body = $gzipped;
                $headers['Content-Encoding'] = 'gzip';
            }
        }

        $response = new Response($body, $status, $headers);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->removeCacheControlDirective('private');

        return $response;
    }

    /** @return list<mixed> */
    public static function stripPayloads(mixed $records): array
    {
        if (! is_array($records)) {
            return [];
        }

        return array_values(array_map(static function (mixed $record): mixed {
            if (is_array($record)) {
                unset($record['payloads']);
            }

            return $record;
        }, $records));
    }
}
