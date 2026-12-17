<?php

namespace LaraDumps\LaraDumps\Commands;

use Illuminate\Console\Command;
use LaraDumps\LaraDumps\Lens\{LensBaselines, LensInspector};
use LaraDumps\LaraDumps\Support\Worktree;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'lens:requests', description: 'List the requests LaraDumps Lens recorded, newest first')]
class LensRequestsCommand extends Command
{
    protected $signature = 'lens:requests
        {--route= : A method and route like "GET /orders", or a path pattern like "/api/*"}
        {--issues : Only requests with an N+1, a failed query, an error status, 50+ queries or 1 s+}
        {--max=20 : How many to show}';

    public function handle(): int
    {
        if (Worktree::warnLensOff($this)) {
            return self::FAILURE;
        }

        $route = $this->option('route');
        $issuesOnly = $this->option('issues') === true;
        $limit = max(1, (int) (is_numeric($this->option('max')) ? $this->option('max') : 20));
        $rows = $this->collectRows(is_string($route) && $route !== '' ? $route : null, $issuesOnly, $limit);

        if ($rows === []) {
            $this->components->info('No requests match. Lens records with APP_DEBUG=true and keeps each page 10 minutes after its last request.');

            return self::SUCCESS;
        }

        $this->table(['id', 'at', 'method', 'path', 'status', 'queries', 'N+1', 'ms'], $rows);
        $this->line('Next: php artisan lens:queries {id}');

        return self::SUCCESS;
    }

    /** @return list<list<int|float|string>> */
    private function collectRows(?string $route, bool $issuesOnly, int $limit): array
    {
        $rows = [];

        foreach (LensInspector::records() as $record) {
            if ($route !== null && ! $this->matches($record, $route)) {
                continue;
            }

            $row = $this->buildRow($record, $issuesOnly);
            if ($row !== null) {
                $rows[] = $row;
            }

            if (count($rows) >= $limit) {
                break;
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $record
     * @return ?list<int|float|string>
     */
    private function buildRow(array $record, bool $issuesOnly): ?array
    {
        $summary = is_array($record['summary'] ?? null) ? $record['summary'] : [];
        $overflow = is_array($summary['overflow'] ?? null) ? $summary['overflow'] : [];
        $queries = (int) (LensInspector::number($summary['queries'] ?? 0) + LensInspector::number($overflow['queries'] ?? 0));
        $nPlusOne = (int) LensInspector::number($summary['n_plus_one'] ?? 0);
        $status = (int) LensInspector::number($record['status'] ?? 0);
        $ms = LensInspector::number($record['duration_ms'] ?? 0);

        if ($issuesOnly && $nPlusOne === 0 && $status < 400 && $queries < 50 && $ms < 1000 && LensInspector::number($summary['failed'] ?? 0) === 0.0) {
            return null;
        }

        return [
            is_string($record['id'] ?? null) ? $record['id'] : '',
            date('H:i:s', (int) LensInspector::number($record['started_at'] ?? 0)),
            is_string($record['method'] ?? null) ? $record['method'] : '',
            mb_strimwidth(is_string($record['path'] ?? null) ? $record['path'] : '', 0, 60, '…'),
            $status,
            $queries,
            $nPlusOne > 0 ? $nPlusOne : '',
            round($ms, 1),
        ];
    }

    /** @param array<string, mixed> $record */
    private function matches(array $record, string $route): bool
    {
        if (str_contains($route, ' ')) {
            return LensBaselines::keyOf($record) === LensCompareCommand::key($route);
        }

        $tok = strtok(is_string($record['path'] ?? null) ? $record['path'] : '', '?');
        $path = is_string($tok) ? $tok : '/';
        $uri = '/'.ltrim(is_string($record['route_uri'] ?? null) ? $record['route_uri'] : '', '/');

        return fnmatch($route, $path) || fnmatch('/'.ltrim($route, '/'), $uri);
    }
}
