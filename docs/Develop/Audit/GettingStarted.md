# Writing audit classes

An audit class gathers data from a target and works out an outcome. Policies
use audit classes: the policy's `class` field names the audit, and its
`parameters` configure it.

Before you write an audit, check the
[bundled audit classes](Reference.md). Many checks only need a policy that
configures an existing audit such as `AbstractAnalysis`, `HttpAnalysis` or
`ModuleAnalysis`.

This page assumes you have a project set up as described in
[Building on Drutiny](../GettingStarted.md).

## Choose a base class

Base class | Use it when
---------- | -----------
`Drutiny\Audit\AbstractAnalysis` | **Recommended.** The audit only gathers data. The policy decides the outcome with `failIf`, `expression` and the other [analysis parameters](../Policy/GettingStarted.md#parameters-for-abstractanalysis). This makes the audit reusable by many policies.
`Drutiny\Audit` | The audit must decide the outcome itself. You implement `audit()` and return an outcome.

## Where audit classes live

Drutiny finds audit classes by scanning the PHP files in any `Audit`
directory inside an [extension directory](../GettingStarted.md#how-drutiny-finds-extensions),
for example `src/Audit/MyAudit.php` in your project. Audit classes aren't
registered as services.

For a file to be recognised as an audit class:

- it must be in a directory path containing `Audit`,
- the file name must match the class name (PSR-4),
- the class declaration must start at the beginning of a line with
  `class`, so `final class` and `readonly class` declarations are skipped,
  as are abstract classes, interfaces and traits, and
- the class must implement `Drutiny\Audit\AuditInterface`.

Run `drutiny audit:list` to check that your class was found, and
`drutiny audit:info '<class>'` to see its documentation, parameters and
tokens. See [Document an audit class](#document-an-audit-class).

To try an audit without writing a policy, use `audit:run`. It creates a
temporary policy for you, and takes parameters with `-p`:

```bash
drutiny audit:run 'Acme\SiteAudit\Audit\FileCountAnalysis' @mysite.prod -p path=sites/default/files
```

## Gather data with AbstractAnalysis

Add one or more methods with the `#[DataProvider]` attribute. Drutiny calls
them before the policy evaluates the outcome. Use `$this->set()` to store
data as **tokens**. Tokens are available to the policy's expressions and
messages.

```php
<?php

namespace Acme\SiteAudit\Audit;

use Drutiny\Attribute\DataProvider;
use Drutiny\Attribute\Parameter;
use Drutiny\Attribute\Type;
use Drutiny\Audit\AbstractAnalysis;
use Symfony\Component\Process\Process;

#[Parameter(
    name: 'path',
    description: 'A path relative to the Drupal root.',
    type: Type::STRING,
    default: 'sites/default/files'
)]
class FileCountAnalysis extends AbstractAnalysis
{
    #[DataProvider]
    protected function countFiles(): void
    {
        $path = escapeshellarg($this->getParameter('path'));
        $command = Process::fromShellCommandline("cd \$DRUSH_ROOT && find $path -type f | wc -l");
        $this->set('count', (int) $this->target->execute($command, fn (string $output) => trim($output)));
    }
}
```

A policy can then use the `count` token:

```yaml
title: Not too many public files
name: Acme:FileCount
class: Acme\SiteAudit\Audit\FileCountAnalysis
description: Large numbers of public files slow down backups.
parameters:
  failIf: count > 10000
success: There are {{ count }} public files.
failure: There are {{ count }} public files, which is more than 10000.
```

Things to know about data providers:

- Use the `weight` argument to order them. Lower weights run first, so a
  subclass can add a provider that runs before or after its parent's:
  `#[DataProvider(weight: 10)]`.
- Provider methods can declare typed arguments. Drutiny injects the matching
  service. See [Use services](#use-services).
- If a class has no `#[DataProvider]` methods, Drutiny calls a method named
  `gather()` instead. New code should use `#[DataProvider]`.
- If a provider throws an exception, the policy outcome is an error. Policies
  can set the `fail_on_error` parameter to make it a failure instead.

## Decide the outcome with Audit

Extend `Drutiny\Audit` and implement `audit()`. Return one of the outcome
constants from `Drutiny\Audit\AuditInterface`:

```php
<?php

namespace Acme\SiteAudit\Audit;

use Drutiny\Attribute\Parameter;
use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;
use Symfony\Component\Process\Process;

#[Parameter(name: 'minimum', description: 'The minimum PHP version allowed.', default: '8.1')]
class PhpVersionAudit extends Audit
{
    public function audit(Sandbox $sandbox)
    {
        $version = $this->target->execute(
            Process::fromShellCommandline('php -r "echo PHP_VERSION;"'),
            fn (string $output) => trim($output)
        );
        $this->set('version', $version);

        return version_compare($version, $this->getParameter('minimum'), '>=')
            ? self::SUCCESS
            : self::FAILURE;
    }
}
```

Constant | Meaning
-------- | -------
`SUCCESS` / `PASS` | The policy passed.
`FAILURE` / `FAIL` | The policy failed.
`WARNING` | The policy passed with a warning.
`WARNING_FAIL` | The policy failed with a warning.
`NOTICE` | Informational. Neither a pass nor a fail.
`NOT_APPLICABLE` | The policy doesn't apply to this target.
`IRRELEVANT` | The policy doesn't apply and should be left out of the report.
`ERROR` | The audit couldn't complete.

You can also throw exceptions to set the outcome. Drutiny catches them and
stores the message in the `exception` token:

Exception | Outcome
--------- | -------
`Drutiny\Audit\AuditValidationException` | Not applicable
`Drutiny\Target\TargetPropertyException` | Not applicable
Any other exception or error | Error

The `Sandbox` argument is kept for backwards compatibility. Use the audit's
own properties instead.

## What an audit can use

The audit constructor is `final`, so you can't add constructor arguments.
Audits have these properties:

Property | Purpose
-------- | -------
`$this->target` | The `Drutiny\Target\TargetInterface` being audited.
`$this->logger` | A PSR-3 logger.
`$this->cache` | A Symfony cache pool. `$this->runCacheable($contexts, $callback)` caches a callback's result, keyed by the audit class and `$contexts`.
`$this->reportingPeriodStart`, `$this->reportingPeriodEnd` | The reporting period, as `DateTimeInterface` objects.
`$this->dateTime` | When the audit started.

And these methods:

Method | Purpose
------ | -------
`set($name, $value)` / `get($name)` | Set or get a token.
`getParameter($name, $default = null)` | Get a parameter value. See [Parameters](Parameters.md).
`evaluate($expression, 'twig', $contexts = [])` | Evaluate a Twig expression with the audit's tokens and target properties.
`interpolate($string)` | Replace `{token}` placeholders in a string.
`withPolicy($name)` | Audit the target against another policy and return its `AuditResponse`.
`setDeprecated($message)` | Mark the audit as deprecated, usually from `configure()`. A warning is logged when it runs. You can also use the `#[Drutiny\Attribute\Deprecated]` attribute.

## Work with the target

### Run commands

`$this->target->execute()` runs a `Symfony\Component\Process\Process` on the
target, through the target's transport (locally, over SSH or in a
container). The second argument processes the output:

```php
$modules = $this->target->execute(
    Process::fromShellCommandline('ls $DRUSH_ROOT/modules/contrib'),
    fn (string $output) => array_filter(explode(PHP_EOL, $output))
);
```

- If the processor's first argument is typed as `Process`, it receives the
  process after it ran, so it can check the exit code. Otherwise it receives
  the output as a string, and a non-zero exit code throws
  `Symfony\Component\Process\Exception\ProcessFailedException`.
- Target properties are available to the command as environment variables.
  Dots become underscores and names are upper case, so `drush.root` is
  `$DRUSH_ROOT`.
- Results are cached by command line for up to an hour. Run
  `drutiny cache:clear` to reset them.

### Read target properties

Targets work like arrays of properties:

```php
$root = $this->target['drush.root'];
$uri = $this->target->getUri();
if ($this->target->hasProperty('drush.php-os')) {
    // ...
}
```

Use `drutiny target:info <target>` to see a target's properties.

### Use Drush

Drush-based targets (`drush`, `ddev`, `lando`, `docksal` and `pantheon`)
provide a `drush` service. It supports a fixed set of commands, called by
their camel-case name. Options are passed as an array:

```php
$drush = $this->target->getService('drush');

$modules = $drush->pmList(['format' => 'json', 'type' => 'module'])
    ->run(fn (string $output) => json_decode($output, true));

$config = $drush->configGet('system.performance', ['format' => 'json'])
    ->run(fn (string $output) => json_decode($output, true));
```

Supported commands: `configGet`, `pmList`, `pmSecurity`, `stateGet`,
`status`, `userInformation`, `sqlq`, `updatedbStatus`, `variableGet`,
`purgeDiagnostics` and `coreRequirements`.

To run PHP inside the bootstrapped Drupal site, pass a closure to
`runtime()`. Drutiny sends the closure's source code to the site, runs it
with `drush php-script` and returns its JSON-decoded return value. Extra
arguments to `runtime()` are passed to the closure's parameters by value.

```php
$exists = $drush->runtime(function ($module) {
    return \Drupal::moduleHandler()->moduleExists($module);
}, 'syslog');
```

Because Drutiny copies the source lines, the closure:

- must use the `function` syntax, not an arrow function,
- can't use variables from the surrounding scope (`use`), and
- shouldn't contain `//`, because any line containing `//` is dropped.
  Use `/* */` comments.

## Use services

Audits don't have access to the service container. Ask for the services you
need instead.

**In data provider methods**, declare a typed argument:

```php
#[DataProvider]
protected function gatherChannel(ReleaseChannel $channel): void
{
    $this->set('channel', $channel->current());
}
```

**Anywhere else**, add a `#[UseService]` attribute to the class. Drutiny
calls the setter you name with the service before the audit runs:

```php
use Acme\SiteAudit\ReleaseChannel;
use Drutiny\Attribute\UseService;

#[UseService(id: ReleaseChannel::class, method: 'setReleaseChannel')]
class PhpVersionAudit extends Audit
{
    protected ReleaseChannel $releaseChannel;

    public function setReleaseChannel(ReleaseChannel $releaseChannel): void
    {
        $this->releaseChannel = $releaseChannel;
    }
}
```

The service must be registered in a `drutiny.yml` file. When Drutiny builds
its service container, it collects the service types and IDs that audit
classes ask for, and makes only those available to audits. So:

- the audit class must be somewhere Drutiny can
  [find it](#where-audit-classes-live), and
- after you add a new service dependency, the container must be rebuilt.
  This happens on every run in the `dev` environment. In `production`, run
  `drutiny cache:clear`.

If a service isn't available, Drutiny throws an `AuditValidationException`
that explains how to fix it. A missing data provider service makes the
policy not applicable. A missing `#[UseService]` service stops the audit
from being created.

`#[UseService]` can't be declared on a trait. Declare it on each class that
uses the trait.

## Let policies audit in batches

When a profile runs several policies that use the same audit class, an
audit can gather data once for all of them. Override `prepare()` to return
an identifier; policies with the same identifier are batched together:

```php
public function prepare(Policy $policy): ?string
{
    return static::class;
}
```

## Document an audit class

Policy authors need to know what an audit does, which parameters it takes and
which tokens they can use. Describe the parameters with `#[Parameter]` and
the rest with `#[AuditDoc]`:

```php
use Drutiny\Attribute\AuditDoc;

#[AuditDoc(
    description: 'Counts the files in a directory as the `count` token.',
    group: 'Filesystem',
    tokens: ['count' => 'The number of files in the directory.'],
    examples: [<<<'YAML'
        class: Acme\SiteAudit\Audit\FileCountAnalysis
        parameters:
          path: sites/default/files/private
          failIf: count > 10000
        YAML],
)]
class FileCountAnalysis extends AbstractAnalysis
```

Argument | Description
-------- | -----------
`description` | One or two sentences on what the audit gathers or checks. Required.
`group` | The category to list the class under. Each category is a page of the reference. Worked out from the namespace if omitted, e.g. `Filesystem` for `Acme\Audit\Filesystem\FileCountAnalysis`.
`details` | Further Markdown documentation, such as requirements.
`tokens` | The main tokens the audit sets. A list of names, or descriptions keyed by name.
`examples` | Example policy YAML. Each is a string, or a map with `code` and `lang`.
`knownIssue` | A known problem that stops the audit from working as expected.

The version, parent class, `#[Dependency]` attributes and deprecation
(`setDeprecated()`) are read from the class, so you don't need to document
them. Without `#[AuditDoc]`, the first paragraph of the class doc comment is
used as the description. The text is also shown in the terminal and by the
MCP server, so use absolute URLs for links.

The documentation is shown by `drutiny audit:info '<class>'`, the MCP
`auditInfo` tool and `audit://` resources.

### Generate reference pages

To print a reference for your extension's audit classes, run this from its
directory:

```bash
drutiny audit:reference --origin=. --format=markdown
```

`--origin` leaves out classes in the `vendor` and `tests` directories. To
write the reference into your documentation instead:

Option | Description
------ | -----------
`--update=FILE` | Replace the generated regions of a Markdown file. The `<!-- BEGIN GENERATED: audit-index -->` region lists the classes by category, and the `<!-- BEGIN GENERATED: audit-classes -->` region documents them in full.
`--pages=DIR` | Write a page for each category to a directory. With `--update`, the `audit-index` region links to the pages. Pages from categories that no longer exist are deleted.
`--nav=mkdocs.yml` | Replace the `# BEGIN GENERATED: audit-reference-nav` ... `# END GENERATED: audit-reference-nav` region of an MkDocs configuration with the pages. Requires `--pages`.

The pages use the MkDocs `attr_list`, `admonition` and `pymdownx.details`
Markdown extensions. The [bundled audit classes](Reference.md) are generated
with `composer docs:reference`:

```bash
drutiny audit:reference --origin=. --update=docs/Develop/Audit/Reference.md \
  --pages=docs/Develop/Audit/Reference --nav=mkdocs.yml
```

## Rename an audit class

If you rename or move an audit class, add `#[Drutiny\Attribute\RenamedFrom('Old\Class\Name')]`
to the new class. Policies that still use the old class name keep working.

## Next steps

- [Parameters](Parameters.md): declare inputs that policies provide.
- [Dependencies](Dependencies.md): limit an audit to suitable targets.
- [Versions](Version.md): version your audit for compatibility checks.
- [Bundled audit classes](Reference.md)
