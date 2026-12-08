<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Dotenv\Repository\{RepositoryBuilder, RepositoryInterface};
use Illuminate\Support\Env;

final class LensEnvGuard
{
    public const string MASK = '[env]';

    private const string SECRET_NAME = '/key|secret|passw|token|dsn|private|credential|salt|signature/i';

    private const string URL_PASSWORD = '#://[^:/@\s]+:([^@\s]+)@#';

    private static int $depth = 0;

    /** @var array<int|string, string>|null */
    private static ?array $masks = null;

    /**
     * @template T
     *
     * @param  \Closure(): T  $run
     * @return T
     */
    public static function fence(\Closure $run): mixed
    {
        if (self::$depth > 0) {
            return $run();
        }

        self::masks();
        self::$depth++;
        $env = $_ENV;
        $server = $_SERVER;
        $process = getenv();
        $repository = self::swapRepository(RepositoryBuilder::createWithNoAdapters()->immutable()->make());
        $_ENV = [];
        $_SERVER = array_diff_key($_SERVER, $env, $process);
        LensEnvFileWrapper::install();

        try {
            return $run();
        } finally {
            LensEnvFileWrapper::uninstall();
            $_ENV = $env;
            $_SERVER = $server;
            self::swapRepository($repository);
            self::$depth--;
        }
    }

    public static function scrub(string $text): string
    {
        $hits = [];
        foreach (self::masks() as $form => $mask) {
            if (str_contains($text, (string) $form)) {
                $hits[$form] = $mask;
            }
        }

        return $hits === [] ? $text : strtr($text, $hits);
    }

    public static function reset(): void
    {
        self::$masks = null;
    }

    /** @return array<int|string, string> */
    private static function masks(): array
    {
        if (self::$masks !== null) {
            return self::$masks;
        }

        $secrets = [];
        foreach ([$_ENV, $_SERVER, getenv()] as $source) {
            foreach ($source as $name => $value) {
                self::collect((string) $name, $value, $secrets);
            }
        }

        try {
            $config = function_exists('config') ? config()->all() : [];
            self::walk($config, $secrets);
        } catch (\Throwable) {
        }

        $masks = [];
        foreach (array_keys($secrets) as $secret) {
            foreach (self::forms((string) $secret) as $form) {
                $masks[$form] = self::MASK;
            }
        }

        return self::$masks = $masks;
    }

    /**
     * @param  array<mixed>  $config
     * @param  array<int|string, true>  $secrets
     */
    private static function walk(array $config, array &$secrets, int $depth = 0): void
    {
        if ($depth > 12) {
            return;
        }

        foreach ($config as $name => $value) {
            if (is_array($value)) {
                self::walk($value, $secrets, $depth + 1);
            } else {
                self::collect((string) $name, $value, $secrets);
            }
        }
    }

    /** @param  array<int|string, true>  $secrets */
    private static function collect(string $name, mixed $value, array &$secrets): void
    {
        if (! is_string($value)) {
            return;
        }

        if (self::worthMasking($value) && preg_match(self::SECRET_NAME, $name) === 1) {
            $secrets[$value] = true;
        }

        if (str_contains($value, '@') && preg_match(self::URL_PASSWORD, $value, $match) === 1 && self::worthMasking(rawurldecode($match[1]))) {
            $secrets[$match[1]] = true;
            $secrets[rawurldecode($match[1])] = true;
        }
    }

    private static function worthMasking(string $value): bool
    {
        if (strlen($value) < 8 || str_starts_with($value, '/') || preg_match('/^[a-z]:[\\\\\/]/i', $value) === 1) {
            return false;
        }

        $length = strlen($value);

        return $length >= 16 || (preg_match('/^[a-z_-]+$/i', $value) !== 1);
    }

    /** @return list<string> */
    private static function forms(string $secret): array
    {
        $forms = [$secret, htmlspecialchars($secret, ENT_QUOTES | ENT_SUBSTITUTE)];
        foreach ([$secret, $forms[1]] as $value) {
            foreach ([JSON_INVALID_UTF8_SUBSTITUTE, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE] as $flags) {
                $json = json_encode($value, $flags);
                if (is_string($json)) {
                    $forms[] = substr($json, 1, -1);
                }
            }
        }

        return array_values(array_unique($forms));
    }

    private static function swapRepository(?RepositoryInterface $next): ?RepositoryInterface
    {
        if (! class_exists(Env::class)) {
            return null;
        }

        $swap = \Closure::bind(static function (?RepositoryInterface $next): ?RepositoryInterface {
            $previous = Env::$repository;
            Env::$repository = $next;

            return $previous instanceof RepositoryInterface ? $previous : null;
        }, null, Env::class);

        return $swap($next);
    }
}
