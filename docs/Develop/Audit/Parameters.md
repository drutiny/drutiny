# Parameters

Parameters are the inputs a policy gives an audit class, such as a query, a
URL, a threshold or a list of modules. An audit declares the parameters it
accepts, and Drutiny validates the values a policy provides before the audit
runs.

## Declare parameters

Declare parameters with the `Drutiny\Attribute\Parameter` attribute on the
class. Repeat it for each parameter:

```php
<?php

namespace Acme\SiteAudit\Audit;

use Drutiny\Attribute\DataProvider;
use Drutiny\Attribute\Parameter;
use Drutiny\Attribute\Type;
use Drutiny\Audit\AbstractAnalysis;
use Drutiny\Audit\DynamicParameterType;

#[Parameter(
    name: 'multiplier',
    description: 'A multiplier between 1 and 10.',
    mode: Parameter::REQUIRED,
    default: 1,
    type: Type::INTEGER,
    enums: [1, 2, 3, 4, 5, 6, 7, 8, 9, 10],
    preprocess: DynamicParameterType::EVALUATE,
)]
class ProjectDataGatherer extends AbstractAnalysis
{
    #[DataProvider]
    protected function calculate(): void
    {
        $this->set('value', 4 * $this->getParameter('multiplier'));
    }
}
```

Argument | Required | Description
-------- | -------- | -----------
`name` | Yes | The parameter name. `parameters` is reserved.
`description` | Yes | Shown by `audit:info` and `policy:info`.
`mode` | No | `Parameter::OPTIONAL` (default) or `Parameter::REQUIRED`.
`default` | No | The value used when the policy doesn't set one.
`type` | No | A `Drutiny\Attribute\Type` case. See [Types](#types).
`enums` | No | A list of allowed values.
`preprocess` | No | The default [dynamic processing](#dynamic-parameters) for the value.

Parameters declared on a parent class are inherited. A child class can
redeclare a parameter with the same name to change it.

Read a parameter with `$this->getParameter($name)`. Pass a second argument
to use as a fallback when the parameter has no value:

```php
$format = $this->getParameter('format', 'json');
```

## Validation

Before the audit runs, Drutiny checks the policy's parameters:

- **Unknown parameters are an error.** If a policy sets a parameter the
  audit doesn't declare, the policy outcome is an error. Use
  `drutiny audit:info '<class>'` to see which parameters an audit accepts.
- **Required parameters** must have a value. A `default` counts as a value.
- **Types** are checked when `type` is set.
- **Enums** are only checked when `type` is also set.

## Types

Type | YAML example | Description
---- | ------------ | -----------
`Type::BOOLEAN` | `true` | True or false.
`Type::INTEGER` | `3` | A whole number.
`Type::FLOAT` | `3.4` | A decimal number.
`Type::STRING` | `'foo'` | A string.
`Type::ARRAY` | `[a, b]` | A list with sequential numeric keys.
`Type::HASH` | `{a: 1, b: 2}` | A keyed list. An empty list is also accepted.

## Dynamic parameters

Policies can ask Drutiny to process a parameter value before the audit gets
it, by prefixing the parameter name with a symbol. For example `^url`
replaces `{tokens}` in the value, and `$url` evaluates the value as Twig.
See [Dynamic parameters](../Policy/DynamicParameters.md).

Use `preprocess` to set the processing an audit applies by default, so
policies don't need the prefix:

```php
use Drutiny\Audit\DynamicParameterType;

#[Parameter(
    name: 'url',
    description: 'The URL to request.',
    default: '{target.uri}',
    preprocess: DynamicParameterType::REPLACE
)]
```

Value | Prefix | Processing
----- | ------ | ----------
`DynamicParameterType::REPLACE` | `^` | Replace `{token}` placeholders.
`DynamicParameterType::EVALUATE` | `$` | Evaluate the value as a Twig expression.
`DynamicParameterType::STATIC` | `!` | Don't process the value itself, but process prefixed keys inside it.
`DynamicParameterType::NONE` | | No processing. The default.

A prefix in the policy overrides the `preprocess` default.

## Declaring parameters in configure()

Older audits declare parameters in `configure()` with `addParameter()`.
This still works, but attributes are preferred:

```php
public function configure(): void
{
    $this->addParameter(
        'module',
        Parameter::REQUIRED,
        'The module to check.',
        type: Type::STRING
    );
}
```
