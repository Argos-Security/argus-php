<?php

namespace Argos\Middleware\Laravel;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Argos\Client\ArgosClient;
use Argos\Errors\ArgosCircuitOpenError;
use Illuminate\Support\Facades\Log;

class ArgosMiddleware
{
    private array $config;
    private ?ArgosClient $client;

    public function __construct(array $config = [], ?ArgosClient $client = null)
    {
        $this->client = $client;
        $this->config = array_merge([
            'mode' => 'sync',
            'exclude_paths' => ['/health', '/api/health'],
            'include_headers' => true,
            'include_body' => true,
            'identity_header' => 'x-user-id',
            'blocklist_check' => true,
        ], $config);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $client = $this->client ?? app(ArgosClient::class);

        if ($this->shouldSkip($request)) {
            return $next($request);
        }

        $directIp = $request->server('REMOTE_ADDR') ?: $request->ip();
        $ip = \Argos\Client\IpUtils::extractClientIp(
            $directIp,
            $request->header('X-Forwarded-For'),
            $request->header('X-Real-IP'),
            $client->getConfig()->trustedProxies ?? []
        );
        $userId = $this->getUserId($request);

        if ($this->config['blocklist_check']) {
            $ipResult = $client->isBlocked($ip);
            if ($ipResult['blocked']) {
                return $this->blockedResponse($ipResult['reason']);
            }

            if ($userId !== null && $userId !== '') {
                $userResult = $client->isUserBlocked($userId);
                if ($userResult['blocked']) {
                    return $this->blockedResponse($userResult['reason']);
                }
            }
        }

        // Spec validation (non-blocking, just report in headers)
        $specValidator = $client->getSpecValidator();
        $specResult = $specValidator->validate(
            $request->method(),
            '/' . ltrim($request->path(), '/'),
            $request->headers->all(),
            $request->query->all(),
            $request->getContent() ?: null
        );

        // Store spec validation result for response headers
        $specValid = $specResult['valid'] ?? true;
        $specViolations = $specResult['violations'] ?? [];
        $specRouteMatched = $specResult['route_matched'] ?? false;

        $payload = $this->buildPayload($request, $ip);

        if ($this->config['mode'] === 'async') {
            $client->queueEvent($payload, $this->buildMetadata($request, $ip));
            $response = $next($request);
            $response->headers->set('X-Argos-Verdict', 'allow');
            $response->headers->set('X-Argos-Reason', 'async_pending');
            $this->addSpecValidationHeaders($response, $specValid, $specRouteMatched, $specViolations);
            return $response;
        }

        try {
            $event = $client->ingest($payload, $this->buildMetadata($request, $ip));

            $signal = $event->signal ?? 'ALLOW';
            $verdict = strtoupper($signal) === 'BLOCK' ? 'block' : 'allow';
            $reason = $event->anomalyScore !== null ? 'anomaly_score=' . $event->anomalyScore : 'ingest_response';

            $response = $next($request);

            $response->headers->set('X-Argos-Verdict', $verdict);
            $response->headers->set('X-Argos-Reason', $reason);
            $this->addSpecValidationHeaders($response, $specValid, $specRouteMatched, $specViolations);

            if ($verdict === 'block') {
                return $this->blockedResponse($reason);
            }

            return $response;
        } catch (ArgosCircuitOpenError $e) {
            return $next($request);
        } catch (\Exception $e) {
            return $next($request);
        }
    }

    private function getUserId(Request $request): ?string
    {
        $identityHeader = $this->config['identity_header'];
        
        if ($request->hasHeader($identityHeader)) {
            return $request->header($identityHeader);
        }
        
        if ($request->hasHeader('x-user-id')) {
            return $request->header('x-user-id');
        }
        
        if ($request->hasHeader('x-auth-user-id')) {
            return $request->header('x-auth-user-id');
        }
        
        if ($request->user()) {
            return (string) $request->user()->id;
        }
        
        return null;
    }

    private function shouldSkip(Request $request): bool
    {
        $path = '/' . ltrim($request->path(), '/');
        foreach ($this->config['exclude_paths'] as $excluded) {
            if (fnmatch($excluded, $path)) {
                return true;
            }
        }
        return false;
    }

    private function buildPayload(Request $request, string $ip): array
    {
        $headers = [];
        foreach ($request->headers->all() as $key => $values) {
            $headers[(string)$key] = (string)($values[0] ?? '');
        }

        $query = [];
        foreach ($request->query() as $key => $value) {
            if (is_array($value)) {
                $query[(string)$key] = json_encode($value);
            } else {
                $query[(string)$key] = (string)$value;
            }
        }

        $payload = [
            'event' => [
                'type' => 'http_request',
                'method' => $request->method(),
                'path' => '/' . ltrim($request->path(), '/'),
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            ],
            'actor' => [
                'user_id' => $this->getUserId($request) ?: 'anonymous',
                'ip' => $ip,
                'ua' => $request->userAgent() ?: '',
            ],
            'data' => [
                'headers' => (object)($this->config['include_headers'] ? $headers : []),
                'query' => (object)$query,
                'content_length' => (int) $request->header('Content-Length', 0),
                'is_ajax' => $request->ajax() || str_contains($request->header('Accept', ''), 'application/json'),
            ],
        ];

        if ($this->config['include_body']) {
            $body = $request->except(['password', 'token', 'secret']);
            if (empty($body)) {
                $payload['data']['body'] = '';
            } else {
                $payload['data']['body'] = json_encode($body);
            }
        }

        return $payload;
    }

    private function buildMetadata(Request $request, string $ip): array
    {
        $metadata = [
            'source' => 'middleware-laravel-' . $this->config['mode'],
            'client_ip' => $ip,
            'schema_version' => '2',
        ];

        $identityHeader = $this->config['identity_header'];
        if ($request->hasHeader($identityHeader)) {
            $metadata['externalID'] = $request->header($identityHeader);
        } elseif ($request->user()) {
            $metadata['externalID'] = (string) $request->user()->id;
        }

        return $metadata;
    }

    private function blockedResponse(?string $reason): Response
    {
        // Build the response directly so the middleware has no dependency on
        // the Laravel response factory (and can be unit tested).
        return new Response(
            json_encode(['error' => 'Access denied', 'reason' => $reason]),
            403,
            ['Content-Type' => 'application/json']
        );
    }

    private function addSpecValidationHeaders(Response $response, bool $valid, bool $routeMatched, array $violations): void
    {
        $response->headers->set('X-Argos-Spec-Valid', $valid ? 'true' : 'false');
        $response->headers->set('X-Argos-Spec-Route-Matched', $routeMatched ? 'true' : 'false');
        $response->headers->set('X-Argos-Spec-Violations', count($violations));

        if (!empty($violations)) {
            $violationTypes = array_unique(array_map(fn($v) => $v['type'] ?? 'UNKNOWN', $violations));
            $response->headers->set('X-Argos-Spec-Violation-Types', implode(',', $violationTypes));
        }
    }
}
