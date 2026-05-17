<?php

namespace Argos\Validation;

class SpecValidator
{
    private ?array $cachedSpec = null;
    private int $lastFetch = 0;
    private int $ttl = 3600; // 1 hour

    public function __construct(
        private string $baseUrl,
        private string $apiKey
    ) {}

    public function isLoaded(): bool { return $this->cachedSpec !== null; }
    public function getLastFetch(): int { return $this->lastFetch; }
    public function getTtl(): int { return $this->ttl; }
    public function getPathCount(): int { return count($this->cachedSpec['paths'] ?? []); }

    public function initialize(): void
    {
        try {
            $this->fetchAndLoad();
        } catch (\Exception $e) {
            error_log('[Argos-SDK] Spec validator will retry/initialize on demand: ' . $e->getMessage());
        }
    }

    private function fetchAndLoad(): void
    {
        $url = rtrim($this->baseUrl, '/') . '/api/v1/spec';
        $headers = [
            'Content-Type: application/json',
            'X-API-Key: ' . $this->apiKey,
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            throw new \Exception("failed to fetch spec from gateway: status code $httpCode");
        }

        $data = json_decode($response, true);
        $specData = $data['spec'] ?? null;

        if (!$specData) {
            throw new \Exception('fetched empty openapi spec');
        }

        if (is_string($specData)) {
            $this->cachedSpec = json_decode($specData, true);
        } else {
            $this->cachedSpec = $specData;
        }

        $this->lastFetch = time();
        $pathsCount = count($this->cachedSpec['paths'] ?? []);
        error_log("[Argos-SDK] OpenAPI spec fetched and loaded successfully ($pathsCount paths)");
    }

    private function ensureFresh(): void
    {
        $needRefresh = !$this->cachedSpec || (time() - $this->lastFetch > $this->ttl);
        if ($needRefresh) {
            try {
                $this->fetchAndLoad();
            } catch (\Exception $e) {
                error_log('[Argos-SDK] Background spec refresh failed: ' . $e->getMessage());
                // Postpone next refresh by 5 minutes on failure
                $this->lastFetch = time() - $this->ttl + 300;
            }
        }
    }

    public function validate(string $method, string $path, array $headers, array $query, $body = null): ?array
    {
        $this->ensureFresh();
        if (!$this->cachedSpec) {
            return null;
        }

        $result = [
            'valid' => true,
            'route_matched' => false,
            'violations' => [],
        ];

        $normalizedMethod = strtolower($method);
        $paths = $this->cachedSpec['paths'] ?? [];

        $matchedPattern = null;
        $pathItem = null;

        // Normalize path - ensure it starts with /
        if ($path !== '' && $path[0] !== '/') {
            $path = '/' . $path;
        }

        // Route matching
        foreach ($paths as $pattern => $item) {
            $regex = $this->openApiPathToRegExp($pattern);
            if (preg_match($regex, $path)) {
                $matchedPattern = $pattern;
                $pathItem = $item;
                break;
            }
        }

        if (!$matchedPattern || !$pathItem) {
            $result['valid'] = false;
            $result['route_matched'] = false;
            $result['violations'][] = [
                'type' => 'UNKNOWN_ROUTE',
                'message' => 'No route matched in spec',
                'severity' => 80,
            ];
            return $result;
        }

        $result['route_matched'] = true;
        $result['matched_path'] = $matchedPattern;

        $operation = $pathItem[$normalizedMethod] ?? null;
        if (!$operation) {
            $result['valid'] = false;
            $result['violations'][] = [
                'type' => 'UNKNOWN_ROUTE',
                'message' => "Method " . strtoupper($method) . " not allowed for path $matchedPattern",
                'severity' => 80,
            ];
            return $result;
        }

        // Body validation
        $requestBody = $operation['requestBody'] ?? null;
        if ($requestBody !== null) {
            $content = $requestBody['content'] ?? [];
            $jsonContent = $content['application/json'] ?? [];
            $formContent = $content['application/x-www-form-urlencoded'] ?? [];
            $schema = $jsonContent['schema'] ?? $formContent['schema'] ?? null;

            if ($schema) {
                $parsedBody = null;

                // Try to parse JSON first
                if ($jsonContent && $body !== null && $body !== '') {
                    $parsedBody = is_string($body) ? json_decode($body, true) : $body;
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        $parsedBody = null;
                    }
                }

                // If JSON parsing failed or no JSON content, try form data
                if ($parsedBody === null && $formContent && $body !== null && $body !== '') {
                    parse_str($body, $parsedBody);
                }

                // If no body provided or empty, use empty array to validate required fields
                if ($parsedBody === null) {
                    $parsedBody = [];
                }

                try {
                    $violations = [];
                    $this->validateSchema($parsedBody, $schema, '', $violations);

                    if (!empty($violations)) {
                        $result['valid'] = false;
                        $result['violations'] = array_merge($result['violations'], $violations);
                    }
                } catch (\Exception $e) {
                    $result['valid'] = false;
                    $result['violations'][] = [
                        'type' => 'TYPE_MISMATCH',
                        'message' => 'Body validation error: ' . $e->getMessage(),
                        'severity' => 30,
                    ];
                }
            }
        }

