<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

#[\AllowDynamicProperties]
final class LensEnvFileWrapper
{
    /** @var resource */
    private $handle;

    private static bool $installed = false;

    public static function install(): void
    {
        if (self::$installed) {
            return;
        }

        if (@stream_wrapper_unregister('file') && @stream_wrapper_register('file', self::class)) {
            self::$installed = true;

            return;
        }

        @stream_wrapper_restore('file');
    }

    public static function uninstall(): void
    {
        if (self::$installed) {
            self::$installed = false;
            @stream_wrapper_restore('file');
        }
    }

    public static function denied(string $path): bool
    {
        $path = str_starts_with($path, 'file://') ? substr($path, 7) : $path;
        if (self::isEnvName($path)) {
            return true;
        }

        $real = self::native(static fn (): string|false => @realpath($path));

        return is_string($real) && self::isEnvName($real);
    }

    private static function isEnvName(string $path): bool
    {
        return preg_match('/^\.env(\..*)?$/i', basename(str_replace('\\', '/', $path))) === 1;
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $call
     * @return T
     */
    private static function native(\Closure $call): mixed
    {
        if (! self::$installed) {
            return $call();
        }

        @stream_wrapper_restore('file');

        try {
            return $call();
        } finally {
            @stream_wrapper_unregister('file');
            @stream_wrapper_register('file', self::class);
        }
    }

    public function stream_open(string $path, string $mode, int $options): bool
    {
        if (self::denied($path)) {
            return false;
        }

        $usePath = (bool) ($options & STREAM_USE_PATH);
        $handle = self::native(static fn (): mixed => @fopen($path, $mode, $usePath));
        if (! is_resource($handle)) {
            return false;
        }

        $this->handle = $handle;

        return true;
    }

    public function stream_read(int $count): string|false
    {
        return fread($this->handle, max(1, $count));
    }

    public function stream_write(string $data): int|false
    {
        return fwrite($this->handle, $data);
    }

    public function stream_close(): void
    {
        fclose($this->handle);
    }

    public function stream_eof(): bool
    {
        return feof($this->handle);
    }

    public function stream_flush(): bool
    {
        return fflush($this->handle);
    }

    public function stream_seek(int $offset, int $whence): bool
    {
        return fseek($this->handle, $offset, $whence) === 0;
    }

    public function stream_tell(): int|false
    {
        return ftell($this->handle);
    }

    /** @return array<int|string, int>|false */
    public function stream_stat(): array|false
    {
        return fstat($this->handle);
    }

    public function stream_lock(int $operation): bool
    {
        return flock($this->handle, $operation & 7);
    }

    public function stream_truncate(int $size): bool
    {
        return ftruncate($this->handle, max(0, $size));
    }

    public function stream_set_option(): bool
    {
        return false;
    }

    /** @return resource */
    public function stream_cast(): mixed
    {
        return $this->handle;
    }

    public function stream_metadata(string $path, int $option, mixed $value): bool
    {
        return ! self::denied($path) && self::native(static fn (): bool => self::meta($path, $option, $value));
    }

    private static function meta(string $path, int $option, mixed $value): bool
    {
        if ($option === STREAM_META_TOUCH) {
            $times = is_array($value) ? array_values(array_filter($value, is_int(...))) : [];

            return @touch($path, $times[0] ?? null, $times[1] ?? null);
        }

        if ($option === STREAM_META_ACCESS) {
            return is_int($value) && @chmod($path, $value);
        }

        if (! is_int($value) && ! is_string($value)) {
            return false;
        }

        return in_array($option, [STREAM_META_OWNER, STREAM_META_OWNER_NAME], true) ? @chown($path, $value) : @chgrp($path, $value);
    }

    /** @return array<int|string, int>|false */
    public function url_stat(string $path, int $flags): array|false
    {
        if (self::denied($path)) {
            return false;
        }

        $link = (bool) ($flags & STREAM_URL_STAT_LINK);

        return self::native(static fn (): array|false => $link ? @lstat($path) : @stat($path));
    }

    public function unlink(string $path): bool
    {
        return ! self::denied($path) && self::native(static fn (): bool => @unlink($path));
    }

    public function rename(string $from, string $to): bool
    {
        return ! self::denied($from) && ! self::denied($to) && self::native(static fn (): bool => @rename($from, $to));
    }

    public function mkdir(string $path, int $mode, int $options): bool
    {
        $recursive = (bool) ($options & STREAM_MKDIR_RECURSIVE);

        return self::native(static fn (): bool => @mkdir($path, $mode, $recursive));
    }

    public function rmdir(string $path): bool
    {
        return self::native(static fn (): bool => @rmdir($path));
    }

    public function dir_opendir(string $path): bool
    {
        $handle = self::native(static fn (): mixed => @opendir($path));
        if (! is_resource($handle)) {
            return false;
        }

        $this->handle = $handle;

        return true;
    }

    public function dir_readdir(): string|false
    {
        return readdir($this->handle);
    }

    public function dir_rewinddir(): bool
    {
        rewinddir($this->handle);

        return true;
    }

    public function dir_closedir(): bool
    {
        closedir($this->handle);

        return true;
    }
}
