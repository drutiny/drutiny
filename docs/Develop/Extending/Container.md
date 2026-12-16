# The service container

Drutiny is built on the
[Symfony DependencyInjection](https://symfony.com/doc/current/components/dependency_injection.html)
component. Every [extension](../GettingStarted.md#how-drutiny-finds-extensions)
registers its services in one shared container, which Drutiny compiles
when it starts.

## Register services

Register services in your extension's `drutiny.yml` file, using Symfony's
YAML service syntax:

```yaml title="drutiny.yml"
parameters:
  acme.api_url: https://api.example.com

services:
  _defaults:
    autowire: true
    autoconfigure: true

  Acme\SiteAudit\ReleaseChannel: ~

  Acme\SiteAudit\ApiClient:
    arguments:
      $baseUrl: '%acme.api_url%'
```

Things to know:

- **`_defaults` and `_instanceof` only apply to the file they are in.**
  Drutiny's own `drutiny.yml` tags classes such as commands and targets
  automatically, but that doesn't apply to your file. Add the
  [tags](#service-tags) your services need yourself.
- **Drutiny's services are private.** Inject them with constructor
  arguments; you can't fetch them from the container by ID at run time.
  Common ones include `Drutiny\PolicyFactory`, `Drutiny\ProfileFactory`,
  `Drutiny\Target\TargetFactory`, `Drutiny\AuditFactory`,
  `Drutiny\Settings`, `Psr\Log\LoggerInterface`,
  `Symfony\Contracts\Cache\CacheInterface`, `Twig\Environment` and
  `Drutiny\Http\Client`.
- **The container itself can't be injected.** If a service needs several
  services chosen at run time, inject a
  [service locator](https://symfony.com/doc/current/service_container/service_subscribers_locators.html).
- Read parameters at run time with `Drutiny\Settings`:
  `$settings->get('acme.api_url')`.
- You can use a `drutiny.php` file instead of, or as well as,
  `drutiny.yml`. It is a Symfony PHP configuration file with `$container`
  (a `ContainerBuilder`) in scope, which is useful for
  [conditional services](../GettingStarted.md#gate-optional-dependencies).

Drutiny sets these parameters for you: `user_home_dir`, `drutiny_core_dir`
(Drutiny's install directory), `project_dir` (the Composer project root),
`extension.dirs`, `environment` and `version`.

### HTTP clients

`Drutiny\Http\Client` creates [Guzzle](https://docs.guzzlephp.org/) clients
with Drutiny's HTTP middleware (user agent, authorization and caching)
already added:

```php
public function __construct(protected \Drutiny\Http\Client $http) {}

public function fetch(): array
{
    $client = $this->http->create(['base_uri' => 'https://api.example.com/']);
    return json_decode($client->get('status')->getBody(), true);
}
```

Add your own Guzzle middleware by implementing
`Drutiny\Http\MiddlewareInterface` and tagging the service
`http.middleware`.

## Service tags

Tags tell Drutiny what a service is for.

Tag | Use it for | Key attribute
--- | ---------- | -------------
`command` | [Console commands](Commands.md). | `#[AsCommand]`
`target` | [Target types](Targets.md). | `#[AsTarget]`
`service` | [Target services](Targets.md#target-services), such as `drush`. | `#[AsService]`
`format` | [Report formats](Formats.md). | `#[AsFormat]`
`store` | [Report stores](Formats.md#stores). | `#[AsStore]`
`policy.source` | [Policy sources](Sources.md). | `#[AsSource]`
`profile.source` | [Profile sources](Sources.md). | `#[AsSource]`
`domain_list` | [Domain sources](Sources.md#domain-sources) for `--domain-source`. | `#[Name]`
`http.middleware` | Guzzle request middleware. |
`kernel.event_subscriber` | [Event subscribers](Events.md). |
`twig.loader` | Twig template loaders. See [custom templates](../Profile/GettingStarted.md#formattemplate). |
`twig.runtime` | Services that Twig helpers fetch with `Environment::getRuntime()`. Classes implementing `Twig\Extension\RuntimeExtensionInterface` are tagged automatically. | Optional `key`
`audit.runtime` | Services that policies can load with `Drutiny\Audit\RuntimeAnalysis`. | 
`cache` | Cache pools that `cache:clear` should clear. |

The key attribute is a PHP attribute on the service class that sets the name
the service is registered under, such as the target type `ddev`.

[Plugins](Plugins.md) don't need a tag: any registered service with a
`#[Plugin]` attribute is a plugin.

### Expose services to policies

`Drutiny\Audit\RuntimeAnalysis` lets a policy load services and call them
from its expressions. Only services tagged `audit.runtime` can be loaded:

```yaml
# drutiny.yml
services:
  Acme\SiteAudit\ReleaseChannel:
    tags: [audit.runtime]
```

```yaml
# A policy
class: Drutiny\Audit\RuntimeAnalysis
parameters:
  services:
    channel: Acme\SiteAudit\ReleaseChannel
  failIf: channel.current() != 'stable'
```

Services can be used in expressions such as `failIf` and `variables`, but
not in messages. Use `variables` to store the values you want to show.

## Compiler passes

A [compiler pass](https://symfony.com/doc/current/service_container/compiler_passes.html)
changes service definitions while the container is built, for example to
collect tagged services. Register yours in a `compiler.drutiny.yml` file in
your extension directory:

```yaml title="compiler.drutiny.yml"
# compiler.drutiny.yml
compiler_pass:
  # A class with no constructor arguments.
  acme.collect: Acme\SiteAudit\DependencyInjection\CollectPass

  # A class with constructor arguments.
  acme.registry:
    class: Drutiny\DependencyInjection\RegistryLocatorPass
    args: ['acme.thing', 'acme.thing.registry', Acme\SiteAudit\ThingFactory]
```

Compiler pass classes implement
`Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface`. Use
the `#[Drutiny\Attribute\CompilerPass(type: ..., priority: ...)]` attribute
to set when the pass runs. By default it runs before optimisation with
priority `0`.

Drutiny's own passes are listed, with comments, in its
`compiler.drutiny.yml`. Two are useful to reuse:

- `Drutiny\DependencyInjection\TagCollectionPass(tag, parameter)` collects
  the IDs of services with a tag into a container parameter.
- `Drutiny\DependencyInjection\RegistryLocatorPass(tag, parameter, consumer)`
  does the same, and injects a service locator of those services into the
  consumer service's `$container` argument.

## Container caching

In the `dev` environment, Drutiny rebuilds the container on every run. In
`production` (when Composer dev dependencies aren't installed), it caches the
compiled container in the project's `.cache` directory and rebuilds it only
when a configuration file's contents change. If the project directory isn't
writable (for example, inside a phar), the container is cached in a
`drutiny-<hash>` directory under the system temp directory instead. Run
`drutiny cache:clear` to force a rebuild, for example after you deploy new
audit classes.
