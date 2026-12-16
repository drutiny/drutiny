# Symfony modernization audit

**Repository snapshot:** 2026-12-16  
**Scope:** Symfony Console, DependencyInjection, related component versions, and opportunities to replace custom wiring with Symfony facilities.  
**Implementation status:** The Symfony 8.2 upgrade is being implemented on branch `4.x-symfony-upgrade-8.2`. The dependency update, Symfony 8 API compatibility changes, and removal of the incompatible `fiasco/async` dependency are complete; the full PHPUnit suite passes.

## Executive summary

The project already uses Symfony components extensively and has a compiled DependencyInjection container, compiler passes, autowiring, autoconfiguration, command tags, and Symfony's Cache, Config, Console, EventDispatcher, Filesystem, Finder, Process, and Yaml components. The main opportunity is not to introduce the full Symfony FrameworkBundle, but to reduce the amount of custom service discovery and container access built around the components already in use, and selectively adopt useful Symfony 8 Console features.

The audit baseline declared PHP `^8.1` and Symfony components `^6.0`, with the main Symfony components on the 6.4 line. The implementation now targets **Symfony 8.2**, followed by **Symfony 8.4 LTS when it lands in November 2027**. The root [composer.json](composer.json) now requires PHP `^8.4.1` and Symfony `^8.2` for the compatible direct components; Composer resolves `symfony/yaml` to 7.4 because `cebe/php-openapi` does not yet allow Yaml 8. The full PHPUnit suite passes on PHP 8.5.12.

**Support-window note:** Symfony 8.2 is maintained only through **July 2027**. Symfony 8.3 is scheduled for **May 2027** and is maintained through January 2028. To avoid a gap before the planned November 2027 LTS, schedule an 8.3 bridge upgrade by July 2027, then move to 8.4 LTS when it is released. Reconfirm exact release dates and PHP requirements against Symfony's release calendar at each transition.

## Upgrade assessment

| Stage | Target | Timing and constraint |
|---|---|---|
| Current upgrade | Symfony 8.2.1 | Current stable; Console and DependencyInjection packages require PHP >=8.4.1. |
| Support bridge | Symfony 8.3 | Scheduled May 2027; upgrade before 8.2 support ends in July 2027. |
| Planned LTS | Symfony 8.4 | Target when released in November 2027; confirm the final PHP floor and package constraints then. |

