# Contributing to argos-sdk

Thank you for your interest in contributing to the argos PHP SDK! This document outlines our philosophy, coding standards, and how we work together to build the most resilient security SDK for the PHP ecosystem.

## Our Philosophy

### 1. High Locality
We believe that logic should be co-located with the data it operates on. Our middleware extraction logic and client normalization are designed to keep framework-specific boilerplate minimal while centralizing core security logic.

### 2. High Leverage
We strive to build features that provide maximum value with minimum integration effort. Features like environment auto-detection (`initialize()`), background flushing via shutdown hooks, and PSR-compatible middlewares are designed to be "drop-in" solutions.

### 3. Resilience First
Security SDKs must not be the cause of application failure. We implement:
- **Circuit Breakers**: To prevent cascading failures when the Argos backend is unavailable.
- **Exponential Backoff**: To handle transient network issues gracefully.
- **TTL Caching**: To reduce network overhead for frequent security checks (e.g., blocklist lookups).

### 4. SDK Parity
While respecting PHP's idioms, we maintain conceptual parity with our Python, TypeScript, and Go SDKs. Configuration options and metadata structures should feel familiar across all platforms.

## Coding Standards

### PSR Compliance
We follow PSR-12 for coding style and PSR-4 for autoloading. Ensure your code passes standard linting before submitting.

### Threading & Concurrency
PHP is primarily single-threaded. We use `register_shutdown_function` for best-effort background processing. Avoid adding dependencies that require complex process management unless absolutely necessary.

### No Placeholders
We do not use "TODO" or placeholder logic in production code. Features should be complete and tested before merging.

### Testing
All new features must include:
- **Unit Tests**: For core logic in `src/argos/Client` and `src/argos/Core`.
- **Integration Tests**: To verify middleware compatibility.

## Development Workflow

1.  **Fork and Branch**: Create a feature branch from `main`.
2.  **Run Tests**: Ensure all tests pass.
    ```bash
    vendor/bin/phpunit
    ```
3.  **PR Review**: All changes require a review from the maintainers.

## Getting Help
If you have questions, open an issue or contact the team at security@argos-sdk.io.

---
*Built with ❤️ by the Tachyonix Security Team.*
