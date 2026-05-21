<?php

namespace Argos\Ports\Outbound;

class ErrorLogDiagnostics implements Diagnostics
{
    public function info(string $m): void  { error_log('[Argos-SDK] '.$m); }
    public function warn(string $m): void  { error_log('[Argos-SDK] '.$m); }
    public function error(string $m): void { error_log('[Argos-SDK] '.$m); }
}
