<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Commands;

use LaraDumps\LaraDumps\Lens\{LensWatchFeed, LensWatchFrame, LensWatchScreen};
use Laravel\Prompts\Terminal;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'lens:watch', description: 'Watch what LaraDumps Lens records, live: requests, queries, jobs and dumps')]
class LensWatchCommand extends LensReadCommand
{
    protected $signature = 'lens:watch
        {--lines : Print one line per request instead of the full screen (the default when the output is not a terminal, as in php artisan dev)}
        {--once : Print what is new once and exit}
        {--interval=500 : How often to read the store, in milliseconds}';

    protected function read(): int
    {
        $interval = max(100, (int) (is_numeric($this->option('interval')) ? $this->option('interval') : 500));

        if ($this->option('lines') === true || $this->option('once') === true || PHP_OS_FAMILY === 'Windows' || ! $this->input->isInteractive() || ! stream_isatty(STDIN) || ! stream_isatty(STDOUT)) {
            return $this->lines($interval, $this->option('once') === true);
        }

        return $this->fullScreen($interval);
    }

    private function lines(int $interval, bool $once): int
    {
        $seen = [];
        $signature = '-';
        $this->line('<fg=magenta>LaraDumps Lens</> is watching. Each request shows here; open one with php artisan lens:context {id}.');

        do {
            $lines = LensWatchFeed::changed($signature) ? LensWatchFeed::fresh($seen) : [];
            error_clear_last();
            foreach ($lines as $line) {
                $this->line($line);
            }

            if (error_get_last() !== null) {
                return self::SUCCESS;
            }

            if (! $once) {
                usleep($interval * 1000);
            }
        } while (! $once);

        return self::SUCCESS;
    }

    private function fullScreen(int $interval): int
    {
        $terminal = new Terminal();
        $screen = new LensWatchScreen(LensWatchFeed::snapshot(...));
        $frame = new LensWatchFrame($screen);
        $title = config('app.name');

        $terminal->setTty('-icanon -isig -echo');
        $this->output->write("\e[?1049h\e[?25l", false, OutputInterface::OUTPUT_RAW);

        try {
            $this->loop($terminal, $screen, $frame, is_string($title) ? $title : 'Laravel', $interval);
        } finally {
            $this->output->write("\e[?25h\e[?1049l", false, OutputInterface::OUTPUT_RAW);
            $terminal->restoreTty();
        }

        return self::SUCCESS;
    }

    private function loop(Terminal $terminal, LensWatchScreen $screen, LensWatchFrame $frame, string $title, int $interval): void
    {
        $nextRead = 0.0;
        $previous = '';
        $key = '';

        do {
            if (microtime(true) >= $nextRead) {
                $screen->refreshIfChanged();
                $nextRead = microtime(true) + $interval / 1000;
            }

            $terminal->initDimensions();
            $current = $frame->render($terminal->cols(), $terminal->lines(), $title);
            if ($current !== $previous) {
                $this->output->write($current, false, OutputInterface::OUTPUT_RAW);
                $previous = $current;
            }

            if ($screen->copy !== null) {
                // OSC 52: the terminal puts the text on the clipboard, also over SSH.
                $this->output->write("\e]52;c;".base64_encode($screen->copy)."\x07", false, OutputInterface::OUTPUT_RAW);
                $screen->copy = null;
            }

            $key = $this->readKey();
        } while ($key === '' || $screen->key($key));
    }

    private function readKey(): string
    {
        $read = [STDIN];
        $write = null;
        $except = null;

        if (@stream_select($read, $write, $except, 0, 150000) < 1) {
            return '';
        }

        $key = fread(STDIN, 1024);

        return is_string($key) ? $key : '';
    }
}
