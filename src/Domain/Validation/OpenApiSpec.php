<?php

namespace Argos\Domain\Validation;

/**
 * Parsed OpenAPI document. Built once via [[parse]], consumed by [[OpenApiValidator]].
 */
class OpenApiSpec
{
    public function __construct(public readonly array $raw, public readonly array $paths) {}

    public function pathCount(): int { return count($this->paths); }

    public static function parse(?string $raw): ?self
    {
        if ($raw === null || trim($raw) === '') return null;
        $doc = json_decode($raw, true);
        if (!is_array($doc)) return null;
        $paths = $doc['paths'] ?? [];
        return new self($doc, is_array($paths) ? $paths : []);
    }

    /** Resolve a $ref like `#/components/schemas/Foo`. */
    public function resolveRef(string $ref): ?array
    {
        if (!str_starts_with($ref, '#/')) return null;
        $parts = explode('/', substr($ref, 2));
        $cur = $this->raw;
        foreach ($parts as $p) {
            if (!is_array($cur) || !array_key_exists($p, $cur)) return null;
            $cur = $cur[$p];
        }
        return is_array($cur) ? $cur : null;
    }
}
