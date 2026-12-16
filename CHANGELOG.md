# Changelog

All notable changes to this project are documented in this file. The format is
based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this
project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [4.0.0] - Unreleased

Drutiny 4.0 upgrades to Symfony 8 and removes general access to the service
container from audits, commands and factories. Extensions should review the
breaking changes below. See [SYMFONY-MODERNIZATION-AUDIT.md](SYMFONY-MODERNIZATION-AUDIT.md)
for the full migration inventory.

### Breaking changes

#### Platform

- PHP `^8.4.1` is required (was `^8.1`).
- Symfony components are upgraded from 6.x to 8.2 (`symfony/yaml` resolves to
  7.4 until `cebe/php-openapi` supports Yaml 8). Extension classes that extend
  Symfony classes must use Symfony 8 signatures, for example
  `Command::configure(): void`, `Command::execute(): int`,
  `CompilerPassInterface::process(): void`,
  `EventSubscriberInterface::getSubscribedEvents(): array` and
  `SignalableCommandInterface::handleSignal(int $signal, int|false $previousExitCode = 0): int|false`.
- `fiasco/async`, `fiasco/symfony-console-style-markdown` and
  `fiasco/tabular-openapi` are no longer dependencies. Extensions that used
  them must require them directly.
- The `csv` report format is removed.

#### Audits

- **`Audit::$container` is removed**, and `Audit::__construct()` no longer takes
  a container argument. Reading `$this->container` in an audit throws a
  `LogicException` with migration steps. To migrate:
  - Declare services used in `#[DataProvider]` or `gather()` methods as typed
    method arguments.
  - Declare other services with
    `#[UseService(id: 'service.id', method: 'setterName')]` on the audit class
    and store them in the setter. Traits cannot carry the attribute, so declare
    it on each class that uses the trait.
- Audit dependencies (constructor types, `#[DataProvider]`/`gather()` argument
  types and `#[UseService]` IDs) are collected when the container is compiled,
  from audit classes in extension `Audit` directories. An audit that needs a
  service that was not collected fails with an `AuditValidationException`
  explaining the fix. In production installs the compiled container is cached
  by config-file contents, so rebuild the container after an extension update
  that adds new audit dependencies.
- `RuntimeAnalysis` only loads services tagged `audit.runtime`. Policies whose
  `services` parameter names other service IDs fail until those services are
  tagged. No core service is tagged by default.
  `RuntimeAnalysis::getRuntime()` no longer takes a container argument.
- Classes using `Drutiny\Http\Audit\HttpTrait` must declare
  `#[UseService(id: 'http.client', method: 'setHttpClientFactory')]`; the
  `Http` base class already does. Otherwise the trait throws
  `ServiceNotInjectedException`.
- Classes using the cloudflare `ApiEnabledAuditTrait` must declare
  `#[UseService(id: 'cloudflare.api', method: 'setCloudflareApi')]`.
- `AuditFactory::extractClassNameFromFile()` is removed; audit discovery moved
  to `Drutiny\Audit\AuditClassFinder`.
- Cloudflare audits use the `AbstractAnalysis` default for `expression`
  (`'true'`) instead of `''`.

#### Console

- `Drutiny\Console\Command\AbstractBaseCommand` is removed: constructing a
  subclass throws a `LogicException` with migration steps. The `#[Autoload]`
  attribute is removed. Extend Symfony's `Command`, inject services through
  the constructor, and rename `doExecute()` to `execute()`.
- Commands implementing `ContainerAwareInterface` no longer receive the
  container.
- Named commands are loaded lazily. `Application::find()` returns a
  `Symfony\Component\Console\Command\LazyCommand` for commands with a
  compile-time name and description; call `getCommand()` for the concrete
  instance.
- `Drutiny\Console\Application`'s constructor takes a logger, a PHP-logger
  closure and the log file handler instead of the container.
- The plugin commands (`plugin:list`, `plugin:setup`, `plugin:view`,
  `plugin:delete`) take a `PluginFactory` instead of the container. Plugin
  collection commands are `PluginCollectionActionCommand` instances.
