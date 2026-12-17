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
- Symfony components are upgraded from 6.x to 8.2. Extension classes that extend
  Symfony classes must use Symfony 8 signatures, for example
  `Command::configure(): void`, `Command::execute(): int`,
  `CompilerPassInterface::process(): void`,
  `EventSubscriberInterface::getSubscribedEvents(): array` and
  `SignalableCommandInterface::handleSignal(int $signal, int|false $previousExitCode = 0): int|false`.
- `fiasco/async`, `fiasco/symfony-console-style-markdown`,
  `fiasco/tabular-openapi` and `cebe/php-openapi` are no longer dependencies.
  Extensions that used them must require them directly.
- `Drutiny\Helper\OpenApi`, `openapi-spec.json` and the
  `openapi-spec:build` composer script are removed.
- The `csv` report format is removed.
- The bundled `plugin-distro-common` package is removed.
- Bundled packages no longer have their own `composer.json`; their optional
  dependencies are declared in each `package.yml` gate and the root
  `suggest` list. The bulk transports need `php-amqplib/php-amqplib` `^3.8`
  or `aws/aws-sdk-php` `^3.400`.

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

- **Deprecated audit APIs are removed:**
  - `AuditResponse::getPolicy()`, `getTokens()` and the `isSuccessful()`,
    `isFailure()`, `isNotice()`, `hasWarning()`, `hasError()`,
    `isNotApplicable()` and `isIrrelevant()` helpers. Use the `policy` and
    `tokens` properties and the `state` enum, for example
    `$response->state->isSuccessful()`, or `result.state.isSuccessful` in
    Twig. **Custom report templates must be updated.**
  - `AuditInterface::PARAMETER_REQUIRED`, `PARAMETER_OPTIONAL` and
    `PARAMETER_IS_ARRAY`; use `Drutiny\Attribute\Parameter::REQUIRED`,
    `OPTIONAL` and `IS_ARRAY`.
  - `hasArgument()` on audits; use `getDefinition()->hasParameter()`.
  - `Audit::validate()`, which is no longer called; use `#[Dependency]`
    attributes.
  - The `$remediate` argument of `Audit::execute()`.
  - `Audit::getTarget()` and `getLogger()`; use `$this->target` and
    `$this->logger`.
  - The 2.x Sandbox API: `$sandbox->drush()`, `logger()`, `exec()` and
    `getTarget()`. Use `$this->target->getService('drush')->...->run()`,
    `$this->logger`, `$this->target->execute()` and `$this->target`.
  - `getReportingPeriodStart()` and `getReportingPeriodEnd()`; use the
    `reportingPeriodStart` and `reportingPeriodEnd` properties.
- The deprecated Drupal 7 audit
  `Drutiny\Plugin\Drupal7\Audit\Security\WebformPSA_2016_003` is removed.
- Renamed to follow PSR-1 naming:
  - `SecurityAudit::audit_dependencies()` is now `auditDependencies()`.
  - `FileListAnalysis::str_replace_once()` is now `strReplaceOnce()`.
  - `ReportingPeriodTrait::_getReportingPeriodIntervals()` is now
    `getReportingPeriodIntervals()`.
  - `Api::BaseUrl` is now `Api::BASE_URL`.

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
- `DrutinyBaseCommand`'s deprecated `getProgressBar()`, `getLogger()`,
  `getPolicyFactory()`, `getProfileFactory()`, `getTargetFactory()` and
  `dispatchEvent()` are removed; inject services through the constructor.
- Bulk commands use their documented names only: `bulk:queue` (previously
  also registered as `bulk:profile:run`) and `bulk:run-queue-service`
  (previously `bulk:run-docker-rabbitmq`).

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
- The `twig` service is built by `Drutiny\Twig\EnvironmentFactory` from
  `twig.drutiny.yml` files and Twig attributes. The `twig.filters.*`,
  `twig.functions.*`, `twig.function.*` and `twig.test.*` service IDs are
  removed. Declare Twig filters, functions, tests, extensions and globals in
  a `twig.drutiny.yml` file instead of adding method calls to `twig`.
  Compiled templates are cached in a subdirectory of `twig.cache` named after
  a hash of the helper definitions, so they're recompiled when a helper's
  callable or options change.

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
- **Deprecated target and entity APIs are removed:**
  - `Target::run()` and `TargetInterface::run()`; use
    `execute(Process::fromShellCommandline($command), $processor)`.
  - `Drutiny\Target\InvalidTargetException`; use
    `Drutiny\Target\Exception\InvalidTargetException`.
  - `DomainSource::getSources()` and
    `DomainListInterface::getOptionsDefinitions()`.
  - `Assessment::getErrorCode()` and `AssessmentInterface::getErrorCode()`;
    use `getSeverityCode()`.
  - `Profile::getDependencyDefinitions()`; use the `dependencies` property.
  - `Dependency::getDescription()`; use the `description` property.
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
- `twig.drutiny.yml` files, which declare Twig filters, functions, tests,
  extensions and globals with their documentation, and the `twig.helper` and
  `twig.extension` service tags. Services tagged `twig.helper` can declare
  helpers with Twig's `#[AsTwigFilter]`, `#[AsTwigFunction]` and
  `#[AsTwigTest]` attributes and document them with `#[TwigDoc]`. See
  [docs/Develop/Policy/TwigExtensions.md](docs/Develop/Policy/TwigExtensions.md).
