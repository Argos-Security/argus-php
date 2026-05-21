<?php

namespace Argos\Adapters\Http;

use Argos\Ports\Outbound\SpecSource;
use Argos\Ports\Outbound\Transport;
use Argos\Ports\Outbound\TransportRequest;

/**
 * Default SpecSource — fetches OpenAPI from `GET /api/v1/spec` via the
 * shared transport.
 */
class HttpSpecSource implements SpecSource
{
    public function __construct(private readonly Transport $transport) {}

    public function fetch(): ?string
    {
        try {
            $res = $this->transport->send(new TransportRequest(method: 'GET', endpoint: '/api/v1/spec'));
        } catch (\Exception $e) {
            return null;
        }
        if (!$res->isSuccess()) return null;

        $env = json_decode($res->body, true);
        if (!is_array($env)) return null;
        $raw = $env['spec'] ?? null;
        if (!$raw) return null;
        return is_string($raw) ? $raw : json_encode($raw);
    }
}
