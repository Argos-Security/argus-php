<?php
/**
 * Backwards-compat aliases. Registered via composer.json `files` autoload
 * so they're loaded BEFORE any user code references the legacy names.
 *
 * After the Hexagonal refactor, the canonical classes live under
 * `Argos\Domain\…` / `Argos\Application\…`. The legacy names
 * (`Argos\Errors\ArgosError`, `Argos\Core\CircuitBreaker`, etc.) remain as
 * `class_alias` shims so existing middleware code keeps working.
 */

// ─── Domain → legacy Errors ────────────────────────────────────────────
\class_alias(\Argos\Domain\Errors\ArgosError::class,                  'Argos\\Errors\\ArgosError');
\class_alias(\Argos\Domain\Errors\ArgosAuthenticationError::class,    'Argos\\Errors\\ArgosAuthenticationError');
\class_alias(\Argos\Domain\Errors\ArgosCircuitOpenError::class,       'Argos\\Errors\\ArgosCircuitOpenError');
\class_alias(\Argos\Domain\Errors\ArgosRateLimitError::class,         'Argos\\Errors\\ArgosRateLimitError');
\class_alias(\Argos\Domain\Errors\ArgosTimeoutError::class,           'Argos\\Errors\\ArgosTimeoutError');
\class_alias(\Argos\Domain\Errors\ArgosValidationError::class,        'Argos\\Errors\\ArgosValidationError');

// ─── Domain → legacy Models ────────────────────────────────────────────
\class_alias(\Argos\Domain\Models\Event::class,    'Argos\\Models\\Event');
\class_alias(\Argos\Domain\Models\Decision::class, 'Argos\\Models\\Decision');

// ─── Domain → legacy Core ──────────────────────────────────────────────
\class_alias(\Argos\Domain\Resilience\CircuitBreaker::class,  'Argos\\Core\\CircuitBreaker');
\class_alias(\Argos\Domain\Resilience\RetryStrategy::class,   'Argos\\Core\\RetryStrategy');
\class_alias(\Argos\Domain\Resilience\RetryConfig::class,     'Argos\\Core\\RetryConfig');
\class_alias(\Argos\Domain\Resilience\RetryCalculator::class, 'Argos\\Core\\RetryCalculator');
\class_alias(\Argos\Domain\Caching\BlocklistCache::class,     'Argos\\Core\\BlocklistCache');

// ─── Domain → legacy Validation ────────────────────────────────────────
\class_alias(\Argos\Domain\Validation\MetadataValidator::class,        'Argos\\Validation\\Validator');
\class_alias(\Argos\Application\Services\SpecValidationService::class, 'Argos\\Validation\\SpecValidator');
