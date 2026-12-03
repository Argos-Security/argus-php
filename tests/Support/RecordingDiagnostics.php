<?php

namespace Argos\Tests\Support;

use Argos\Ports\Outbound\Diagnostics;

class RecordingDiagnostics implements Diagnostics
{
    /** @var string[] */ public array $info = [];
    /** @var string[] */ public array $warn = [];
    /** @var string[] */ public array $error = [];

    public function info(string $message): void  { $this->info[] = $message; }
    public function warn(string $message): void  { $this->warn[] = $message; }
    public function error(string $message): void { $this->error[] = $message; }
}