- `UpdateManager::create()` is removed; use `UpdateManager::createFromServices()`.

#### Services and factories

- **Core services are private** (`_defaults: public: false` in `drutiny.yml`).
  Only `Drutiny\Console\Application` and `event_dispatcher` can be fetched
  from the container by ID; inject everything else. Extension config files
  keep their own `_defaults`.
- **The container can no longer be autowired.** The aliases for
  `Psr\Container\ContainerInterface`,
  `Symfony\Component\DependencyInjection\ContainerInterface`, `Container`,
  `ContainerBuilder` and `TaggedContainerInterface` are removed. Services
  type-hinting one of these must inject the specific services they need, or
  receive a service locator.
- Twig's `ContainerRuntimeLoader` only loads services tagged `twig.runtime`
  (keyed by the tag's `key` attribute or the service ID).
  `Environment::getRuntime()` can reach `MarkdownRuntime`, `Settings`,
  `Console\Helper\User`, `TwigEvaluator` and `Psr\Log\LoggerInterface`;
  classes implementing `Twig\Extension\RuntimeExtensionInterface` are tagged
  automatically. Tag any other service that templates or helpers fetch with
  `getRuntime()`.

- The global `drutiny()` helper, which returned the kernel's service
  container, is removed. Inject the services you need instead.
- `AuditResponse::import()` is removed. It was unreachable and failed if
  called; serialized `AuditResponse` objects already contain the whole
  `Policy` and unserialize without the container.

- `Drutiny\Http\Client`'s constructor requires a `LoggerInterface` as its fourth
  argument, and its container argument only needs to provide the HTTP
  middleware services.
- Factories that previously received the whole container now receive scoped
  service locators: `CacheFactory`, `DomainSource`, `StoreFactory`,
  `FormatFactory`, `TargetFactory`, `PolicyFactory`, `ProfileFactory`,
  `PluginFactory`, `ServiceFactory` and `AuditFactory`. Code constructing them
  by hand must provide a container that contains the services they look up.
- `#[UseService]` decorators on container services receive a locator holding
  only the injected service.
- Bulk: `QueueServiceFactory::$registry` is removed (transports come from a
  locator), `BulkEventSubscriber::commandRun()` takes a
  `ConsoleCommandEvent`, and `WorkCommand` uses constructor injection.
- Cloudflare: `Client::__construct()` no longer takes a container.
- `cache.global` is now an alias of `cache.filesystem` rather than a separate
  pool, so it is no longer listed by `CacheFactory` and can't be fetched from
  it by name. `policy.factory` and `profile.factory` are aliases of
  `Drutiny\PolicyFactory` and `Drutiny\ProfileFactory`, so audits and
  commands share one factory instance.
- Unused service IDs are removed: `yaml`, `assessment`, `Drutiny\Assessment`,
  `Drutiny\Entity\DataBag`, `Parsedown` (deprecated), `progress_bar` and
  `style`. Reference the class instead.
  The unused `config.old_path` parameter is removed.

### Deprecated

- Passing a `Container` to `Settings::__construct()`; pass a
  `ParameterBagInterface` instead.

### Added

- The `twig.runtime` service tag.
- `Drutiny\Audit\Exception\ServiceNotInjectedException`, thrown when an audit
  needs a `#[UseService]` service that was not injected.
- The `audit.runtime` service tag and `audit.runtime_services` locator.
- The `audit.service_locator` service: the services available to audits.
- `drutiny.production.yml`, which sets `twig.debug: false` for released
  builds, and the `twig.auto_reload` parameter (default `true`).

### Fixed

- `Audit::withPolicy()` always failed because audits are not container
  services; it now builds the audit through `AuditFactory`.
- `AbstractComparison::compare()` always failed because it requested an
  undefined `expression_language` service; it now uses the audit's syntax
  processor.
- Every concrete cloudflare audit failed to construct because it redefined
  parameters declared by `AbstractAnalysis`, which also broke `audit:list`.
- The bulk log level was never applied because `BulkEventSubscriber` listened
  for an event that is no longer dispatched.
- Progress output no longer appears on machine-readable stdout.
