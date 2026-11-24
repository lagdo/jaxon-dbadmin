<?php

namespace Lagdo\DbAdmin\Support\Service\Storage;

use Closure;
use DateTime;
use Generator;

use function fopen;
use function in_array;
use function round;
use function stream_get_wrappers;
use function stream_wrapper_register;
use function stream_context_create;

trait StatusServiceMixin
{
    use StorageMixin;

    /**
     * @param array $date
     *
     * @return int
     */
    private function totalDuration(array $date): int
    {
        $format = self::DATETIME_FORMAT;
        $createTs = DateTime::createFromFormat($format, $date['create']);
        $updateTs = DateTime::createFromFormat($format, $date['update']);
        $seconds = $updateTs->getTimestamp() - $createTs->getTimestamp();
        $microseconds = (int)$updateTs->format('u') - (int)$createTs->format('u');
        return (int)round(($seconds * 1000) + ($microseconds / 1000));
    }

    /**
     * @param Generator $generator
     * @param Closure $reporter
     *
     * @return resource
     */
    private function openStream(Generator $generator, Closure $reporter): mixed
    {
        if (!in_array('generator', stream_get_wrappers(), true)) {
            stream_wrapper_register('generator', GeneratorStream::class);
        }

        // This context will be made available in the GeneratorStream class.
        $context = stream_context_create([
            'generator' => [
                'instance' => $generator,
                'reporter' => $reporter,
            ],
        ]);
        return fopen('generator://stream', 'rb', false, $context);
    }
}