Version data is from the Symfony [release page](https://symfony.com/releases), [8.2 release details](https://symfony.com/releases/8.2), current [Console](https://packagist.org/packages/symfony/console) and [DependencyInjection](https://packagist.org/packages/symfony/dependency-injection) package metadata, and the [Symfony 8.2 Console documentation](https://symfony.com/doc/8.2/console.html), checked on the date above.

### Dependency implications

- **Completed:** The root manifest now targets Symfony `^8.2` for the compatible direct components and PHP `^8.4.1`. Yaml remains `^7.4 || ^8.0` because `cebe/php-openapi` currently constrains it to 7.x.
- For Symfony 8.2, update the Symfony components together rather than attempting only Console and DependencyInjection. Console 8.2 excludes DI versions below 8.2 and EventDispatcher versions below 8.1. DI 8.2 excludes Config versions below 8.2. Config 8.2 requires Filesystem 7.4 or 8.x, so the existing `^6.0` Filesystem constraint also blocks that combination.
- DI 8.2.1 requires `symfony/service-contracts` `^3.8.1` and `symfony/var-exporter` `^8.1`; Console 8.2.1 accepts `symfony/string` `^7.4.6` or `^8.0.6`, and depends on the deprecation and service contracts plus PHP polyfills. Let Composer resolve these transitive dependencies rather than adding direct requirements without a direct code use. The lock currently has contracts 3.8.1, string 7.4.26, and var-exporter 7.4.22 ([composer.lock](composer.lock#L4074), [composer.lock](composer.lock#L4162), [composer.lock](composer.lock#L4420)).
- **Completed:** The root PHP floor and Symfony component constraints have been updated. The separately maintained package manifests remain unchanged, as their compatibility policies are independent of this root upgrade.
- **Completed:** Bundled packages no longer have their own `composer.json`; their optional dependencies are declared in `package.yml` gates and the root `suggest` list. `plugin-distro-common` is removed, and bulk is verified with `php-amqplib` 3.8 and `aws-sdk-php` 3.415.
- There are other third-party dependencies and development-version constraints in the root manifest. Use Composer's conflict diagnostics to identify actual blockers rather than assuming these are compatible or incompatible.

### Upgrade workflow and validation

1. **Completed:** Set the root PHP floor to `^8.4.1` and updated compatible Symfony component constraints to `^8.2`.
2. **Completed:** Resolved Composer conflicts by replacing `fiasco/async`; its EventDispatcher 6 constraint prevented the Symfony 8.2 component set from resolving.
3. **Completed:** Updated `composer.lock` and adjusted application APIs to Symfony 8 signatures, including compiler passes and Console command hooks.
4. **Validated:** `composer validate --no-check-publish` and `composer check-platform-reqs` passed; `php bin/drutiny list` works; the full PHPUnit suite passes (73 tests, 502 assertions) on PHP 8.5.12.
5. **In progress:** Adopt the Symfony 8 feature opportunities below incrementally; they are not prerequisites for this dependency upgrade. Lazy command loading is complete.
6. Track the 8.3 release and support deadline; perform the bridge upgrade by July 2027. Re-run the same compatibility and deprecation checks against 8.4 LTS when it becomes available in November 2027.

## Symfony 8 feature adoption

Prioritize features that remove existing custom wiring or simplify related command flows; avoid adopting a feature solely because it is new.

- **Lazy command loading — completed:** `AddConsoleCommandPass` now mirrors the `command` tag to `console.command` and delegates to Symfony's own `AddConsoleCommandPass`, which builds a `ContainerCommandLoader` and `LazyCommand` wrappers. All core commands declare `#[AsCommand]` names and descriptions, so `list` and command lookup no longer construct command services; plugin collection commands are tagged with their names and descriptions at compile time. Commands without a compile-time name, such as extension commands that call `setName()` in `configure()`, are still added eagerly. Commands that override `isEnabled()` are wrapped with deferred enablement so disabled commands stay hidden. `Application::find()` now returns a `LazyCommand` for named commands; use `getCommand()` to reach the concrete instance.
- **Subcommands and method-based commands:** Symfony 8.2 adds built-in command subcommand trees; method-based commands arrived in 8.1. Assess whether tightly related command families can share dependencies and use a class with attributed methods instead of separate boilerplate command classes. In particular, review the generated list/add/delete commands in `AddPluginCommandsPass`; preserve separate services where each plugin collection requires distinct runtime context.
- **Typed command arguments and options:** For commands with repetitive `InputDefinition`/`configure()` plumbing, assess the Console argument/option attributes and method-based command invocation to bind typed inputs directly. Keep `InputInterface` for commands with highly dynamic input definitions.
- **Dynamic command help:** Symfony 8.2 allows callable command descriptions/help text. Consider this for plugin-derived command metadata only if help currently duplicates configuration or becomes stale; otherwise static `#[AsCommand]` metadata is simpler.
- **Command concurrency:** Symfony 8.2 adds a TTL argument to `LockableTrait::lock()`. Evaluate it for commands that mutate shared state and may overlap (such as update or cleanup jobs). Add `symfony/lock` and configure a shared lock store only if the required cross-process or cross-host semantics justify the dependency; an in-process or local-file lock is not sufficient for distributed coordination.
- **Modern DI injection:** Use autowiring and autoconfiguration, `#[AsCommand]`, tagged iterators/locators, and constructor injection to replace generic compiler-pass and container lookups. These are established Symfony DI patterns rather than all being new in 8.2; the upgrade is an opportunity to standardize on them.

## Design and code-reduction opportunities

### 1. Reduce global container access — highest leverage

The service defaults make every service public, and the container itself is aliased under several container interfaces in [drutiny.yml](drutiny.yml#L46-L49) and [drutiny.yml](drutiny.yml#L91-L102). Many classes then use `ContainerInterface::get()` to resolve services dynamically. This bypasses constructor type checking and keeps the service container coupled to application code.

Prefer private services by default, constructor injection of the concrete dependency or a narrow interface, and explicit factories for genuinely dynamic construction. Symfony's best-practices guide specifically recommends private services and autowiring/autoconfiguration. Keep a narrowly scoped service locator only where the input truly selects a service at runtime.

The Console application now receives its logger and log handler directly instead of fetching them from the container. Its PHP error logger is created lazily for each command, retaining the current handlers. The updater's configured factory also receives explicit dependencies; its old container-based factory remains available for compatibility.

The HTTP client receives its logger directly and uses a middleware-only locator. Plugin commands use `PluginFactory`, backed by a locator built from the plugin registry after extension compiler passes. Manually constructed `Http\Client` instances now require a logger as the fourth constructor argument, and manually constructed plugin commands require a `PluginFactory`; container-managed services are wired automatically.

### 2. Replace hand-built registries with tagged iterators/locators where possible

The project builds several registries by scanning service tags and storing IDs in container parameters. `CacheFactory`, `DomainSource`, `StoreFactory`, `FormatFactory`, `TargetFactory`, `PolicyFactory`, and `ProfileFactory` now receive narrow Symfony service locators built from those registries, preserving service IDs, extension-defined keys, and service lifetimes while avoiding access to unrelated services. The registry parameters remain available for compatibility. Manually constructed policy and profile factories still accept any PSR-11 container containing the source services. `ServiceFactory` builds target services with a runtime transport, so it keeps constructor reflection but now receives a locator of only the dependency types those services declare ([TargetServiceLocatorPass](src/DependencyInjection/TargetServiceLocatorPass.php)). One plain `TagCollectionPass` registry remains ([source](src/DependencyInjection/TagCollectionPass.php)): `source.cache.registry`, which is only a list of cache IDs merged into `cache:clear`'s cache selection.

Apply this selectively. Domain-specific identifiers, aliases, plugin activation rules, and validation are real application behavior and may still belong in a registry or factory. Reduce only the generic service-discovery and resolution code.

### 3. Simplify command wiring and injection

Commands are tagged through `_instanceof` and registered by a custom compiler pass. The Symfony 8 upgrade removed the legacy `ContainerAwareInterface` reflection/injection branch and now uses the supported `Application::addCommand()` API ([AddConsoleCommandPass](src/DependencyInjection/AddConsoleCommandPass.php)). All core commands now declare `#[AsCommand]` metadata, and the core `cache:clear` and `self-update` commands use constructor injection; the updater uses a lazy service closure to avoid a circular application dependency. The property-based service loading in `AbstractBaseCommand` and the `#[Autoload]` attribute are removed; the class remains only to throw a `LogicException` with migration steps when an extension command still extends it ([source](src/Console/Command/AbstractBaseCommand.php)).

Move remaining commands and plugins toward constructor injection and Symfony's native command/autoconfiguration conventions (including `#[AsCommand]` where useful). Remove the property autoload mechanism only after compatible plugin callers migrate. Retain the custom application behavior that is actually needed—such as logging, timing, and command lifecycle events—rather than replacing the application wholesale.

### 4. Keep custom compiler passes only for application-specific behavior

The project has multiple passes for tags, sources, plugin attributes, command registration, and service decoration. Some of these are useful product-specific extensions; others recreate standard DI features. Review each pass and classify it as:

- **Keep:** dynamic plugin configuration/activation, custom aliases, or construction rules that cannot be expressed as ordinary service configuration.
- **Simplify:** generic service tagging, collection injection, and command discovery that can use Symfony autoconfiguration, tagged iterators/locators, and constructor injection.

**Completed:** `AddPluginCommandsPass` now runs before optimization and generates the list/add/delete commands from a single action map on `PluginCollectionCommand`, tagging each with its name and description instead of adding it to the application directly ([source](src/DependencyInjection/AddPluginCommandsPass.php)). Generated commands are `PluginCollectionActionCommand` instances, a minimal `Command` subclass required by Symfony's command pass. The remaining passes should be classified individually with the criteria above.

### 5. Modernize event contracts

The code dispatches `GenericEvent` instances with string names and array payloads in the Console application ([source](src/Console/Application.php#L50-L60), [source](src/Console/Application.php#L94-L106)) and Kernel ([source](src/Kernel.php#L357-L364)). Introduce small typed event classes for stable domain events and use the dispatcher interface for injection. Existing `EventSubscriberInterface` use is already aligned with Symfony; keep subscribers autoconfigured. This improves discoverability and static analysis, though it is less likely to reduce code than the DI registry work.

### 6. Reuse Symfony's config and filesystem utilities in the bootstrap

The custom [Kernel](src/Kernel.php#L84-L120) discovers extension configuration, decides whether to rebuild, dumps the PHP container, and manages old cache files itself; it also implements extension discovery and refresh logic ([source](src/Kernel.php#L238-L354)). Review whether Symfony Config's `ConfigCache` and resource tracking can replace parts of that cache lifecycle. Symfony Filesystem is already a dependency and registered as a service; use it consistently for filesystem operations where it meaningfully improves error handling and portability.

This is not a recommendation to add FrameworkBundle just to obtain a kernel. The project is a component-based CLI/library, and the existing Kernel may be appropriate for its extension model. First simplify cache invalidation and discovery responsibilities without changing their observable behavior.

### 7. Audit custom audit construction, but preserve its context

`AuditFactory` discovers PHP files, parses class names from source, reflects on constructors, resolves dependencies from the container, then applies `UseService` injection ([source](src/AuditFactory.php#L28-L77), [source](src/AuditFactory.php#L141-L179)). This is substantial bespoke service construction. Where audits can be registered as services, a tagged service locator plus a dedicated factory that supplies the target/policy context could reduce reflection and container-resolution logic.

Do not treat this as a mechanical replacement: audits are extension-discovered and instantiated with per-run target context, so their lifecycle may differ from ordinary shared services. Preserve those semantics and test extension loading, aliases, and non-shared instances before removing the current path.

**Compatible subset — completed:** Core audits no longer fetch their own dependencies from `$this->container`. `Http` audits and `ModuleUpdateAnalysis` declare the HTTP client factory with `#[UseService]`; `HttpTrait` requires that attribute on the using class and throws `ServiceNotInjectedException` when it is missing. The deprecated `AbstractComparison::compare()` now evaluates through the audit's `SyntaxProcessor`; it previously requested an `expression_language` service that is not defined, so it always failed. `Audit::withPolicy()` now builds the nested audit through injected `AuditFactory` and `policy.factory` services with the current target; it previously requested the audit class from the container, where audits are not registered, so it always failed. `#[UseService]` decorators on container services receive a one-service locator rather than the whole container. `AuditFactory` now resolves audit dependencies from a compile-time locator rather than the container (A6), `#[DataProvider]` arguments come from that locator (A4), and `RuntimeAnalysis` only loads services tagged `audit.runtime` (A5). `Audit::$container` is removed (A1, breaking); see the migration inventory below and [CHANGELOG.md](CHANGELOG.md).

## Container access migration inventory (breaking change)

The remaining whole-container access cannot be removed without changing public extension APIs or policy behaviour. Ship it as one breaking release, with deprecations first where practical. Items marked **Done** have been migrated without a breaking change; **Partial** items have a remaining breaking step. Line references are to the current branch.

Audits declare services with `#[UseService]`. Traits cannot carry that attribute, so a trait that needs a service exposes a setter and throws `ServiceNotInjectedException` ([source](src/Audit/Exception/ServiceNotInjectedException.php)) when it is missing, naming the exact attribute to add to the using class.

### A. Must migrate: code receives the whole container

| # | Location | Current use | Migration |
|---|---|---|---|
| A1 | [Audit::__construct](src/Audit.php) | **Done (breaking).** The container parameter and `$container` property are removed, so the `AuditFactory` locator no longer contains the container. Reading `$this->container` in an audit throws a `LogicException` with migration steps. Documented in [CHANGELOG.md](CHANGELOG.md). | — |
| A2 | [Audit::withPolicy](src/Audit.php#L391) | **Done.** `Audit` declares `#[UseService]` for `AuditFactory` and `policy.factory`; `withPolicy()` throws `ServiceNotInjectedException` if they were not injected. | — |
| A3 | [HttpTrait](src/Http/Audit/HttpTrait.php) | **Done.** The container fallback is removed. Classes using the trait must declare `#[UseService(id: 'http.client', method: 'setHttpClientFactory')]` (the `Http` base class already does); otherwise `getHttpClientFactory()` throws `ServiceNotInjectedException`. | — |
| A4 | [AbstractAnalysis](src/Audit/AbstractAnalysis.php) data providers | **Done.** `AuditServiceLocatorPass` also collects `#[DataProvider]` (or fallback `gather()`) argument types from discovered audits and exposes its locator as the `audit.service_locator` service. `AbstractAnalysis` receives it via `#[UseService]` and resolves data-provider arguments from it; unavailable types fail with an `AuditValidationException` explaining the fix. | — |
| A5 | [RuntimeAnalysis](src/Audit/RuntimeAnalysis.php) | **Done (breaking).** The policy `services` parameter can only load services tagged `audit.runtime`, through the `audit.runtime_services` locator built by [AuditRuntimeServicesPass](src/DependencyInjection/AuditRuntimeServicesPass.php). Other IDs fail with an `AuditValidationException` telling the user to tag the service. No core service is tagged and no policy in this repository uses `RuntimeAnalysis`; external policies must have their services tagged. `getRuntime()` no longer takes a container argument. | — |
| A6 | [AuditFactory](src/AuditFactory.php) | **Done.** Audit discovery moved to [AuditClassFinder](src/Audit/AuditClassFinder.php), shared by the factory and [AuditServiceLocatorPass](src/DependencyInjection/AuditServiceLocatorPass.php). The pass collects constructor types and `#[UseService]` IDs (including parent classes) from discovered audits at compile time and gives the factory a locator of only those services. Missing services are left out of the locator and fail when an audit needs them, with an `AuditValidationException` explaining the fix. Because the production container is cached by config-file contents, an extension update that adds a new audit service dependency needs a container rebuild, as with other compile-time attributes. | — |
| A7 | [ServiceFactory](src/Target/Service/ServiceFactory.php) | **Done.** [TargetServiceLocatorPass](src/DependencyInjection/TargetServiceLocatorPass.php) extends the `service` registry pass and gives the factory a locator of the non-transport constructor types declared by tagged target services. Unregistered dependencies are left out of the locator, so they still fail when the service is requested rather than at compile time. The factory still reflects constructors at runtime to pair the transport with the located dependencies. | — |
| A8 | [AbstractBaseCommand](src/Console/Command/AbstractBaseCommand.php) | **Done.** The class is hollowed out: constructing a subclass throws a `LogicException` naming the class and listing the migration steps (extend `Command`, constructor injection, rename `doExecute()` to `execute()`, language trait wiring, optional `#[AsCommand]`). The `#[Autoload]` attribute is deleted; [LanguageCommandTrait](src/Console/Command/LanguageCommandTrait.php) documents that using classes inject `LanguageManager` themselves. [packages/bulk WorkCommand](packages/bulk/src/Commands/WorkCommand.php) was its only in-repo subclass and already uses constructor injection. | Delete the class once extensions have migrated. |
| A9 | `UpdateManager::create()` | **Done.** The legacy container-based factory is removed; `createFromServices()` is the configured factory. | — |
| A10 | [Settings::__construct](src/Settings.php#L12) | **Partial.** The container now passes a `ParameterBagInterface` service, whose factory is the only container reference ([drutiny.yml](drutiny.yml)). The constructor still accepts a `Container` for manual callers but triggers a deprecation (since 4.0) when it does. | Drop the `Container` branch of the union type. |
| A11 | `drutiny()` and `AuditResponse::import()` | **Done (breaking).** `AuditResponse` uses PHP's native serialization, which already stores the whole `Policy` (including profile overrides) and unserializes without the container. `import()` was never called during unserialization and failed if called, so it is removed along with the `drutiny()` helper, its only caller. Documented in [CHANGELOG.md](CHANGELOG.md). | — |
| A12 | [packages/cloudflare ApiEnabledAuditTrait](packages/cloudflare/src/Audit/ApiEnabledAuditTrait.php) | **Done.** All classes using the trait declare `#[UseService(id: 'cloudflare.api', method: 'setCloudflareApi')]`; `api()` throws `ServiceNotInjectedException` otherwise. `cloudflare.api` is now a lazy service, so audits can still be constructed when the `cloudflare:api` plugin is not set up. | — |
| A13 | [packages/bulk BulkEventSubscriber](packages/bulk/src/EventDispatcher/BulkEventSubscriber.php) | **Done.** The log handler is constructor-injected. | — |
| A14 | [packages/bulk QueueServiceFactory](packages/bulk/src/QueueService/QueueServiceFactory.php) | **Done.** Receives an `#[AutowireLocator]` of the optional `amqp` and `sqs` transports. | — |
| A15 | [packages/cloudflare Client](packages/cloudflare/src/Client.php) | **Done.** The unused container parameter is removed. | — |
| A16 | Container aliases and public services in [drutiny.yml](drutiny.yml) | **Done (breaking).** The five container aliases are removed and core services are private by default; only `Application` (fetched by `Kernel::getApplication()`) and `event_dispatcher` (fetched by `Kernel::dispatchEvent()`) are public. Twig's `ContainerRuntimeLoader` now receives a `twig.runtime` tagged locator instead of the container. The test kernel makes services public for tests only, and [ContainerVisibilityTest](tests/src/ContainerVisibilityTest.php) runs commands and HTML reports against the private container. Bundled packages keep `public: true` in their own config files. Note: explicit definitions placed above the `Drutiny\:` resource in `drutiny.yml` are replaced by it, so configuration for classes in that resource must come after it. | Optionally make bundled package services private. |

### B. Already narrowed: the type hint stays `Psr\Container\ContainerInterface`, but a scoped locator is injected

`CacheFactory`, `DomainSource`, `StoreFactory`, `FormatFactory`, `TargetFactory`, `PolicyFactory`, `ProfileFactory`, `PluginFactory`, `ServiceFactory`, `AuditFactory`, `Http\Client` (middleware), and `UseService::inject()` for container services. Optional breaking follow-up: tighten the type hints to `Symfony\Contracts\Service\ServiceProviderInterface` (or `#[AutowireLocator]`), and remove the compatibility registry parameters that consumers no longer read.

### Issues found during migration — resolved

- All concrete cloudflare audits redefined the `expression` and `not_applicable` parameters that `AbstractAnalysis` already declares, so they threw when constructed and broke `audit:list`. The duplicates are removed. `expression` now uses the base default (`'true'`) instead of `''`; because these audits could never be constructed, no existing policy depended on the old default.
- `BulkEventSubscriber` subscribed to `command.run`, which has not been dispatched since the application switched to Symfony's dispatcher. It now subscribes to `ConsoleEvents::COMMAND`.
- The dormant bulk package had Symfony 8 signature errors in `BulkEventSubscriber::getSubscribedEvents()` and `WorkCommand::handleSignal()`; these are fixed.

### C. Intentional: no migration needed

[Kernel](src/Kernel.php#L32) owns and builds the container, and [TwigEvaluatorPass](src/DependencyInjection/TwigEvaluatorPass.php#L51) reads parameters at compile time.

## Follow-ups found during cleanup

- Six drush calls ported from the 2.x Sandbox API use methods the drush service does not support (`evaluate`, `moduleEnabled`, `sqlQuery`, `vget`, `roleList`, `pmUpdatestatus`). The affected audits already failed with "Drush command not supported" before the port. `sqlQuery` and `vget` are aliases of the supported `sqlq` and `variableGet`; `evaluate` corresponds to `runtime()`; the others need new command mappings. Fixing them needs Drupal 7/8 targets to verify.
- `profile:run` fails with a `StreamOutput` error when `--report-dir` does not exist.
- `composer audit` reports two advisories in `symfony/cache`'s Redis adapter.

## Priority and risk

1. **Upgrade prerequisite:** raise and verify the PHP floor, resolve Composer blockers, and move all intended Symfony components to 8.2.
2. **High leverage, moderate migration risk:** narrow container access and adopt tagged locators/iterators; keep dynamic factories only for contextual creation. Compatible narrowing is complete; the remaining items require the breaking release described in the migration inventory.
3. **Moderate leverage, low-to-moderate risk:** migrate command constructors, assess lazy loading and 8.x command features, and retain custom lifecycle instrumentation.
4. **Moderate risk:** replace or refine Kernel cache/discovery logic only with tests for environment changes, extension config changes, and production cache behavior.
5. **Lower code reduction, architecture benefit:** typed events.
6. **Support maintenance:** schedule Symfony 8.3 by July 2027, then Symfony 8.4 LTS when it is released.

The Symfony [best-practices guide](https://symfony.com/doc/current/best_practices.html) supports the direction above: autowiring/autoconfiguration, private services, minimal service configuration, and explicit configuration boundaries. Apply those principles in ways compatible with this library's extension and plugin model rather than adopting the full web-application structure.

## Audit caveat

The worktree was already substantially modified before this report was created, including `composer.json`, `src/Kernel.php`, documentation, package files, and many deletions. This report describes the current working-tree contents; it does not assert that every observation matches the committed baseline. No pre-existing changes were reverted or altered.
