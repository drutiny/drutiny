# Events

Drutiny dispatches events with the
[Symfony EventDispatcher](https://symfony.com/doc/current/components/event_dispatcher.html).
To react to them, implement
`Symfony\Component\EventDispatcher\EventSubscriberInterface` and tag the
service `kernel.event_subscriber`:

```php
<?php

namespace Acme\SiteAudit\EventSubscriber;

use Drutiny\AuditResponse\AuditResponse;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class FailureLogger implements EventSubscriberInterface
{
    public function __construct(protected LoggerInterface $logger) {}

    public static function getSubscribedEvents(): array
    {
        return ['policy.audit.response' => 'onResponse'];
    }

    public function onResponse(AuditResponse $response): void
    {
        if ($response->state->isFailure()) {
            $this->logger->notice('{policy} failed.', ['policy' => $response->policy->name]);
        }
    }
}
```

```yaml
services:
  Acme\SiteAudit\EventSubscriber\FailureLogger:
    autowire: true
    tags: [kernel.event_subscriber]
```

## Drutiny events

Event | Object | When
----- | ------ | ----
`application.run` | `GenericEvent` with `input`, `output`, `name` and `version` | Drutiny starts.
`command.exit` | `GenericEvent` with `command`, `input`, `output`, `exitCode` and `runtime` | A command finishes.
`target.load` | `GenericEvent` with `target` | A target has loaded.
`audit` | `GenericEvent` with `class`, `policy`, `outcome` and `uri` | An audit finishes.
`policy.audit.response` | `Drutiny\AuditResponse\AuditResponse` | A policy result is ready.
`report.create` | `Drutiny\Report\Report` | A report is created.
`status` | `Drutiny\Event\RuntimeDependencyCheckEvent` | `drutiny status` runs. Call `addDependency()` to add your own checks.

Symfony Console's events, such as `console.command` and `console.error`,
are dispatched too.

Some audits run in child processes, so events from those audits are
dispatched in the child process.
