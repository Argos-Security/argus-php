<?php

namespace Argos\Application\UseCases;

use Argos\Application\Services\ResponseInterpreter;
use Argos\Domain\Configuration\ArgosConfig;
use Argos\Domain\Errors\ArgosCircuitOpenError;
use Argos\Domain\Events\EventNormalizer;
use Argos\Domain\Models\Event;
use Argos\Domain\Resilience\CircuitBreaker;
use Argos\Domain\Validation\MetadataValidator;
use Argos\Ports\Outbound\Transport;
use Argos\Ports\Outbound\TransportRequest;

class IngestBatch
{
    public function __construct(
        private readonly ArgosConfig    $config,
        private readonly Transport      $transport,
        private readonly CircuitBreaker $breaker,
    ) {}

    public function execute(array $payloads, ?array $metadatas = null): array
    {
        if ($this->breaker->isOpen()) throw new ArgosCircuitOpenError();

        $packets = array_map(function ($p, $m) {
            $meta = EventNormalizer::normalize($p, $m, $this->config->environmentId);
            MetadataValidator::validate($meta);
            return ['payload' => (object) $p, 'metadata' => (object) $meta];
        }, $payloads, $metadatas ?? array_fill(0, count($payloads), []));

        $res = $this->transport->send(new TransportRequest(
            method: 'POST',
            endpoint: '/api/v1/ingest/batch',
            body: ['events' => $packets],
        ));
        if ($res->isSuccess()) $this->breaker->recordSuccess();

        $data = ResponseInterpreter::interpret($res);
        $events = $data['events'] ?? $data ?? [];
        return array_map(function ($e, $p) {
            $e['payload'] = $p;
            return Event::fromArray(is_array($e) ? $e : []);
        }, $events, $payloads);
    }
}
