<?php

namespace Argos\Application\Services;

use Argos\Domain\Validation\OpenApiSpec;
use Argos\Domain\Validation\OpenApiValidator;
use Argos\Ports\Outbound\Clock;
use Argos\Ports\Outbound\Diagnostics;
use Argos\Ports\Outbound\ErrorLogDiagnostics;
use Argos\Ports\Outbound\SpecSource;
use Argos\Ports\Outbound\SystemClock;

/**
 * Application service: cached OpenAPI document + delegation to the pure
 * OpenApiValidator. Fails open — any error logs + treats as "no spec".
 */
class SpecValidationService
{
    private ?OpenApiSpec $spec     = null;
    private float        $lastFetch = 0.0;

    public function __construct(
        private readonly SpecSource  $source,
        private readonly int         $ttl = 3600,
        private readonly Clock       $clock = new SystemClock(),
        private readonly Diagnostics $diag = new ErrorLogDiagnostics(),
    ) {}

    public function isLoaded(): bool   { return $this->spec !== null; }
    public function lastFetch(): float { return $this->lastFetch; }
    public function pathCount(): int   { return $this->spec ? $this->spec->pathCount() : 0; }

    /** Eagerly fetch. Swallows errors. */
    public function initialize(): void
    {
        try {
            $this->fetchAndLoad();
        } catch (\Exception $e) {
            $this->diag->warn('Spec validator will retry/initialize on demand: ' . $e->getMessage());
        }
    }

    /** Returns the validator result array, or `null` when no spec loaded. */
    public function validate(string $method, string $path, array $headers = [], array $query = [], $body = null): ?array
    {
        $this->ensureFresh();
        if ($this->spec === null) return null;
        return OpenApiValidator::validate($this->spec, $method, $path, $headers, $query, $body);
    }

    private function ensureFresh(): void
    {
        $stale = $this->spec === null || ($this->clock->now() - $this->lastFetch) > $this->ttl;
        if (!$stale) return;
        try {
            $this->fetchAndLoad();
        } catch (\Exception $e) {
            $this->diag->warn('Background spec refresh failed: ' . $e->getMessage());
            // Defer next attempt by 5 minutes
            $this->lastFetch = $this->clock->now() - $this->ttl + 300;
        }
    }

    private function fetchAndLoad(): void
    {
        $raw = $this->source->fetch();
        $parsed = OpenApiSpec::parse($raw);
        if ($parsed === null) throw new \Exception('fetched empty openapi spec');
        $this->spec      = $parsed;
        $this->lastFetch = $this->clock->now();
        $this->diag->info(sprintf('OpenAPI spec loaded (%d paths)', $parsed->pathCount()));
    }
}
