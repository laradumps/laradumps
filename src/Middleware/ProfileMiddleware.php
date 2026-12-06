<?php

namespace LaraDumps\LaraDumps\Middleware;

use Closure;
use Illuminate\Http\Request;
use LaraDumps\LaraDumps\LaraDumps;
use LaraDumps\LaraDumpsCore\Actions\Config;
use Symfony\Component\HttpFoundation\Response;

class ProfileMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->shouldProfile()) {
            return $next($request);
        }

        $label = $this->buildLabel($request);

        app(LaraDumps::class)->startProfile($label);

        $response = $next($request);

        app(LaraDumps::class)->captureProfileForTermination();

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! $this->shouldProfile()) {
            return;
        }

        app(LaraDumps::class)->flushProfile();
    }

    private function shouldProfile(): bool
    {
        if (! Config::observer('profiler')) {
            return false;
        }

        return boolval(Config::get('app.observers.profiler.auto_middleware', false));
    }

    private function buildLabel(Request $request): string
    {
        $method = $request->method();
        $path = $request->path();

        return "{$method} /{$path}";
    }
}
