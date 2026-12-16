# Sources

Sources supply policies and profiles. Drutiny's `localfs` sources read YAML
files from disk. Add a source to load them from somewhere else, such as an
API or a database.

## Policy sources

Extend `Drutiny\PolicySource\AbstractPolicySource`, name the source with
`#[AsSource]`, and implement `doGetList()`. It returns policy definitions
keyed by policy name, in the same shape as a policy YAML file:

```php
<?php

namespace Acme\SiteAudit\PolicySource;

use Drutiny\Attribute\AsSource;
use Drutiny\LanguageManager;
use Drutiny\PolicySource\AbstractPolicySource;

#[AsSource(name: 'acme', weight: 10)]
class BuiltInPolicies extends AbstractPolicySource
{
    protected function doGetList(LanguageManager $languageManager): array
    {
        return [
            'Acme:HomepageOk' => [
                'name' => 'Acme:HomepageOk',
                'title' => 'Home page returns 200',
                'class' => 'Drutiny\Http\Audit\HttpAnalysis',
                'description' => 'The home page should load.',
                'uuid' => 'acme-homepage-ok',
                'language' => 'en',
                'parameters' => ['failIf' => 'status_code != 200'],
                'success' => 'The home page returned {{ status_code }}.',
                'failure' => 'The home page returned {{ status_code }}.',
            ],
        ];
    }
}
```

```yaml
services:
  _defaults:
    autowire: true
    autoconfigure: true

  Acme\SiteAudit\PolicySource\BuiltInPolicies:
    tags: [policy.source]
```

Things to know:

- Each definition needs at least `name`, `title`, `class`, `description` and
  a unique `uuid`.
- Only return policies in `$languageManager->getCurrentLanguage()`.
- If your list is expensive to fetch, put only summary fields in
  `doGetList()` and override `doLoad(array $definition)` to fetch the full
  policy. Call `parent::doLoad()` with the full definition to build the
  `Drutiny\Policy`.
- `#[AsSource]` arguments: `name`, `weight` and `cacheable`. Sources are
  read in order of weight, lowest first. When two sources have a policy with
  the same name, the source read last (the highest weight) wins. The
  `localfs` source has weight `-10`. `cacheable` defaults to `true`.
  Cacheable sources keep their lists for `sources.ttl`
  seconds; `policy:update` and `cache:clear --include-source-cache`
  refresh them.
- Drutiny injects the `$source` and `$cache` constructor arguments. If you
  add a constructor, keep those two argument names.
- Register the service with the class name as its ID.
- Implement `Drutiny\PolicySource\PushablePolicySourceInterface` to support
  `policy:push`.

## Profile sources

Profile sources work the same way. Extend
`Drutiny\ProfileSource\AbstractProfileSource`, add `#[AsSource]`, implement
`doGetList()`, and tag the service `profile.source`. Each definition needs
`name`, `title`, `description` and `uuid`, plus the
[profile fields](../Profile/GettingStarted.md#fields). The constructor also
receives a `$profileFactory`.

## Domain sources

Domain sources supply lists of URIs for `profile:run --domain-source`.
Extend `Drutiny\DomainList\AbstractDomainList`, name it with
`#[Drutiny\Attribute\Name('...')]`, implement `getDomains()` and
`getInputOptions()`, and tag the service `domain_list`. Options you return
from `getInputOptions()` become command options prefixed with the source
name, such as `--domain-source-yaml-filepath`. See
`Drutiny\DomainList\DomainListYamlFile` for an example.