- `expression:reference` lists Twig filters, functions and tests, and has
  `--format` (`table`, `json` or `markdown`), `--origin` and `--update`
  options. `composer docs:reference` regenerates the reference sections of
  the Twig documentation. The MCP `expressionReference` tool includes
  details, examples, deprecations, extensions and globals.
- `#[AuditDoc]`, which documents what an audit class does, the tokens it sets,
  examples and known issues. The `audit:reference` command generates
  reference documentation for audit classes from `#[AuditDoc]`, `#[Parameter]`
  and the class itself, with `--format` (`markdown` or `json`), `--origin` and
  `--update` options, and `--pages` and `--nav` options that write a page for
  each category and add them to the MkDocs navigation. The
  [bundled audit classes](docs/Develop/Audit/Reference.md) reference is now
  generated by `composer docs:reference`, with a page per category. The docs
  use the `attr_list` Markdown extension. See
  [docs/Develop/Audit/GettingStarted.md](docs/Develop/Audit/GettingStarted.md#document-an-audit-class).
- The MCP `auditList` and `auditInfo` tools. `auditInfo` and `audit://`
  resources return the same documentation as `audit:info`.
- `audit:info` shows the class's documentation and tokens as well as its
  parameters, and has a `--format` option (`text`, `markdown` or `json`).
- `Audit::getDeprecationMessage()`.
- `Drutiny\Audit\Exception\ServiceNotInjectedException`, thrown when an audit
  needs a `#[UseService]` service that was not injected.
- The `audit.runtime` service tag and `audit.runtime_services` locator.
- The `audit.service_locator` service: the services available to audits.
- `drutiny.production.yml`, which sets `twig.debug: false` for released
  builds, and the `twig.auto_reload` parameter (default `true`).
- The `mcp:serve` command, which runs Drutiny as a Model Context Protocol
  server over stdio. It is built on `mcp/sdk` (`~0.10.0`), which is now a
  dependency. See [docs/Usage/MCP.md](docs/Usage/MCP.md).
- The `mcp` policy source, which loads the policies the MCP server creates
  from `policy.library.mcp` (`~/.drutiny/mcp/policy`). The MCP server can
  only update and delete policies in this source.
- The `not_applicable_reason` token, which `AbstractAnalysis` sets when its
  `not_applicable` or `expression` parameter makes a policy not applicable.
- `PolicyFactory::resetPolicyList()`. The policy list is now cached per
  factory instance instead of in static variables.

### Fixed

- When a target was registered under a service ID that isn't its class
  name, such as the bundled `target.pantheon`, `target:sources` failed with
  `Class "target.pantheon" does not exist` and `Target.typeOf()`/`is_target()`
  returned false for that target type. `TargetFactory::getTypes()` now
  returns target classes, read from the new `target.registry.classes`
  parameter. Every `TagCollectionPass` registry now also has a
  `<parameter>.classes` parameter.
- `profile:run` left policies out of the report when their dependencies
  decided the outcome without auditing them (for example, irrelevant or
  omitted policies), or when preparing their audit failed. Templates that
  read those results with `assessment.getPolicyResult()` failed with a
  `NoAuditResponseFoundException`.
- Audit classes that call `setDeprecated()` in `configure()` were not reported
  as deprecated: `audit:list` didn't mark them and audits didn't log a
  deprecation warning.
- The `policy` parameter of `AuditResponseAnalysis` had a default of
  `Type::STRING` instead of the `string` type.
- Phar releases failed at start-up. The kernel tried to write its container
  cache inside the read-only phar, the launcher only looked for
  `vendor/bin/drutiny` in the extracted release, and it required a TTY. The
  kernel now falls back to a per-project directory in the system temp
  directory when the project directory isn't writable.
- `bin/drutiny` failed when run from outside the project directory because
  `stub.php` used the working directory as the project directory.
- The compiled container cleanup never found old containers, so they built up
  in `.cache` indefinitely.
- Drutiny failed to boot when installed as a Composer dependency, because the
  bundled packages in `vendor/drutiny/drutiny/packages` were loaded without
  their `package.yml` dependency gates.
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
- `policy:library:audit` called a non-existent `hasArgument()` method.
- Bulk: process stderr is forwarded to the error output, the
  `queue.sqs.earlyAck` setting is read (it was misspelled), and SQS messages
  that cannot be decoded no longer fail on a missing `NullLogger` import.
