<?php

namespace Lagdo\DbAdmin\Support\Service\Export\FlySystem;

use Lagdo\DbAdmin\Support\Service\Export\ExportOptions;

// use function base64_encode;
// use function hash_final;
// use function hash_init;
// use function hash_update;
use function strlen;

/**
 * Provide options to write a stream to an AWS S3 storage with FlySystem.
 */
class AwsS3StorageAdapter extends AbstractAdapter
{
    /**
     * @inheritDoc
     */
    public function prepareStream(ExportOptions $options): AdapterStream
    {
        // The AWS S3 storage requires the content to be hashed.
        // $md5Ctx = hash_init('md5');
        // $sha256Ctx = hash_init('sha256');
        $options->totalSize = 0;
        foreach ($this->outputs() as $output) {
            $options->totalSize += strlen($output);
            // hash_update($md5Ctx, $output);
            // hash_update($sha256Ctx, $output);

            // Update the status
            $this->reportStatus();
        }

        return new AdapterStream($this->openStream($options->totalSize), [
            // The Multipart Upload is always used, so there's no need to compute the hashes.
            'mup_threshold' => 0,
            'mimetype' => $options->contentType,
            'ContentLength' => $options->totalSize,
            // 'ContentMD5' => base64_encode(hash_final($md5Ctx, true)),
            // 'ContentSHA256' => hash_final($sha256Ctx),
        ]);
    }
}
