<?php

namespace LaraDumps\LaraDumps\Observers;

use LaraDumps\LaraDumps\LaraDumps;
use LaraDumps\LaraDumpsCore\Actions\Config;
use Symfony\Component\VarDumper\VarDumper;

class MultiDumpHandler
{
    protected array $handlers = [];

    public function dump(mixed $value): void
    {
        foreach ($this->handlers as $handler) {
            $handler($value);
        }
    }

    public function addHandler(callable $callable): self
    {
        $this->handlers[] = $callable;

        return $this;
    }

    public function resetHandlers(): void
    {
        $this->handlers = [];
    }
}

class DumpObserver
{
    protected static bool $registeredHandler = false;

    public function register(): void
    {
        $multiDumpHandler = new MultiDumpHandler();

        app()->singleton(MultiDumpHandler::class, fn (): MultiDumpHandler => $multiDumpHandler);

        if (! static::$registeredHandler) {
            static::$registeredHandler = true;

            $multiDumpHandler->resetHandlers();

            $originalHandler = VarDumper::setHandler(fn (mixed $args) => $multiDumpHandler->dump($args));

            if (is_callable($originalHandler) && $this->displayOriginalDump()) {
                $multiDumpHandler->addHandler($originalHandler);
            }

            $multiDumpHandler->addHandler(function (mixed $args): void {
                if ($this->isEnabled()) {
                    app(LaraDumps::class)->write($args);
                }
            });
        }
    }

    public function isEnabled(): bool
    {
        return Config::observer('dump');
    }

    public function displayOriginalDump(): bool
    {
        if (runningInTest()) {
            return true;
        }

        return (bool) Config::get('app.observers.original_dump', true);
    }
}
