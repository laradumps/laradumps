<?php

namespace LaraDumps\LaraDumps\Commands;

use Illuminate\Console\Command;
use LaraDumps\LaraDumps\Lens\{LensBaselines, LensCompare, LensInspector};
use LaraDumps\LaraDumps\Support\Worktree;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'lens:compare', description: 'Compare the latest run of a route with its LaraDumps Lens baseline, as Markdown')]
class LensCompareCommand extends Command
{
    protected $signature = 'lens:compare
        {route? : A method and route like "GET /orders" or just "/orders"; the latest request\'s route when left out}
        {--json : Print the comparison as JSON}';

    public function handle(): int
    {
        if (Worktree::warnLensOff($this)) {
            return self::FAILURE;
        }

        $records = LensInspector::records();
        $route = $this->argument('route');
        $key = is_string($route) && $route !== '' ? self::key($route) : LensBaselines::keyOf($records[0] ?? []);
        $baselines = LensBaselines::all();
        $baseline = $key === null ? null : ($baselines[$key] ?? null);

        if ($baseline === null) {
            $saved = array_keys($baselines);
            $this->components->error('No baseline for '.($key ?? 'that route').'. '.($saved === [] ? 'Save one from the Lens bar first.' : 'Saved: '.implode(', ', $saved)));

            return self::FAILURE;
        }

        $run = $this->findRunAfterBaseline($records, $baseline['record_id'] ?? null, $key);
        if ($run === null) {
            $this->components->error("No run of {$key} after the baseline. Load the page, then run this again.");

            return self::FAILURE;
        }

        $cmp = LensCompare::compare($baseline, LensBaselines::snapshot($run));

        $this->line($this->option('json') === true
            ? (string) json_encode($cmp, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : LensCompare::markdown($cmp, $run));

        return $cmp['verdict'] === 'worse' ? 2 : self::SUCCESS;
    }

    /**
     * @param  list<array<string, mixed>>  $records
     * @return ?array<string, mixed>
     */
    private function findRunAfterBaseline(array $records, mixed $baselineRecordId, string $key): ?array
    {
        foreach ($records as $record) {
            if (($record['id'] ?? null) === $baselineRecordId) {
                break;
            }

            if (LensBaselines::keyOf($record) === $key) {
                return $record;
            }
        }

        return null;
    }

    public static function key(string $route): string
    {
        $rawParts = preg_split('/\s+/', trim($route), 2);
        $parts = is_array($rawParts) ? $rawParts : [];
        [$method, $path] = count($parts) === 2 ? $parts : ['GET', $parts[0] ?? '/'];

        return strtoupper($method).' /'.ltrim($path, '/');
    }
}
