# Dependencies

Dependencies limit an audit class to targets it can work with. Declare them
with the `Drutiny\Policy\Dependency` attribute on the class. Before the audit
runs, Drutiny evaluates each dependency's expression. If an expression isn't
true, the audit doesn't run and the dependency's `on_fail` behaviour sets the
outcome.

```php
<?php

namespace Acme\SiteAudit\Audit;

use Drutiny\Attribute\DataProvider;
use Drutiny\Audit\AbstractAnalysis;
use Drutiny\Policy\Dependency;

#[Dependency(
    expression: 'Drupal.isVersion10orLater',
    on_fail: 'omit',
    description: 'Requires Drupal 10 or later.'
)]
class ProjectDataGatherer extends AbstractAnalysis
{
    #[DataProvider]
    protected function gatherFoo(): void
    {
        $this->set('foo', 'bar');
    }
}
```

The attribute can be repeated. Audit dependencies are checked before the
policy's own [`depends`](../Policy/GettingStarted.md#depends) rules.

## Expressions

The expression is evaluated as Twig and has access to the target's
properties and the expression functions listed by:

```bash
drutiny expression:reference
```

Examples:

Expression | True when
---------- | ---------
`Drupal.isBootstrapped` | Drush can bootstrap Drupal on the target.
`Drupal.versionSatisfies('^10.3')` | Drupal core matches a version constraint.
`Drupal.moduleIsEnabled('purge')` | A module is enabled.
`Target.typeOf('drush')` | The target is a Drush target, or extends one, such as `ddev`.
`Target.typeOf('Drutiny\\Target\\FilesystemInterface')` | The target implements an interface.
`Policy.succeeds('Acme:OtherPolicy')` | Another policy passes against the target.

`Target.typeOf()` accepts a target type from `drutiny target:sources` or a
class or interface name, and respects inheritance.

You can add your own functions. See
[custom expression functions](../Policy/TwigExtensions.md#custom-expression-functions).

## On fail behaviour

Value | Outcome
----- | -------
`fail` | The policy fails. This is the default.
`omit` | The policy is left out of the report.
`error` | The policy is reported as an error.
`report_only` | The policy is reported as not applicable.

If no behaviour suits the dependency, the condition may belong in a policy's
`depends` rules instead of the audit class.
