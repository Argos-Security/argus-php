<?php

namespace Argos\Application\UseCases;

use Argos\Application\Services\ResponseInterpreter;
use Argos\Application\Services\SpecValidationService;
use Argos\Domain\Caching\BlocklistCache;
use Argos\Domain\Configuration\ArgosConfig;
use Argos\Domain\Errors\ArgosCircuitOpenError;
use Argos\Domain\Events\EventNormalizer;
use Argos\Domain\Models\Event;
use Argos\Domain\Models\Verdict;
use Argos\Domain\Resilience\CircuitBreaker;
use Argos\Domain\Validation\MetadataValidator;
use Argos\Ports\Outbound\Diagnostics;
use Argos\Ports\Outbound\Transport;
use Argos\Ports\Outbound\TransportRequest;

/**
 * Single responsibility: ingest one event. Composes normalize → validate
 * → spec validation → transport → optional auto-block.
 */
class IngestEvent
{
    public function __construct(
        private readonly ArgosConfig           $config,
        private readonly Transport             $transport,
        private readonly SpecValidationService $spec,
        private readonly BlocklistCache        $cache,
        private readonly CircuitBreaker        $breaker,
        private readonly BlockEntity           $block,
        private readonly Diagnostics           $diag,
    ) {}

    public function execute(array $payload, ?array $metadata = null): Event
    {
        if ($this->breaker->isOpen()) {
            throw new ArgosCircuitOpenError();
        }

        $meta = EventNormalizer::normalize($payload, $metadata, $this->config->environmentId);
        MetadataValidator::validate($meta);
        // Normalise flat ergonomic events into the v2 parser shape before the
        // request leaves the process; reject client-side when impossible.
        $apiPayload = EventNormalizer::normalizePayload($payload, $meta);
        $this->attachSpecValidation($payload, $meta);

        $res = $this->transport->send(new TransportRequest(
            method: 'POST',
            endpoint: '/api/v1/ingest',
            body: ['payload' => (object) $apiPayload, 'metadata' => (object) $meta],
        ));

        if ($res->isSuccess()) {
            $this->breaker->recordSuccess();
        } elseif ($res->status >= 500) {
            // Feed the breaker so repeated gateway outages open the circuit.
            $this->breaker->recordFailure();
        }

        $data = ResponseInterpreter::interpretIngest($res);
        $data['payload'] = $payload;
        $event = Event::fromArray($data);

        if ($this->config->autoBlockOnBlock && Verdict::isBlock($event->signal)) {
            $ip  = $meta['client_ip'] ?? null;
            $env = $meta['env_id']    ?? null;
            if ($ip && $env) {
                $this->cache->set('ip:' . $ip, ['blocked' => true, 'reason' => 'Auto-blocked: BLOCK verdict']);
                try {
                    $this->block->blockIp($ip, $env, 'Auto-blocked: BLOCK verdict');
                } catch (\Exception $e) {
                    $this->diag->error('Auto-block failed for IP ' . $ip . ': ' . $e->getMessage());
                }
            }
        }
        return $event;
    }

    private function attachSpecValidation(array $payload, array &$meta): void
    {
        $method = $payload['event']['method'] ?? null;
        $path   = $payload['event']['path']   ?? null;
        if (!$method || !$path) return;

        // Middleware may pass stdClass for empty headers/query (forces JSON
        // object encoding on the wire). Normalize back to array for validation.
        $headers = (array) ($payload['data']['headers'] ?? []);
        $query   = (array) ($payload['data']['query']   ?? []);
        $body    = $payload['data']['body']    ?? null;

        try {
            $result = $this->spec->validate($method, $path, $headers, $query, $body);
            if ($result !== null) {
                $meta['sdk_validation'] = json_encode($result);
            }
        } catch (\Exception $e) {
            $this->diag->warn('Event local validation error: ' . $e->getMessage());
        }
    }
}
