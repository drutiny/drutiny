<?php

namespace Drutiny\Mcp;

use RuntimeException;

/**
 * Prevents Drutiny operations from running concurrently.
 *
 * The MCP SDK suspends a tool's Fiber to send progress notifications and
 * handles other requests meanwhile. Drutiny keeps global state while auditing
 * (e.g. the target set on the TwigEvaluator), so overlapping operations are
 * rejected instead.
 */
class ExecutionLock
{
    private ?string $running = null;

    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function run(string $label, callable $operation): mixed
    {
        if ($this->running !== null) {
            throw new RuntimeException("Drutiny is busy with {$this->running}. Wait for it to finish, then retry $label.");
        }
        $this->running = $label;
        try {
            return $operation();
        } finally {
            $this->running = null;
        }
    }
}
