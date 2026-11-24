<?php

namespace Lagdo\DbAdmin\Support\Service\Storage;

use Closure;
use Generator;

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

    public function stream_open(string $path, string $mode, int $options, ?string &$opened_path): bool
    {
        $context = stream_context_get_options($this->context);
        // The generator and closure was saved in the context in the call to fopen().
        $this->generator = $context['generator']['instance'];
        $this->reporter = $context['generator']['reporter'];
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

        // Report the size of the returned chunk.
        ($this->reporter)(strlen($chunk));

        return $chunk;
    }

    public function stream_eof(): bool
    {
        return $this->buffer === '' && !$this->generator->valid();
    }

    public function stream_stat(): array
    {
        return [];
    }
}
