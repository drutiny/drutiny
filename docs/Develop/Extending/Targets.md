# Targets

A target type loads a site's metadata and decides how commands reach it.
Add one when Drutiny can't reach your sites with the
[built-in types](../../Usage/Target.md#built-in-target-types), for example
for a hosting platform with its own CLI.

## Create a target type

Extend `Drutiny\Target\Target`, name the type with `#[AsTarget]`, and
implement `getId()` and `parse()`. `parse()` receives the part of the
target reference after the colon, and the URI from `--uri`, if one was
given.

```php
<?php

namespace Acme\SiteAudit\Target;

use Drutiny\Attribute\AsTarget;
use Drutiny\Target\Target;
use Drutiny\Target\TargetInterface;
use Drutiny\Target\TargetSourceInterface;

#[AsTarget(name: 'inventory')]
class InventoryTarget extends Target implements TargetSourceInterface
{
    private const SITES = [
        'marketing' => 'https://www.example.com',
        'intranet' => 'https://intranet.example.com',
    ];

    public function getId(): string
    {
        return $this['inventory.name'];
    }

    public function parse(string $data, ?string $uri = null): TargetInterface
    {
        $this['inventory.name'] = $data;
        $this->setUri($uri ?? self::SITES[$data]);
        return $this;
    }

    public function getAvailableTargets(): array
    {
        $targets = [];
        foreach (self::SITES as $name => $uri) {
            $targets[] = ['id' => $name, 'uri' => $uri, 'name' => ucfirst($name)];
        }
        return $targets;
    }
}
```

Register it with the `target` tag:

```yaml
services:
  _defaults:
    autowire: true
    autoconfigure: true

  Acme\SiteAudit\Target\InventoryTarget:
    tags: [target]
```

```bash
drutiny target:list inventory
drutiny target:info inventory:intranet
drutiny profile:run <profile> inventory:marketing
```

Implement `Drutiny\Target\TargetSourceInterface` (as above) to support
`target:list`. Each item needs an `id`, and can have a `uri` and `name`.

Throw the exceptions in `Drutiny\Target\Exception` when a target can't
load, such as `TargetNotFoundException` or `TargetLoadingException`.

To build on Drush, extend `Drutiny\Target\DrushTarget` instead and set the
`drush.alias` property before calling `parent::parse()`. The bundled
`pantheon` target works this way.

## Properties

Targets store metadata as properties. Set them with array syntax:
`$this['inventory.name'] = $data`. Dots create nested properties.
`setUri()` also sets `uri` and `domain`.

Properties are available to policies, to `target:info`, and to commands as
environment variables (`inventory.name` becomes `$INVENTORY_NAME`).

For values that are expensive to work out, register a lazy property. It is
only computed when something reads it:

```php
$this->registerLazyProperty('inventory.owner', fn () => $this->lookUpOwner());
```

## Transports

A transport decides how `execute()` runs commands. Targets use
`LocalTransport` by default. Override `loadTransport()` to change it, or
call `setTransport()`:

Transport | Runs commands
--------- | -------------
`Drutiny\Target\Transport\LocalTransport` | On the machine running Drutiny.
`Drutiny\Target\Transport\SshTransport` | Over SSH. Configure with `setConfig('Host', ...)`, `setConfig('User', ...)` and other SSH options.
`Drutiny\Target\Transport\DockerTransport` | In a Docker container, with `setContainer($name)`.

The constructor is shared with every target, so get what you need from the
protected properties: `$this->localCommand` (runs local commands, with
caching), `$this->logger` and `$this->eventDispatcher`. Use
`$this->localCommand->run($command, $processor)` to call a platform CLI
while parsing the target.

## Target services

Target services, such as `drush`, are helpers that run through the target's
transport. Audits get them with `$this->target->getService('drush')`.

To add one, implement `Drutiny\Target\Service\ServiceInterface`, name it
with `#[AsService(name: '...')]`, and tag it `service`. Its constructor can
ask for `Drutiny\Target\Transport\TransportInterface`, which Drutiny
provides from the target, and for other services by type.

```php
#[AsService(name: 'wp')]
class WpCli implements ServiceInterface
{
    public function __construct(protected TransportInterface $transport) {}

    public function optionGet(string $name): string
    {
        return $this->transport->send(
            Process::fromShellCommandline('wp option get ' . escapeshellarg($name)),
            fn (string $output) => trim($output)
        );
    }
}
```

```yaml
services:
  Acme\SiteAudit\Service\WpCli:
    autowire: false
    tags: [service]
```

Set `autowire: false` (or `#[Autoconfigure(autowire: false)]` on the class),
because the transport is provided at run time, not by the container.
