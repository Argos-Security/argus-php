<?php

namespace Argos\Adapters\Http;

use Argos\Domain\Configuration\ArgosConfig;
use Argos\Domain\Errors\ArgosCircuitOpenError;
use Argos\Domain\Errors\ArgosError;
use Argos\Domain\Errors\ArgosTimeoutError;
use Argos\Domain\Resilience\CircuitBreaker;
use Argos\Domain\Resilience\RetryCalculator;
use Argos\Domain\Resilience\RetryConfig;
use Argos\Domain\Resilience\RetryStrategy;
use Argos\Ports\Outbound\Transport;
use Argos\Ports\Outbound\TransportRequest;
use Argos\Ports\Outbound\TransportResponse;

/**
 * Default outbound transport — wraps `curl_exec`, applies SDK headers,
 * runs the retry loop, feeds success / failure into the breaker.
 */
class CurlTransport implements Transport
{
    private readonly RetryCalculator $retry;

    public function __construct(
        private readonly ArgosConfig    $config,
        private readonly CircuitBreaker $breaker,
    ) {
        $this->retry = new RetryCalculator(new RetryConfig(
            strategy:   RetryStrategy::from($config->retryStrategy),
            baseDelay:  $config->retryBaseDelay,
            maxDelay:   $config->retryMaxDelay,
            jitter:     $config->retryJitter,
            maxRetries: $config->maxRetries,
        ));
    }

    public function send(TransportRequest $request): TransportResponse
    {
        if ($this->breaker->isOpen()) {
            throw new ArgosCircuitOpenError();
        }

        $url = $this->config->baseUrl . $request->endpoint;
        if (!empty($request->query)) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($request->query);
        }

        $lastError = null;
        for ($attempt = 0; $attempt <= $this->config->maxRetries; $attempt++) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL,            $url);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST,  $request->method);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT,        $this->config->timeout);
            curl_setopt($ch, CURLOPT_HTTPHEADER,     $this->buildHeaders($request->extraHeaders));
            if ($request->body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($request->body));
            }

            $body  = curl_exec($ch);
            $code  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err   = curl_error($ch);
            curl_close($ch);

            if ($err !== '') {
                $lastError = new ArgosTimeoutError('cURL error: ' . $err);
                if ($attempt < $this->config->maxRetries) {
                    usleep((int) ($this->retry->calculateDelay($attempt + 1) * 1000));
                    continue;
                }
                $this->breaker->recordFailure();
                throw $lastError;
            }

            // 5xx triggers retry; everything else flows through.
            if ($code >= 500 && $attempt < $this->config->maxRetries) {
                usleep((int) ($this->retry->calculateDelay($attempt + 1) * 1000));
                continue;
            }
            if ($code >= 500) $this->breaker->recordFailure();

            return new TransportResponse(
                status: $code,
                body:   $body === false ? '' : (string) $body,
            );
        }

        throw $lastError ?? new ArgosError('Unknown transport error');
    }

    /** @internal public for the header-contract test; not part of the API. */
    public function buildHeaders(array $extra = []): array
    {
        $h = [
            'Content-Type: application/json',
            'User-Agent: Argos-PHP-SDK/1.2.0',
            'X-Argos-Schema-Version: 2',
        ];
        if (!empty($this->config->apiKey)) {
            $h[] = 'X-API-Key: ' . $this->config->apiKey;
        }
        if (!empty($this->config->environmentId)) {
            $h[] = 'X-Environment-ID: ' . $this->config->environmentId;
        }
        foreach ($extra as $k => $v) $h[] = "$k: $v";
        return $h;
    }
}
