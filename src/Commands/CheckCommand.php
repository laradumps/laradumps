<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Commands;

use Illuminate\Console\Command;
use LaraDumps\LaraDumps\Support\Worktree;
use LaraDumps\LaraDumpsCore\Actions\Config;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'ds:check', description: 'Check laradumps.yaml, the desktop app connection and Lens')]
class CheckCommand extends Command
{
    protected $signature = 'ds:check';

    public function handle(): int
    {
        $exists = Config::exists();
        $this->components->twoColumnDetail('laradumps.yaml', $exists ? '<info>found</info> '.Config::path() : '<error>not found</error> run php artisan ds:init');

        $reached = $this->renderDesktopStatus();
        $this->renderWorktreeStatus();
        $this->renderLensStatus();

        $observers = array_filter(array_keys((array) Config::get('lens.observers', [])), fn (mixed $name): bool => is_string($name) && Config::lensObserver($name));
        $this->components->twoColumnDetail('Lens observers on', $observers !== [] ? implode(', ', $observers) : 'none');

        return $reached !== null ? self::SUCCESS : self::FAILURE;
    }

    private function renderDesktopStatus(): ?string
    {
        $host = Config::get('app.host', '127.0.0.1');
        $fallback = Config::get('app.fallback_host');
        $rawPort = Config::get('app.port', 9191);
        $port = is_scalar($rawPort) ? (string) $rawPort : '9191';
        $reached = null;

        foreach (array_filter([$host, $fallback], is_string(...)) as $candidate) {
            if ($candidate !== '' && @stream_socket_client("tcp://{$candidate}:{$port}", $code, $message, 0.5) !== false) {
                $reached = $candidate;
                break;
            }
        }

        $target = (is_string($host) ? $host : '127.0.0.1').':'.$port;
        $this->components->twoColumnDetail('Desktop app', $reached !== null ? "<info>answers</info> at {$reached}:{$port}" : "<error>no answer</error> at {$target}");

        return $reached;
    }

    private function renderWorktreeStatus(): void
    {
        if (! Worktree::linked(base_path())) {
            return;
        }

        $status = Worktree::allowed()
            ? '<info>on</info> '.Worktree::ENV.' is true'
            : '<comment>off</comment> only ds() calls are sent. Set '.Worktree::ENV.'=true in this worktree\'s .env to turn it on';

        $this->components->twoColumnDetail('Git worktree', $status);
    }

    private function renderLensStatus(): void
    {
        if (Worktree::off()) {
            $lens = '<comment>off</comment> git worktree';
        } elseif (config('app.debug') !== true) {
            $lens = '<comment>off</comment> APP_DEBUG is not true';
        } elseif (Config::get('lens.enabled', true) === false) {
            $lens = '<comment>off</comment> lens.enabled is false (laradumps.yaml or LARADUMPS_LENS)';
        } else {
            $hosts = array_filter((array) Config::get('lens.hosts', []), is_string(...));
            $lens = '<info>on</info> APP_DEBUG is true, lens.enabled is on, hosts: localhost, *.test, *.localhost'.($hosts !== [] ? ', '.implode(', ', $hosts) : '');
        }

        $this->components->twoColumnDetail('Lens', $lens);
    }
}
