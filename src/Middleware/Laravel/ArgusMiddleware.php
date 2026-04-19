<?php

namespace Argus\Middleware\Laravel;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Argus\Client\ArgusClient;
use Argus\Errors\ArgusCircuitOpenError;
use Illuminate\Support\Facades\Log;

class ArgusMiddleware
{
    private array $config;

    public function __construct(array $config = [])
    {
        $this->config = array_merge([
            'mode' => 'sync',
            'exclude_paths' => ['/health', '/api/health'],
            'include_headers' => true,
            'identity_header' => 'x-user-id',
            'blocklist_check' => true,
        ], $config);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $client = app(JidarClient::class);
        
        file_put_contents('/tmp/jidar_debug.log', date('Y-m-d H:i:s') . ' - Middleware handle called for ' . $request->path() . PHP_EOL, FILE_APPEND);
        
        if ($this->shouldSkip($request)) {
            return $next($request);
        }

        $directIp = $request->server('REMOTE_ADDR') ?: $request->ip();
        $ip = \Jidar\Client\IpUtils::extractClientIp(
            $directIp,
            $request->header('X-Forwarded-For'),
            $request->header('X-Real-IP'),
            $client->getConfig()->trustedProxies ?? []
        );
        $userId = $this->getUserId($request);

        if ($this->config['blocklist_check']) {
            if ($userId !== null && $userId !== '') {
                $status = $client->checkAccess($ip, $userId);
                if ($status['blocked']) {
                    return $this->blockedResponse($status['block_reason']);
                }
            } else {
                $ipResult = $client->isBlocked($ip);
                if ($ipResult['blocked']) {
                    return $this->blockedResponse($ipResult['reason']);
                }
            }
        }

        $payload = $this->buildPayload($request);
        $metadata = $this->buildMetadata($request);

        file_put_contents('/tmp/jidar_debug.log', date('Y-m-d H:i:s') . ' - Payload: ' . json_encode($payload) . PHP_EOL, FILE_APPEND);
        file_put_contents('/tmp/jidar_debug.log', date('Y-m-d H:i:s') . ' - Metadata: ' . json_encode($metadata) . PHP_EOL, FILE_APPEND);

        if ($this->config['mode'] === 'async') {
            $client->queueEvent($payload, $metadata);
            return $next($request);
        }

        try {
            $event = $client->ingest($payload, $metadata);
            
            // Use signal from ingest response directly
            $signal = $event->signal ?? 'ALLOW';
            $verdict = strtoupper($signal) === 'BLOCK' ? 'block' : 'allow';
            $reason = $event->anomalyScore !== null ? 'anomaly_score=' . $event->anomalyScore : 'ingest_response';

            $response = $next($request);

            $response->headers->set('X-Jidar-Verdict', $verdict);
            $response->headers->set('X-Jidar-Reason', $reason);

            if ($verdict === 'block') {
                return $this->blockedResponse($reason);
            }

            return $response;
        } catch (JidarCircuitOpenError $e) {
            return $next($request);
        } catch (\Exception $e) {
            file_put_contents('/tmp/jidar_error.log', date('Y-m-d H:i:s') . ' - Error: ' . $e->getMessage() . PHP_EOL, FILE_APPEND);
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
        $path = $request->path();
        foreach ($this->config['exclude_paths'] as $excluded) {
            if (fnmatch($excluded, $path)) {
                return true;
            }
        }
        return false;
    }

    private function buildPayload(Request $request): array
    {
        return [
            'method' => $request->method(),
            'path' => $request->path(),
            'url' => $request->fullUrl(),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'body' => (object) $request->except(['password', 'token', 'secret']),
        ];
    }

    private function buildMetadata(Request $request): array
    {
        $metadata = [];

        if ($this->config['include_headers']) {
            $metadata['headers'] = (object) $request->headers->all();
        }

        $identityHeader = $this->config['identity_header'];
        if ($request->hasHeader($identityHeader)) {
            $metadata['identity_id'] = $request->header($identityHeader);
        }

        if ($request->user()) {
            $metadata['identity_id'] = $request->user()->id;
        }

        return $metadata;
    }

    private function blockedResponse(?string $reason): Response
    {
        return response()->json([
            'error' => 'Access denied',
            'reason' => $reason,
        ], 403);
    }
}
