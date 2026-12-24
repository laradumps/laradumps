<?php

namespace LaraDumps\LaraDumps\Lens;

use PHPUnit\Event\Code\{Test, TestMethod, Throwable as TestThrowable};
use PHPUnit\Event\Test\{Errored, ErroredSubscriber, Failed, FailedSubscriber, Finished, FinishedSubscriber, PreparationStarted, PreparationStartedSubscriber, Prepared, PreparedSubscriber};
use PHPUnit\Runner\Extension\{Extension, Facade, ParameterCollection};
use PHPUnit\TextUI\Configuration\Configuration;

final class LensTests implements Extension
{
    private const string APP_FRAME = '/^(?!.*[\/\\\\]vendor[\/\\\\])(.+):(\d+)$/m';

    /** @var null|array{record: string, name: string, file: string, line: int, status: int, error: string} */
    private static ?array $capture = null;

    /** @var null|array{float, int} */
    private static ?array $preparing = null;

    private static ?string $directory = null;

    private static bool $keepPassed = false;

    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        Lens::recordTests();
        self::$keepPassed = $parameters->has('all') && filter_var($parameters->get('all'), FILTER_VALIDATE_BOOLEAN);

        $facade->registerSubscribers(
            new class() implements PreparationStartedSubscriber
            {
                public function notify(PreparationStarted $event): void
                {
                    LensTests::prepare();
                }
            },
            new class() implements PreparedSubscriber
            {
                public function notify(Prepared $event): void
                {
                    LensTests::start($event->test());
                }
            },
            new class() implements FailedSubscriber
            {
                public function notify(Failed $event): void
                {
                    LensTests::failed($event->test(), $event->throwable());
                }
            },
            new class() implements ErroredSubscriber
            {
                public function notify(Errored $event): void
                {
                    LensTests::failed($event->test(), $event->throwable());
                }
            },
            new class() implements FinishedSubscriber
            {
                public function notify(Finished $event): void
                {
                    LensTests::finish();
                }
            },
        );
    }

    public static function prepare(): void
    {
        self::$preparing = [microtime(true), hrtime(true)];
    }

    public static function start(Test $test, ?float $startedAt = null, ?int $startHrtime = null): void
    {
        self::$preparing = null;

        if (Lens::recording() || ! Lens::debug()) {
            return;
        }

        self::$directory = LensStore::directory();
        $record = bin2hex(random_bytes(8));
        Lens::begin($record, $startedAt, $startHrtime);
        [$file, $line] = self::sourceOf($test);
        self::$capture = ['record' => $record, 'name' => self::nameOf($test), 'file' => $file, 'line' => $line, 'status' => 0, 'error' => ''];
    }

    public static function failed(Test $test, TestThrowable $throwable): void
    {
        if (self::$preparing === null) {
            self::outcome(500, $throwable);

            return;
        }

        self::start($test, ...self::$preparing);
        self::outcome(500, $throwable, setup: true);
        self::finish();
    }

    public static function outcome(int $status, ?TestThrowable $throwable = null, bool $setup = false): void
    {
        if (self::$capture === null || self::$capture['status'] === 500) {
            return;
        }

        self::$capture['status'] = $status;
        self::$capture['error'] = $throwable?->message() ?? '';

        $trace = $throwable?->stackTrace() ?? '';
        $found = preg_match('/^('.preg_quote(self::$capture['file'], '/').'):(\d+)$/m', $trace, $match) === 1
            || ($setup && preg_match(self::APP_FRAME, $trace, $match) === 1);

        if ($found) {
            self::$capture['file'] = $match[1];
            self::$capture['line'] = (int) $match[2];
        }
    }

    public static function finish(): void
    {
        $capture = self::$capture;
        self::$capture = null;

        if ($capture === null) {
            return;
        }

        $pending = Lens::end();

        if ($pending === null || ($capture['status'] !== 500 && ! self::$keepPassed)) {
            return;
        }

        LensStore::appendBackend([
            'id' => $capture['record'],
            'kind' => 'test',
            'method' => 'TEST',
            'path' => $capture['name'],
            'route' => LensInspector::relative($capture['file']).($capture['line'] > 0 ? ':'.$capture['line'] : ''),
            'status' => $capture['status'] === 500 ? 500 : 200,
            'duration_ms' => round((hrtime(true) - $pending['start_hrtime']) / 1e6, 2),
            'started_at' => $pending['started_at'],
            'exception' => $capture['error'],
            'payloads' => $pending['payloads'],
            'dropped' => $pending['dropped'],
            'summary' => $pending['summary'],
        ], self::$directory);
    }

    /** @api */
    public static function keepPassed(bool $on = true): void
    {
        self::$keepPassed = $on;
    }

    /** @return array{string, int} */
    private static function sourceOf(Test $test): array
    {
        if (! $test instanceof TestMethod) {
            return [$test->file(), 0];
        }

        $file = property_exists($test->className(), '__filename')
            ? (new \ReflectionProperty($test->className(), '__filename'))->getValue()
            : null;

        if (is_string($file)) {
            return [$file, 0];
        }

        return [$test->file(), $test->line()];
    }

    private static function nameOf(Test $test): string
    {
        if (! $test instanceof TestMethod) {
            return $test->name();
        }

        $tail = strrchr('\\'.$test->className(), '\\');
        $class = substr(is_string($tail) && $tail !== '' ? $tail : $test->className(), 1);

        return $class.' › '.$test->testDox()->prettifiedMethodName();
    }
}
