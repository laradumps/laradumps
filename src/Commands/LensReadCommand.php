<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Commands;

use Illuminate\Console\Command;
use LaraDumps\LaraDumps\Support\Worktree;

/** A lens:* command that reads what Lens recorded. In a git worktree Lens records nothing, so it says why and exits 1. */
abstract class LensReadCommand extends Command
{
    final public function handle(): int
    {
        return Worktree::warnLensOff($this) ? self::FAILURE : $this->read();
    }

    abstract protected function read(): int;
}
