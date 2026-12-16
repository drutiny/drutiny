# Dynamic parameters

Policy parameters are static by default. Dynamic parameters let you work a
value out at run time, from the target or from other tokens. Prefix the
parameter name with a symbol to choose how its value is processed. Drutiny
removes the prefix before passing the parameter to the audit, so `^query`
becomes `query`.

Prefix | Processing
------ | ----------
`^` | Token replacement.
`$` | Twig evaluation.
`!` | No processing (static).

Dynamic parameters work in `parameters`, in `build_parameters`, in
`variables` and in [pipeline](Pipelines.md) stages. Audit classes can also
set a default processing type for a parameter, so the prefix isn't needed.
`drutiny audit:info` shows it in the **Preprocessing** column. See
[audit parameters](../Audit/Parameters.md#dynamic-parameters).

## Token replacement with `^`

Replaces `{name}` placeholders with the value of a token or target property.
Placeholders have no spaces inside the braces. Nested values use dots, such
as `{drush.root}`.

```yaml
parameters:
  ^query: errors=1 AND domain={domain}
```

For a target whose domain is `www.example.com`, the audit receives:

```yaml
parameters:
  query: errors=1 AND domain=www.example.com
```

Token replacement is often easier to read than Twig, especially when the
value is in another language, such as a query or a shell command.

It works on values inside keyed lists too:

```yaml
parameters:
  options:
    ^filter: domain={domain}
```

## Twig evaluation with `$`

Evaluates the value as a Twig expression and uses the result:

```yaml
parameters:
  $query: "'errors=1 AND domain=' ~ domain"
```

Evaluation suits work that token replacement can't do, such as choosing a
value or filtering data:

```yaml
parameters:
  $zone: "target['zone.list'] is defined ? target['zone.list']|first : domain"
```

A `$` value can also be a list of expressions. Each item is evaluated.

## Static values with `!`

`build_parameters` values are evaluated as Twig by default. Prefix a name
with `!` to use the value as it is instead. A static value can be any YAML
value, and prefixed keys inside it are still processed:

```yaml
build_parameters:
  '!options':
    filter:
      $version: attribute(drush, 'drupal-version')
    limit: 20
    sort: count
```

## Available variables

Processing can use:

- the target's properties, such as `uri`, `domain` or `drush.root` (run
  `drutiny target:info <target>` to list them),
- `target`, the target object,
- tokens already set, including `build_parameters` and earlier `variables`,
  and
- the audit's parameters.
