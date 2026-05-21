<?php

namespace Argos\Application\UseCases;

use Argos\Domain\Configuration\ArgosConfig;
use Argos\Ports\Outbound\Diagnostics;

/**
 * In-memory event queue with batch flushing. PHP processes are short-lived
 * (no background threads), so the queue auto-flushes when the batch size
 * is reached + on shutdown.
 */
class EventQueue
{
    private array $queue = [];

    public function __construct(
        private readonly ArgosConfig $config,
        private readonly IngestBatch $batch,
        private readonly Diagnostics $diag,
    ) {}

    public function enqueue(array $payload, ?array $metadata = null): void
    {
        if (count($this->queue) >= $this->config->maxQueueSize) {
            array_shift($this->queue);
        }
        $this->queue[] = ['payload' => $payload, 'metadata' => $metadata ?? []];

        if (count($this->queue) >= $this->config->batchSize) {
            $this->flush();
        }
    }

    public function flush(): array
    {
        if (empty($this->queue)) return [];
        $batch = array_splice($this->queue, 0, $this->config->batchSize);
        $payloads  = array_map(fn ($e) => $e['payload'],  $batch);
        $metadatas = array_map(fn ($e) => $e['metadata'], $batch);
        try {
            return $this->batch->execute($payloads, $metadatas);
        } catch (\Exception $e) {
            $this->diag->warn('Batch flush failed: ' . $e->getMessage());
            return [];
        }
    }
}
