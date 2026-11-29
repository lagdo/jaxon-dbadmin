<?php

namespace Lagdo\DbAdmin\Support\Service\Storage;

use Closure;
use Generator;

use function array_merge;
use function array_values;
use function ceil;
use function stream_context_get_options;
use function strlen;
use function substr;

/**
 * Turn a generator into a stream, for use with FlySystem.
 */
class GeneratorStream
{
    /**
     * A stream context resource.
     *
     * @var resource
     */
    public mixed $context;

    /**
     * @var Closure
     */
    private Closure $factory;

    /**
     * @var Generator
     */
    private Generator $generator;

    /**
     * @var Closure
     */
    private Closure $reporter;

    /**
     * @var string
     */
    private string $buffer = '';

    /**
     * @var int
     */
    private int $size;

    /**
     * @var int
     */
    private int $position = 0;

    public function stream_open(string $path, string $mode, int $options, ?string &$opened_path): bool
    {
        $context = stream_context_get_options($this->context);
        // The generator and closure was saved in the context in the call to fopen().
        $this->factory = $context['generator']['factory'];
        $this->reporter = $context['generator']['reporter'];
        $this->size = $context['generator']['size'];
        // Make the generator
        $this->generator = ($this->factory)();
        return true;
    }

    public function stream_read(int $count): string
    {
        while (strlen($this->buffer) < $count && $this->generator->valid()) {
            $this->buffer .= (string) $this->generator->current();
            $this->generator->next();
        }

        $chunk = substr($this->buffer, 0, $count);
        $this->buffer = substr($this->buffer, $count);

        $bytesRead = strlen($chunk);
        $this->position += $bytesRead;

        if ($bytesRead > 0) {
            ($this->reporter)($bytesRead);
        }

        return $chunk;
    }

    public function stream_tell(): int
    {
        return $this->position;
    }

//     public function stream_seek(int $offset, int $whence = SEEK_SET): bool
//     {
//         return false;
//     }

    public function stream_eof(): bool
    {
        return $this->buffer === '' && !$this->generator->valid();
    }

    public function stream_set_option(int $option, int $arg1, int $arg2): bool
    {
        return true;
    }

    public function stream_stat(): array
    {
        // Return a complete regular-file stat structure (mode 0100644 = S_IFREG | 0644)
        // right from the start so Guzzle caches the exact Content-Length immediately.
        $stat = [
            'dev' => 0,
            'ino' => 0,
            'mode' => 0100644,
            'nlink' => 1,
            'uid' => 0,
            'gid' => 0,
            'rdev' => 0,
            'size' => $this->size,
            'atime' => 0,
            'mtime' => 0,
            'ctime' => 0,
            'blksize' => 8192,
            'blocks' => (int)ceil($this->size / 512),
        ];

        return array_merge(array_values($stat), $stat);
    }

    public function stream_close(): void
    {
        $this->buffer = '';
        unset($this->generator, $this->factory, $this->reporter);
    }
}