        return $result;
    }

    private function openApiPathToRegExp(string $path): string
    {
        $pattern = preg_replace('/\{([^}]+)\}/', '([^/]+)', $path);
        return '#^' . $pattern . '$#';
    }

    private function validateSchema($data, array $schema, string $fieldPath = '', array &$violations): void
    {
        // Resolve $ref
        if (isset($schema['$ref'])) {
            $refPath = $schema['$ref'];
            $refSchema = $this->resolveRef($refPath);
            if ($refSchema) {
                $this->validateSchema($data, $refSchema, $fieldPath, $violations);
            }
            return;
        }

        $type = $schema['type'] ?? null;
        if (!$type) {
            return;
        }

        if ($type === 'object') {
            if (!is_array($data) || (is_array($data) && count($data) > 0 && array_keys($data) === range(0, count($data) - 1))) {
                $violations[] = [
                    'type' => 'TYPE_MISMATCH',
                    'field' => $fieldPath,
                    'message' => 'Expected object, got ' . gettype($data),
                    'severity' => 30,
                ];
                return;
            }

            // Required fields
            if (isset($schema['required']) && is_array($schema['required'])) {
                foreach ($schema['required'] as $reqField) {
                    if (!array_key_exists($reqField, $data) || $data[$reqField] === null || $data[$reqField] === '') {
                        $field = $fieldPath === '' ? $reqField : "$fieldPath.$reqField";
                        $violations[] = [
                            'type' => 'INVALID_BODY',
                            'field' => $field,
                            'message' => "Field '$reqField' is required",
                            'severity' => 50,
                        ];
                    }
                }
            }

            // Properties
            if (isset($schema['properties']) && is_array($schema['properties'])) {
                foreach ($schema['properties'] as $propName => $propSchema) {
                    if (array_key_exists($propName, $data) && $data[$propName] !== null) {
                        $propPath = $fieldPath === '' ? $propName : "$fieldPath.$propName";
                        $this->validateSchema($data[$propName], $propSchema, $propPath, $violations);
                    }
                }
            }
        } elseif ($type === 'array') {
            if (!is_array($data)) {
                $violations[] = [
                    'type' => 'TYPE_MISMATCH',
                    'field' => $fieldPath,
                    'message' => 'Expected array, got ' . gettype($data),
                    'severity' => 30,
                ];
                return;
            }

            if (isset($schema['items']) && is_array($schema['items'])) {
                foreach ($data as $index => $item) {
                    $itemPath = $fieldPath === '' ? "[$index]" : "$fieldPath.[$index]";
                    $this->validateSchema($item, $schema['items'], $itemPath, $violations);
                }
            }
        } elseif ($type === 'string') {
            if (!is_string($data) && !is_scalar($data)) {
                $violations[] = [
                    'type' => 'TYPE_MISMATCH',
                    'field' => $fieldPath,
                    'message' => 'Expected string, got ' . gettype($data),
                    'severity' => 30,
                ];
            }
        } elseif ($type === 'integer' || $type === 'number') {
            if (!is_numeric($data)) {
                $violations[] = [
                    'type' => 'TYPE_MISMATCH',
                    'field' => $fieldPath,
                    'message' => 'Expected number, got ' . gettype($data),
                    'severity' => 30,
                ];
            }
        } elseif ($type === 'boolean') {
            if (!is_bool($data) && $data !== 'true' && $data !== 'false' && $data !== 1 && $data !== 0) {
                $violations[] = [
                    'type' => 'TYPE_MISMATCH',
                    'field' => $fieldPath,
                    'message' => 'Expected boolean, got ' . gettype($data),
                    'severity' => 30,
                ];
            }
        }
    }

    private function resolveRef(string $refPath): ?array
    {
        if (str_starts_with($refPath, '#/components/schemas/')) {
            $name = substr($refPath, strlen('#/components/schemas/'));
            return $this->cachedSpec['components']['schemas'][$name] ?? null;
        }
        return null;
    }
}
