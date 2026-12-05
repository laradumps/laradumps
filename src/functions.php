<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\View;
use LaraDumps\LaraDumps\LaraDumps;
use LaraDumps\LaraDumps\Payloads\{BladePayload, ModelPayload};
use Spatie\Backtrace\Backtrace;

if (! function_exists('dsBlade')) {
    function dsBlade(mixed $args): void
    {
        $frame = collect(debug_backtrace())
            ->filter(function (array $frame): bool {
                /** @var array $frame */
                return $frame['function'] === 'render' && $frame['class'] === View::class; // @phpstan-ignore-line
            })->first();

        /** @var BladeCompiler $blade
         * @phpstan-ignore-next-line */
        $blade = $frame['object'];
        $viewPath = $blade->getPath();

        $backtrace = Backtrace::create();
        $backtrace = $backtrace->applicationPath(appBasePath());
        $frame = app(LaraDumps::class)->parseFrame($backtrace);

        $frame = [
            'file' => $viewPath,
            'line' => data_get($frame, 'lineNumber'),
        ];

        $notificationId = Str::uuid()->toString();
        $laradumps = new LaraDumps(notificationId: $notificationId);

        if ($args instanceof Model) {
            $payload = new ModelPayload($args);
        } else {
            $payload = new BladePayload($args);
        }

        $payload->setFrame($frame);

        $laradumps->send($payload, withFrame: false);
    }
}
