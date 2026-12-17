<?php

namespace Drutiny;

use Drutiny\Attribute\UseService;
use Drutiny\Audit\AuditClassFinder;
use Drutiny\Audit\AuditInterface;
use Drutiny\Audit\AuditValidationException;
use Drutiny\Audit\Exception\AuditException;
use Drutiny\Target\TargetFactory;
use Drutiny\Target\TargetInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;

class AuditFactory
{
    /**
     * @var array<string, string>
     */
    public readonly array $registry;

    /**
     * @param ContainerInterface $container
     *   Services audits may depend on: constructor types and #[UseService] IDs
     *   collected from audit classes by AuditServiceLocatorPass.
     */
    public function __construct(
        protected ContainerInterface $container,
        protected TargetFactory $targetFactory,
        protected Settings $settings,
        protected LoggerInterface $logger
    ) {
        $this->registry = AuditClassFinder::find($settings->get('extension.dirs'), $this->logger);
    }

    /**
     * Check if an audit class is registered.
     *
     * @param string $audit_class
     *   The fully qualified class name of the audit class.
     */
    public function has(string $audit_class): bool
    {
        return isset($this->registry[$audit_class]);
    }

    /**
     * Get an Audit object for the provided policy and target.
     */
    public function get(Policy $policy, TargetInterface $target):AuditInterface
    {
        $reflection = new ReflectionClass($policy->class);
        if (!$reflection->implementsInterface(AuditInterface::class)) {
            throw new AuditException("{$policy->class} does not implement " . AuditInterface::class);
        }
        return $this->mock($policy->class, $target);
    }

    /**
     * Get a mock audit instance without policy or target context.
     */
    public function mock(string $audit_class, ?TargetInterface $target = null):AuditInterface
    {
        $audit_class = $this->registry[$audit_class] ?? $audit_class;
        $reflection = new ReflectionClass($audit_class);
        if (!$reflection->implementsInterface(AuditInterface::class)) {
            throw new AuditException("$audit_class does not implement " . AuditInterface::class);
        }
        $target = $target ?? $this->targetFactory->create('none:none');
        $registry = [
            TargetInterface::class => $target,
            $target::class => $target
        ];

        $args = [];
        $construct = $reflection->getMethod('__construct');
        foreach ($construct->getParameters() as $parameter) {
            $name = $parameter->getName();
            if (!$parameter->hasType()) {
                throw new AuditValidationException("{$audit_class} constructor parameter '$name' has no type-hinting.");
            }
            $type = $parameter->getType();
            // Use the provided target when required; resolve other types from the audit service locator.
            $args[$name] = $registry[(string) $type] ?? $this->getService((string) $type, $audit_class);
        }
        $audit = $reflection->newInstance(...$args);

        $attributes = [];
        do {
            $attributes = array_merge($attributes, $reflection->getAttributes(UseService::class));
            $reflection = $reflection->getParentClass();
        } while ($reflection);

        if (empty($attributes)) {
            return $audit;
        }

        do {
            $service = array_pop($attributes)->newInstance();
            $this->getService($service->id, $audit_class);
            $service->inject($audit, $this->container);
        } while (count($attributes));

        return $audit;
    }

    private function getService(string $id, string $audit_class): mixed
    {
        if (!$this->container->has($id)) {
            throw new AuditValidationException(
                "$audit_class requires the '$id' service, which is not available to audits. "
                . "Services for audits are collected when the container is compiled from audit classes in extension "
                . "Audit directories: ensure the service exists and the audit class is in an Audit directory, then rebuild the container."
            );
        }
        return $this->container->get($id);
    }
}
