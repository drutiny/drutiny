<?php

namespace Drutiny\Audit;

use InvalidArgumentException;

/**
 * A single stage of an AuditAnalysisPipeline.
 */
class PipelineStage
{
    public function __construct(
        public readonly string $name,
        public readonly string $class,
        public readonly array $parameters = [],
        public readonly string $continueIf = 'true'
    ) {
        if (!class_exists($class)) {
            throw new InvalidArgumentException("$class does not exist.");
        }
        if (!is_a($class, AbstractAnalysis::class, true)) {
            throw new InvalidArgumentException("{$class} does not extend AbstractAnalysis. Cannot use this class.");
        }
    }
}
