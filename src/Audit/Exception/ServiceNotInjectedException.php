<?php

namespace Drutiny\Audit\Exception;

/**
 * Thrown when an audit requires a service that was not injected.
 *
 * Audits receive declared dependencies through the #[UseService] attribute.
 * Traits cannot carry that attribute, so the class using the trait must
 * declare it.
 */
final class ServiceNotInjectedException extends AuditException
{
    public static function create(object $audit, string $serviceId, string $method): self
    {
        $class = $audit::class;
        return new self("$class requires the '$serviceId' service but it was not injected. Add #[UseService(id: '$serviceId', method: '$method')] to $class.");
    }
}
