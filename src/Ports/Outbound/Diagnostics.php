<?php

namespace Argos\Ports\Outbound;

/** Outbound port for diagnostics. */
interface Diagnostics
{
    public function info(string $message): void;
    public function warn(string $message): void;
    public function error(string $message): void;
}
