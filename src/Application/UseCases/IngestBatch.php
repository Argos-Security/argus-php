<?php

namespace Argos\Application\UseCases;

use Argos\Application\Services\ResponseInterpreter;
use Argos\Domain\Caching\BlocklistCache;
use Argos\Domain\Configuration\ArgosConfig;
use Argos\Domain\Errors\ArgosCircuitOpenError;
use Argos\Domain\Events\EventNormalizer;
use Argos\Domain\Models\Event;
use Argos\Domain\Models\Verdict;
use Argos\Domain\Resilience\CircuitBreaker;
use Argos\Domain\Validation\MetadataValidator;
use Argos\Ports\Outbound\Diagnostics;
use Argos\Ports\Outbound\NullDiagnostics;
use Argos\Ports\Outbound\Transport;
use Argos\Ports\Outbound\TransportRequest;

class IngestBatch
{
    public function __construct(
        private readonly ArgosConfig     $config,
        private readonly Transport       $transport,
        private readonly CircuitBreaker  $breaker,
        private readonly ?BlockEntity    $block = null,
        private readonly ?BlocklistCache $cache = null,
        private readonly ?Diagnostics    $diag = null,
    ) {}

    public function execute(array $payloads, ?array $metadatas = null): array
    {
        if ($this->breaker->isOpen()) throw new ArgosCircuitOpenError();

        $packets = array_map(function ($p, $m) {
            $meta = EventNormalizer::normalize($p, $m, $this->config->environmentId);
            MetadataValidator::validate($meta);
            return [
                'payload'  => (object) EventNormalizer::normalizePayload($p, $meta),
                'metadata' => (object) $meta,
            ];
        }, $payloads, $metadatas ?? array_fill(0, count($payloads), []));

        $res = $this->transport->send(new TransportRequest(
            method: 'POST',
            endpoint: '/api/v1/ingest/batch',
            body: ['events' => $packets],
        ));
        if ($res->isSuccess()) $this->breaker->recordSuccess();

        $data = ResponseInterpreter::interpret($res);
        $events = (isset($data['events']) && is_array($data['events'])) ? $data['events'] : [];

        return array_map(function ($e, $p, $packet) {
            $e = is_array($e) ? $e : [];
            $e['payload'] = $p;
            $event = Event::fromArray($e);

            if ($this->config->autoBlockOnBlock && Verdict::isBlock($event->signal)) {
                $meta = (array) $packet['metadata'];
                $ip   = $meta['client_ip'] ?? null;
                $env  = $meta['env_id'] ?? null;
                if ($ip && $env) {
                    $reason = 'Auto-blocked: BLOCK batch verdict';
                    $this->cache?->set('ip:' . $ip, ['blocked' => true, 'reason' => $reason]);
                    try {
                        $this->block?->blockIp($ip, $env, $reason);
                    } catch (\Exception $err) {
                        ($this->diag ?? new NullDiagnostics())->error(
                            'Batch auto-block failed for IP ' . $ip . ': ' . $err->getMessage()
                        );
                    }
                }
            }
            return $event;
        }, $events, $payloads, $packets);
    }
}
