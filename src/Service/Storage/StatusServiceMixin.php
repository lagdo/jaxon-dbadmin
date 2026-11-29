<?php

namespace Lagdo\DbAdmin\Support\Service\Storage;

use DateTime;

use function round;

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
}
