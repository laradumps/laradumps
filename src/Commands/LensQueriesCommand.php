<?php

namespace LaraDumps\LaraDumps\Commands;

use Illuminate\Console\Command;
use LaraDumps\LaraDumps\Lens\{LensBaselines, LensCompare, LensInspector, LensQueryShapes};
use LaraDumps\LaraDumps\Support\Worktree;
use LaraDumps\LaraDumpsCore\Actions\Config;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'lens:queries', description: 'Show the queries LaraDumps Lens recorded for a request, grouped by SQL shape')]
class LensQueriesCommand extends Command
{
    protected $signature = 'lens:queries
        {id=latest : A request id from lens:requests, or "latest"}
        {--shape= : Show one shape (its number in the list) with its code and trace}
        {--explain : With --shape, run EXPLAIN on it and list the table\'s indexes}
        {--full : Print the whole SQL instead of cutting long statements}';

    public function handle(): int
    {
        if (Worktree::warnLensOff($this)) {
            return self::FAILURE;
        }

        $id = is_string($this->argument('id')) ? $this->argument('id') : 'latest';
        $record = LensInspector::find($id);
        if ($record === null) {
            $this->components->error(LensInspector::notFound($id));

            return self::FAILURE;
        }

        $summary = is_array($record['summary'] ?? null) ? $record['summary'] : [];
        $shapes = LensBaselines::shapes(
            is_array($record['payloads'] ?? null) ? $record['payloads'] : [],
            is_array($summary['overflow_shapes'] ?? null) ? $summary['overflow_shapes'] : []
        );
        usort($shapes, fn (array $a, array $b): int => [$b['count'], $b['ms']] <=> [$a['count'], $a['ms']]);

        $this->renderSummaryLine($record, $shapes);

        $pick = $this->option('shape');
        if (is_string($pick)) {
            return $this->renderPickedShape($record, $shapes, $pick);
        }

        $this->renderShapesList($shapes, LensQueryShapes::slowest(is_array($record['payloads'] ?? null) ? $record['payloads'] : []));
        $recordId = is_string($record['id'] ?? null) ? $record['id'] : $id;
        $this->line('Next: php artisan lens:queries '.$recordId.' --shape=N --explain');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  list<array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, payload: ?string}>  $shapes
     */
    private function renderSummaryLine(array $record, array $shapes): void
    {
        $snapshot = LensBaselines::snapshot($record);
        $method = is_string($record['method'] ?? null) ? $record['method'] : '';
        $path = is_string($record['path'] ?? null) ? $record['path'] : '';
        $status = is_scalar($snapshot['status']) ? (string) $snapshot['status'] : '';

        $this->line(sprintf(
            '%s %s · %s · %s ms · %d queries in %d %s · N+1 ×%d · %s%s',
            $method,
            $path,
            $status,
            (string) round(LensInspector::number($snapshot['duration_ms']), 1),
            (int) LensInspector::number($snapshot['queries']),
            count($shapes),
            count($shapes) === 1 ? 'shape' : 'shapes',
            (int) LensInspector::number($snapshot['n_plus_one']),
            LensCompare::gitLabel($record['git'] ?? null),
            ($record['cold'] ?? false) === true ? ' · first run after a commit change (cold)' : ''
        ));
    }

    private function slowQueryMs(): float
    {
        $configured = Config::get('lens.slow_query_ms', 100);

        return is_numeric($configured) && $configured > 0 ? (float) $configured : 100.0;
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  list<array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, payload: ?string}>  $shapes
     */
    private function renderPickedShape(array $record, array $shapes, string $pick): int
    {
        $shape = $shapes[(int) $pick - 1] ?? null;
        if ($shape === null) {
            $this->components->error("No shape {$pick}: this request has ".count($shapes).'.');

            return self::FAILURE;
        }

        return $this->detail($record, $shape);
    }

    /**
     * @param  list<array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, payload: ?string}>  $shapes
     * @param  array<string, float>  $slowest
     */
    private function renderShapesList(array $shapes, array $slowest): void
    {
        $this->newLine();
        $full = $this->option('full') === true;

        foreach ($shapes as $i => $shape) {
            $this->line(sprintf(
                '#%d  ×%d  %s ms%s  %s',
                $i + 1,
                $shape['count'],
                $shape['ms'],
                LensQueryShapes::flags($shape, $slowest[$shape['sql']] ?? 0.0, $this->slowQueryMs()),
                $shape['file'] === null ? '(past the cap: counted, not kept)' : LensInspector::relative($shape['file']).':'.$shape['line']
            ));
            $this->line('    '.($full ? $shape['sql'] : mb_strimwidth($shape['sql'], 0, 160, '…')));
        }

        $this->newLine();
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  array{sql: string, count: int, ms: float, n_plus_one: bool, file: ?string, line: ?int, payload: ?string}  $shape
     */
    private function detail(array $record, array $shape): int
    {
        $query = $shape['payload'] === null ? null : LensInspector::queryBody($record, $shape['payload']);

        $this->newLine();
        $this->line("Shape: ×{$shape['count']}, {$shape['ms']} ms".($shape['n_plus_one'] ? ', N+1 (same SQL, different values)' : ''));
        $this->line($shape['sql']);

        if ($query === null) {
            $this->line('Past the cap: Lens counted these without keeping their SQL or source.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->line('Example: '.LensInspector::sqlOf($query));
        $this->renderSnippet($shape['file'], $shape['line']);
        $this->renderTrace(is_array($query['trace'] ?? null) ? $query['trace'] : []);

        if ($this->option('explain') === true) {
            $this->newLine();
            foreach (LensCompare::plan($query) as $line) {
                $this->line($line);
            }
        }

        return self::SUCCESS;
    }

    private function renderSnippet(?string $file, ?int $line): void
    {
        $snippet = LensInspector::snippet($file, $line);
        if ($snippet === null) {
            return;
        }

        $this->newLine();
        $this->line("Runs from {$snippet['file']}:{$snippet['line']}:");
        foreach (explode("\n", $snippet['code']) as $i => $codeLine) {
            $n = $snippet['start'] + $i;
            $this->line(str_pad((string) $n, 4, ' ', STR_PAD_LEFT).($n === $snippet['line'] ? ' > ' : '   ').$codeLine);
        }
    }

    /** @param array<mixed> $trace */
    private function renderTrace(array $trace): void
    {
        if ($trace === []) {
            return;
        }

        $this->newLine();
        $this->line('Trace:');
        foreach ($trace as $frame) {
            if (is_array($frame) && is_string($frame['file'] ?? null)) {
                $this->line('  '.LensInspector::relative($frame['file']).':'.(is_int($frame['line'] ?? null) ? $frame['line'] : ''));
            }
        }
    }
}
