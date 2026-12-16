# Building on Drutiny

Drutiny is a framework as well as a tool. You can require it with Composer
and build your own auditing tool, with your own audits, policies, profiles,
targets, report formats and commands. This page walks through setting up
such a project and explains how Drutiny finds your code.

## Before you start

You should know:

- PHP 8.4 object-oriented programming, including
  [attributes](https://www.php.net/manual/en/language.attributes.overview.php)
  and enums.
- [Composer](https://getcomposer.org) and PSR-4 autoloading.
- The basics of the
  [Symfony service container](https://symfony.com/doc/current/service_container.html).
  Drutiny is built on Symfony components, and your extension registers its
  services in the same container.

## Create a project

Start with a Composer project that requires Drutiny and autoloads your
namespace:

```json
{
    "name": "acme/site-audit",
    "type": "project",
    "description": "Acme's custom Drutiny auditing tool.",
    "require": {
        "drutiny/drutiny": "^4.0"
    },
    "autoload": {
        "psr-4": {
            "Acme\\SiteAudit\\": "src/"
        }
    }
}
```

Then add a `drutiny.yml` file to the project root. Its presence makes the
project directory a Drutiny **extension**:

```yaml title="drutiny.yml"
# drutiny.yml
services:
  _defaults:
    autowire: true
    autoconfigure: true
```

A typical project layout looks like this:

```text
acme-site-audit/
├── composer.json
├── drutiny.yml               # Services and parameters.
├── dependencies.drutiny.yml  # Optional: custom expression functions.
├── twig.drutiny.yml          # Optional: custom Twig filters, functions and tests.
├── compiler.drutiny.yml      # Optional: custom compiler passes.
├── Policies/
│   └── ReleaseChannel.policy.yml
├── Profiles/
│   └── acme.profile.yml
└── src/
    ├── Audit/
    │   └── ReleaseChannelAnalysis.php
    ├── Command/
    ├── Format/
    └── Target/
```

Run `composer install`, then run your tool with `./vendor/bin/drutiny`.

## How Drutiny finds extensions

An extension is any directory that contains a `drutiny.yml`,
`drutiny.yaml` or `drutiny.php` file (or a `drutiny.<environment>.*`
variant). Drutiny looks for them in:

1. the current working directory,
2. `~/.drutiny/`,
3. the Composer project root,
4. every package in `vendor/`, and
5. the packages bundled in `drutiny/drutiny`'s `packages/` directory, if
   their [dependency gates](#gate-optional-dependencies) are met.

Each file is loaded into the same service container. Files earlier in the
list take precedence, so your project can override Drutiny's parameters and
services. This also means a Composer package you publish with a
`drutiny.yml` file is picked up automatically when someone installs it next
to Drutiny.

Within each extension directory, Drutiny also discovers:

What | Where
---- | -----
Audit classes | PHP files in any `Audit` directory inside the extension. See [audit discovery](Audit/GettingStarted.md#where-audit-classes-live).
Policies | `*.policy.yml` files in the extension directory or one directory below it, such as `Policies/`.
Profiles | `*.profile.yml` files in the extension directory or one directory below it, such as `Profiles/`.
Expression functions | A `dependencies.drutiny.yml` file. See [custom expression functions](Policy/TwigExtensions.md#custom-expression-functions).
Twig filters, functions and tests | A `twig.drutiny.yml` file. See [custom Twig helpers](Policy/TwigExtensions.md#custom-twig-filters-functions-and-tests).
Compiler passes | A `compiler.drutiny.yml` file. See [The service container](Extending/Container.md).

!!! note "Caching"
    Drutiny caches the list of `vendor/` packages that contain a
    `drutiny.yml` file, and, in the `production` environment, the compiled
    service container. Run `drutiny cache:clear` after you add or remove a
    Composer package with a `drutiny.yml`, or after you deploy changes to
    audit classes in production.

## Your first audit, policy and profile

The rest of the developer docs explain each part in detail. As a quick
example, here is a service, an audit that uses it, a policy that configures
the audit and a profile that runs it.

Register the service in `drutiny.yml`:

```yaml title="drutiny.yml"
services:
  _defaults:
    autowire: true
    autoconfigure: true

  Acme\SiteAudit\ReleaseChannel: ~
```

```php
<?php
// src/ReleaseChannel.php

namespace Acme\SiteAudit;

class ReleaseChannel
{
    public function current(): string
    {
        return 'stable';
    }
}
```

Write the audit class. It gathers data and stores it as a token called
`channel`:

```php
<?php
// src/Audit/ReleaseChannelAnalysis.php

namespace Acme\SiteAudit\Audit;

use Acme\SiteAudit\ReleaseChannel;
use Drutiny\Attribute\DataProvider;
use Drutiny\Attribute\Parameter;
use Drutiny\Attribute\Type;
use Drutiny\Attribute\Version;
use Drutiny\Audit\AbstractAnalysis;

#[Version('1.0')]
#[Parameter(
    name: 'expected',
    description: 'The release channel the site should use.',
    type: Type::STRING,
    default: 'stable'
)]
class ReleaseChannelAnalysis extends AbstractAnalysis
{
    #[DataProvider]
    protected function gatherChannel(ReleaseChannel $channel): void
    {
        $this->set('channel', $channel->current());
    }
}
```

Write a policy that uses the audit and decides the outcome from its tokens:

```yaml
# Policies/ReleaseChannel.policy.yml
title: Site uses the expected release channel
name: Acme:ReleaseChannel
class: Acme\SiteAudit\Audit\ReleaseChannelAnalysis
description: Ensures the site is on the {{ expected }} release channel.
parameters:
  expected: stable
  failIf: channel != expected
success: The site is on the {{ channel }} channel.
failure: The site is on the {{ channel }} channel, not {{ expected }}.
severity: high
tags:
  - Acme
```

Write a profile that runs it:

```yaml
# Profiles/acme.profile.yml
title: Acme baseline
description: Acme's baseline checks.
policies:
  Acme:ReleaseChannel: {}
```

Try it out:

```bash
./vendor/bin/drutiny audit:list | grep Acme
./vendor/bin/drutiny policy:audit Acme:ReleaseChannel none:none
./vendor/bin/drutiny profile:run acme none:none
```

## Gate optional dependencies

If you publish an extension that should only switch on when an optional
Composer package is installed, guard the services in a `drutiny.php` file:

```php title="drutiny.php"
<?php
// drutiny.php

if (class_exists(\Some\Optional\Client::class)) {
    $container->register(\Acme\SiteAudit\OptionalService::class)
        ->setAutowired(true);
}
```

Drutiny's bundled packages use a `package.yml` file with a `requires:` (all
listed packages must be installed) or `requires_any:` (at least one) list
instead. This gate only applies to packages in `drutiny/drutiny`'s own
`packages/` directory.

## Next steps

- [Write policies](Policy/GettingStarted.md)
- [Write profiles](Profile/GettingStarted.md)
- [Write audit classes](Audit/GettingStarted.md)
- [Register services and compiler passes](Extending/Container.md)
- Add [targets](Extending/Targets.md), [report formats](Extending/Formats.md),
  [commands](Extending/Commands.md), [plugins](Extending/Plugins.md),
  [policy and profile sources](Extending/Sources.md) or
  [event subscribers](Extending/Events.md)
- [Upgrade an extension from Drutiny 3](Upgrading.md)
