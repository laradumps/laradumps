<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Http\Request;
use LaraDumps\LaraDumps\Actions\IgnoreRoutePattern;
use LaraDumps\LaraDumpsCore\Actions\Redact;

final class QueryRequestContext
{
    private ?int $contextRequest = null;

    /** @var array{origin: string, argv: mixed, uri: string, method: string, kind: ?string, ignored: bool, sql_patterns: list<string>} */
    private array $context = ['origin' => 'http', 'argv' => null, 'uri' => '', 'method' => 'GET', 'kind' => null, 'ignored' => false, 'sql_patterns' => []];

    /** @return array{origin: string, argv: mixed, uri: string, method: string, kind: ?string, ignored: bool, sql_patterns: list<string>} */
    public function resolve(): array
    {
        $request = request();
        $id = spl_object_id($request);

        if ($this->contextRequest === $id) {
            return $this->context;
        }

        $queryString = $request->getQueryString();
        $this->contextRequest = $id;
        $rawPatterns = (array) config('laradumps.queries.ignore_sql_patterns', []);

        return $this->context = [
            'origin' => $this->resolveOrigin($request),
            'argv' => $this->maskedArgv($request->server('argv')),
            'uri' => $this->buildUri($request, $queryString),
            'method' => $request->getMethod(),
            'kind' => $this->resolveKind($request),
            'ignored' => IgnoreRoutePattern::execute(),
            'sql_patterns' => array_values(array_filter($rawPatterns, is_string(...))),
        ];
    }

    private function resolveOrigin(Request $request): string
    {
        $argv = $request->server('argv');

        return (! in_array($argv, [null, '', [], false], true) && $request->server('SCRIPT_NAME') === 'artisan')
            ? 'console'
            : 'http';
    }

    private function resolveKind(Request $request): ?string
    {
        return match (true) {
            $request->headers->has('X-Livewire') => 'livewire',
            $request->headers->has('X-Inertia') => 'inertia',
            $request->ajax() => 'xhr',
            default => null,
        };
    }

    private function maskedArgv(mixed $argv): mixed
    {
        return is_array($argv)
            ? array_map($this->maskedArgument(...), $argv, array_slice([null, ...$argv], 0, count($argv)))
            : $argv;
    }

    private function maskedArgument(mixed $argument, mixed $previous): mixed
    {
        if (! is_string($argument)) {
            return $argument;
        }

        if ($this->isSecretOption($previous) && ! str_starts_with($argument, '-')) {
            return Redact::REDACTED;
        }

        $name = strstr($argument, '=', true);

        return $this->isSecretOption($name) ? $name.'='.Redact::REDACTED : Redact::apply($argument)['value'];
    }

    private function isSecretOption(mixed $name): bool
    {
        return is_string($name)
            && str_starts_with($name, '-')
            && ! str_contains($name, '=')
            && Redact::apply([$name => ''])['count'] > 0;
    }

    private function buildUri(Request $request, ?string $queryString): string
    {
        $query = Redact::apply($queryString)['value'];

        return str($request->getPathInfo().(is_string($query) && $query !== '' ? "?$query" : ''))
            ->ltrim('/')
            ->toString();
    }
}
