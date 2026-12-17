# Upgrading to Drutiny 4

Drutiny 4 moves to PHP 8.4 and Symfony 8, folds several plugins into
`drutiny/drutiny`, and removes general access to the service container.
This page summarises what extension developers need to change. The
[CHANGELOG](https://github.com/drutiny/drutiny/blob/4.0.x/CHANGELOG.md) has
the full list.

## Platform and packages

- Require PHP `^8.4.1`.
- Classes that extend Symfony classes must use Symfony 8 signatures, such as
  `Command::configure(): void`, `Command::execute(): int`,
  `CompilerPassInterface::process(): void` and
  `EventSubscriberInterface::getSubscribedEvents(): array`.
- Remove `drutiny/aws`, `drutiny/bulk`, `drutiny/cloudflare`,
  `drutiny/codeclimate`, `drutiny/junit`, `drutiny/pantheon`, `drutiny/http`,
  `drutiny/plugin-drupal-7` and `drutiny/plugin-drupal-8` from your
  `composer.json`. They are now part of `drutiny/drutiny`, and Drutiny 4
  conflicts with them. Install the optional dependencies listed in
  [Bundled packages](../Usage/Packages.md) instead.
- `fiasco/async`, `fiasco/symfony-console-style-markdown` and
  `fiasco/tabular-openapi` are no longer dependencies. Require them yourself
  if you use them.
- The `csv` report format and the global `drutiny()` helper are removed.

## Audits

- `$this->container` is removed. Declare services as typed arguments on
  `#[DataProvider]` methods, or with `#[UseService]` on the class. See
  [Use services](Audit/GettingStarted.md#use-services).
- Keep audit classes in an `Audit` directory of your extension, so Drutiny
  can collect the services they need when it builds the container.
- `RuntimeAnalysis` only loads services tagged `audit.runtime`.
- Classes using `Drutiny\Http\Audit\HttpTrait` must declare
  `#[UseService(id: 'http.client', method: 'setHttpClientFactory')]`.
- Removed APIs and their replacements:

Removed | Use instead
------- | -----------
`AuditResponse::getPolicy()`, `getTokens()` | The `policy` and `tokens` properties.
`AuditResponse::isSuccessful()`, `isFailure()` and similar | `$response->state->isSuccessful()`, or `result.state.isSuccessful` in Twig.
`AuditInterface::PARAMETER_REQUIRED`, `PARAMETER_OPTIONAL`, `PARAMETER_IS_ARRAY` | `Drutiny\Attribute\Parameter::REQUIRED` and `OPTIONAL`. Use `type: Type::ARRAY` for lists.
`$audit->hasArgument()` | `$audit->getDefinition()->hasParameter()`
`Audit::validate()` | `#[Dependency]` attributes.
`Audit::getTarget()`, `getLogger()` | `$this->target`, `$this->logger`
`$sandbox->drush()`, `exec()`, `logger()`, `getTarget()` | `$this->target->getService('drush')`, `$this->target->execute()`, `$this->logger`, `$this->target`
`getReportingPeriodStart()`, `getReportingPeriodEnd()` | The `reportingPeriodStart` and `reportingPeriodEnd` properties.
`Target::run()` | `execute(Process::fromShellCommandline($command), $processor)`
`WebformPSA_2016_003` audit class (deprecated) | No replacement.
`SecurityAudit::audit_dependencies()` | `auditDependencies()`
`FileListAnalysis::str_replace_once()` | `strReplaceOnce()`
`ReportingPeriodTrait::_getReportingPeriodIntervals()` | `getReportingPeriodIntervals()`
`Api::BaseUrl` | `Api::BASE_URL`

## Report templates

Custom report templates must use the `state` of each result, for example
`assessment.results|filter(r => r.state.isFailure)` instead of
`filter(r => r.isFailure)`.

## Commands

- `Drutiny\Console\Command\AbstractBaseCommand` and the `#[Autoload]`
  attribute are removed. Extend Symfony's `Command`, inject services through
  the constructor and rename `doExecute()` to `execute()`.
- Commands no longer receive the container.
- `Application::find()` returns a lazy command for commands with a name and
  description in `#[AsCommand]`.
- The bulk commands are only available as `bulk:queue` and
  `bulk:run-queue-service`.

## Services

- Drutiny's services are private. Inject them instead of fetching them from
  the container.
- The container can't be autowired. Inject the services you need, or a
  service locator.
- Twig's runtime loader only loads services tagged `twig.runtime`.
- Factories such as `PolicyFactory`, `ProfileFactory` and `TargetFactory`
  receive scoped service locators instead of the container. If you
  construct them yourself, pass a container with the services they look up.
- `cache.global` is an alias of `cache.filesystem`.
  `policy.factory` and `profile.factory` are aliases of the factory classes.
- The `yaml`, `assessment`, `Parsedown`, `progress_bar` and `style` service
  IDs are removed. Reference classes instead.
