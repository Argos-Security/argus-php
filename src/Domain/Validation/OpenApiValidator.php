<?php

namespace Argos\Domain\Validation;

/**
 * Pure validator: takes a parsed OpenApiSpec and a request, returns a
 * result array. No I/O, no caching.
 */
class OpenApiValidator
{
    public static function validate(
        OpenApiSpec $spec,
        string $method,
        string $path,
        array $headers = [],
        array $query = [],
        $body = null
    ): array {
        $result = ['valid' => true, 'route_matched' => false, 'violations' => []];
        $normalizedMethod = strtolower($method);

        if ($path !== '' && $path[0] !== '/') $path = '/' . $path;

        $matchedPattern = null;
        $pathItem       = null;
        foreach ($spec->paths as $pattern => $item) {
            if (preg_match(self::patternToRegex($pattern), $path)) {
                $matchedPattern = $pattern;
                $pathItem       = $item;
                break;
            }
        }

        if (!$matchedPattern) {
            $result['valid']         = false;
            $result['violations'][]  = [
                'type'     => 'UNKNOWN_ROUTE',
                'message'  => 'No route matched in spec',
                'severity' => 80,
            ];
            return $result;
        }

        $result['route_matched'] = true;
        $result['matched_path']  = $matchedPattern;

        $operation = $pathItem[$normalizedMethod] ?? null;
        if ($operation === null || !is_array($operation)) {
            $result['valid']        = false;
            $result['violations'][] = [
                'type'     => 'UNKNOWN_ROUTE',
                'message'  => "Method " . strtoupper($method) . " not allowed for path $matchedPattern",
                'severity' => 80,
            ];
            return $result;
        }

        // Required parameters (path params are satisfied by the regex match).
        foreach (($operation['parameters'] ?? []) as $param) {
            if (!is_array($param) || ($param['required'] ?? false) !== true) continue;
            $location = (string) ($param['in'] ?? '');
            $name     = (string) ($param['name'] ?? '');
            if ($name === '' || $location === 'path') continue;

            $present = true;
            if ($location === 'query') {
                $present = array_key_exists($name, $query) && $query[$name] !== null && $query[$name] !== '';
            } elseif ($location === 'header') {
                $present = false;
                foreach ($headers as $key => $value) {
                    if (strcasecmp((string) $key, $name) === 0) { $present = true; break; }
                }
            }
            if (!$present) {
                $result['valid'] = false;
                $result['violations'][] = [
                    'type'     => 'MISSING_PARAM',
                    'field'    => $name,
                    'message'  => "Required $location parameter '$name' is missing",
                    'severity' => 60,
                ];
            }
        }

        // Body validation (JSON / form-urlencoded)
        $requestBody = $operation['requestBody'] ?? null;
        if ($requestBody !== null) {
            $content      = $requestBody['content'] ?? [];
            $jsonContent  = $content['application/json'] ?? [];
            $formContent  = $content['application/x-www-form-urlencoded'] ?? [];
            $schema       = $jsonContent['schema'] ?? $formContent['schema'] ?? null;

            if ($schema) {
                $parsed = null;
                if ($jsonContent && $body !== null && $body !== '') {
                    $parsed = is_string($body) ? json_decode($body, true) : $body;
                    if (json_last_error() !== JSON_ERROR_NONE) $parsed = null;
                }
                if ($parsed === null && $formContent && $body !== null && $body !== '') {
                    parse_str($body, $parsed);
                }
                if ($parsed === null) $parsed = [];

                $violations = [];
                try {
                    self::validateSchema($spec, $parsed, $schema, '', $violations);
                } catch (\Exception $e) {
                    $violations[] = [
                        'type'     => 'TYPE_MISMATCH',
                        'message'  => 'Body validation error: ' . $e->getMessage(),
                        'severity' => 30,
                    ];
                }
                if ($violations) {
                    $result['valid']      = false;
                    $result['violations'] = array_merge($result['violations'], $violations);
                }
            }
        }

        return $result;
    }

    private static function patternToRegex(string $path): string
    {
        $pattern = preg_replace('/\{([^}]+)\}/', '([^/]+)', $path);
        return '#^' . $pattern . '$#';
    }

    private static function validateSchema(OpenApiSpec $spec, $data, array $schema, string $fieldPath, array &$violations): void
    {
        if (isset($schema['$ref'])) {
            $ref = $spec->resolveRef($schema['$ref']);
            if ($ref) self::validateSchema($spec, $data, $ref, $fieldPath, $violations);
            return;
        }
        $type = $schema['type'] ?? null;
        if (!$type) return;

        if ($type === 'object') {
            if (!is_array($data) || (count($data) > 0 && array_keys($data) === range(0, count($data) - 1))) {
                $violations[] = ['type' => 'TYPE_MISMATCH', 'field' => $fieldPath, 'message' => 'Expected object', 'severity' => 30];
                return;
            }
            foreach (($schema['required'] ?? []) as $req) {
                if (!array_key_exists($req, $data) || $data[$req] === null || $data[$req] === '') {
                    $field = $fieldPath === '' ? $req : "$fieldPath.$req";
                    $violations[] = ['type' => 'INVALID_BODY', 'field' => $field, 'message' => "Field '$req' is required", 'severity' => 50];
                }
            }
            foreach (($schema['properties'] ?? []) as $prop => $propSchema) {
                if (array_key_exists($prop, $data) && $data[$prop] !== null) {
                    $propPath = $fieldPath === '' ? $prop : "$fieldPath.$prop";
                    self::validateSchema($spec, $data[$prop], $propSchema, $propPath, $violations);
                }
            }
        } elseif ($type === 'array') {
            if (!is_array($data)) {
                $violations[] = ['type' => 'TYPE_MISMATCH', 'field' => $fieldPath, 'message' => 'Expected array', 'severity' => 30];
                return;
            }
            if (isset($schema['items']) && is_array($schema['items'])) {
                foreach ($data as $i => $item) {
                    $ip = $fieldPath === '' ? "[$i]" : "$fieldPath.[$i]";
                    self::validateSchema($spec, $item, $schema['items'], $ip, $violations);
                }
            }
        } elseif ($type === 'string') {
            if (!is_string($data)) {
                $violations[] = ['type' => 'TYPE_MISMATCH', 'field' => $fieldPath, 'message' => 'Expected string', 'severity' => 30];
            }
        } elseif ($type === 'integer' || $type === 'number') {
            if (!is_numeric($data)) {
                $violations[] = ['type' => 'TYPE_MISMATCH', 'field' => $fieldPath, 'message' => 'Expected number', 'severity' => 30];
            }
        } elseif ($type === 'boolean') {
            if (!is_bool($data) && $data !== 'true' && $data !== 'false' && $data !== 1 && $data !== 0) {
                $violations[] = ['type' => 'TYPE_MISMATCH', 'field' => $fieldPath, 'message' => 'Expected boolean', 'severity' => 30];
            }
        }
    }
}
