<?php

namespace Argos\Ports\Outbound;

class NullDiagnostics implements Diagnostics
{
    public function info(string $m): void  {}
    public function warn(string $m): void  {}
    public function error(string $m): void {}
}
