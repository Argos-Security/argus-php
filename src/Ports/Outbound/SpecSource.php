<?php

namespace Argos\Ports\Outbound;

/**
 * Outbound port: where the SDK obtains the OpenAPI document.
 * Implementations return `null` (not throw) when unavailable.
 */
interface SpecSource
{
    public function fetch(): ?string;
}
