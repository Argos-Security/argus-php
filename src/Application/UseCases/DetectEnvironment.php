<?php

namespace Argos\Application\UseCases;

use Argos\Application\Services\ResponseInterpreter;
use Argos\Domain\Configuration\ArgosConfig;
use Argos\Ports\Outbound\Diagnostics;
use Argos\Ports\Outbound\Transport;
use Argos\Ports\Outbound\TransportRequest;

/**
 * Best-effort env_id detection via `GET /api/v1/me`. Mutates the config
 * struct in place when successful.
 */
class DetectEnvironment
{
    public function __construct(
        private readonly Transport   $transport,
        private readonly ArgosConfig $config,
        private readonly Diagnostics $diag,
    ) {}

    public function execute(): bool
    {
        if (!empty($this->config->environmentId)) return true;
        try {
            $res = $this->transport->send(new TransportRequest(method: 'GET', endpoint: '/api/v1/me'));
            if (!$res->isSuccess()) return false;
            $data = ResponseInterpreter::interpret($res);
            if (!empty($data['environment_id'])) {
                $this->config->environmentId = $data['environment_id'];
                $this->diag->info('Auto-detected environment_id: ' . $data['environment_id']);
                return true;
            }
        } catch (\Exception $e) {
            $this->diag->warn('Could not auto-detect environment_id: ' . $e->getMessage());
        }
        return false;
    }
}
