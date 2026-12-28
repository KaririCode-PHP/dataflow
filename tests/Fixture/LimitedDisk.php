<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Fixture;

/**
 * Stream wrapper `limited://` over real files that takes at most $capacity bytes per file, as a
 * disk that fills up: a write that does not fit stores what fits and reports that count.
 */
final class LimitedDisk
{
    public static int $capacity = \PHP_INT_MAX;

    /** Whether a file can be cut back; a disk that also refuses this leaves the cut line. */
    public static bool $truncates = true;

    public static bool $flushes = true;

    /** @var resource|null */
    public $context;

    /** @var resource */
    private $file;

    public static function register(int $capacity): void
    {
        self::$capacity  = $capacity;
        self::$truncates = true;
        self::$flushes   = true;
        in_array('limited', stream_get_wrappers(), true) || stream_wrapper_register('limited', self::class);
    }

    public static function unregister(): void
    {
        stream_wrapper_unregister('limited');
    }

    public function stream_open(string $path, string $mode): bool
    {
        $file = @fopen(self::real($path), $mode);

        if ($file === false) {
            return false;
        }

        $this->file = $file;

        return true;
    }

    public function stream_write(string $data): int
    {
        return (int) fwrite($this->file, substr($data, 0, max(0, self::$capacity - fstat($this->file)['size'])));
    }

    public function stream_read(int $count): string
    {
        return (string) fread($this->file, $count);
    }

    public function stream_truncate(int $size): bool
    {
        return self::$truncates && ftruncate($this->file, $size);
    }

    public function stream_seek(int $offset, int $whence): bool
    {
        return fseek($this->file, $offset, $whence) === 0;
    }

    public function stream_tell(): int
    {
        return (int) ftell($this->file);
    }

    public function stream_eof(): bool
    {
        return feof($this->file);
    }

    public function stream_flush(): bool
    {
        return self::$flushes && fflush($this->file);
    }

    public function stream_close(): void
    {
        fclose($this->file);
    }

    /** @return array<array-key, int> */
    public function stream_stat(): array
    {
        return fstat($this->file) ?: [];
    }

    /** @return array<array-key, int>|false */
    public function url_stat(string $path): array|false
    {
        clearstatcache();

        return @stat(self::real($path));
    }

    private static function real(string $path): string
    {
        return substr($path, strlen('limited://'));
    }
}
