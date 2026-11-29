<?php

namespace Lagdo\DbAdmin\Support\Service\Export\FlySystem;

class AdapterStream
{
    /**
     * @param mixed $handle
     * @param array $options
     */
    public function __construct(public readonly mixed $handle,
        public readonly array $options = [])
    {}
}
