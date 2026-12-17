<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Commands;

use Illuminate\Console\Command;
use LaraDumps\LaraDumps\Lens\{LensContext, LensInspector};
use LaraDumps\LaraDumps\Support\Worktree;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'lens:context', description: 'Print what LaraDumps Lens recorded for a request as one Markdown report for an AI agent')]
class LensContextCommand extends Command
{
    protected $signature = 'lens:context
        {id=latest : A request id from lens:requests, or "latest"}
        {--item= : A payload id from the report: show that item first, in full}';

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

        $item = is_string($this->option('item')) && $this->option('item') !== '' ? $this->option('item') : null;
        $report = LensContext::render($record, $item);
        if ($report === null) {
            $this->components->error("No item {$item} in request {$id}.");

            return self::FAILURE;
        }

        $this->output->write($report);

        return self::SUCCESS;
    }
}
