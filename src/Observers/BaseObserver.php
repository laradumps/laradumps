<?php

namespace LaraDumps\LaraDumps\Observers;

use Closure;
use LaraDumps\LaraDumps\Lens\Lens;
use LaraDumps\LaraDumpsCore\Actions\Config;
use LaraDumps\LaraDumpsCore\Dispatcher\Capture;
use LaraDumps\LaraDumpsCore\Payloads\Payload;

class BaseObserver
{
    protected ?string $label = '';

    protected bool $enabled = false;

    protected bool $lensOnly = false;

    public function isEnabled(string $key): bool
    {
        if ($this->lensOnly) {
            return false;
        }

        if (! Config::observer($key)) {
            return $this->enabled;
        }

        return Config::observer($key);
    }

    public function shouldObserve(string $key): bool
    {
        return $this->isEnabled($key) || Lens::recording();
    }

    protected function lensWants(string $key): bool
    {
        return Config::offInTests() || Config::get("lens.observers.{$key}", true) !== false;
    }

    protected function timed(Closure $work): Closure
    {
        return static function (...$args) use ($work): void {
            if (! Lens::recording()) {
                $work(...$args);

                return;
            }

            $start = hrtime(true);
            try {
                $work(...$args);
            } finally {
                Lens::addOverhead(hrtime(true) - $start);
            }
        };
    }

    protected function capture(string $key, Payload $payload, Closure $send): void
    {
        if ($this->isEnabled($key)) {
            $send();

            return;
        }

        Capture::record(Capture::item($payload));
    }

    /** @api */
    public function enable(?string $label = ''): void
    {
        $this->label = $label;
        $this->enabled = true;
    }

    /** @api */
    public function disable(): void
    {
        $this->enabled = false;
    }
}
