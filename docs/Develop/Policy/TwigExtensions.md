# Twig and expressions

Drutiny uses [Twig 3](https://twig.symfony.com/doc/3.x/) to:

- evaluate policy expressions, such as `failIf`, `expression`,
  `variables`, `build_parameters` and `depends`,
- render policy messages (`description`, `success`, `failure`, `warning`
  and `remediation`), and
- render profile reports in the `terminal`, `markdown` and `html` formats.

Everything in Twig's documentation applies. This page covers what Drutiny
adds.

## Expressions and templates

Policy fields are used in two ways:

- **Expressions** (`failIf`, `variables` and so on) are Twig *expressions*,
  without `{{ }}`. Drutiny evaluates them and uses the result as a value.
- **Messages** are Twig *templates*, so use `{{ }}` and `{% %}` as usual.

Expressions can span several lines to make long expressions easier to read.
Lines that start with `#` are ignored:

```yaml
parameters:
  failIf: |
    # Count the successful responses.
    values
    | filter(value => value.status == 200)
    | length > 0
```

## Bundled Twig extensions

Drutiny loads these Twig extensions:

Extension | Adds
--------- | ----
`DebugExtension` | `dump()`
`StringLoaderExtension` | `template_from_string()`
`MarkdownExtension` | `markdown_to_html` and `html_to_markdown` filters
`StringExtension` | `u` filter and `slug` filter

Templates also have two globals: `logger` (a PSR-3 logger) and `ext` (the
file extension of the format being rendered, such as `html` or `md`).

## Filters

### chart

Renders a chart defined in the policy's [`chart`](GettingStarted.md#chart)
field. Charts appear in HTML reports.

```yaml
success: |
  {{ chart.my_chart|chart }}
```

### escape_md

Escapes characters that Markdown would otherwise interpret. Use it for
values such as commands and file names in tables:

```yaml
failure: |
  Command | Result
  ------- | ------
  {{ command|escape_md }} | {{ result }}
```

### extract

Extracts text with a regular expression. The first argument is the pattern
and the second is the group to return. `0`, the default, returns the whole
match.

```yaml
parameters:
  variables:
    output: "'The quick brown fox jumps over the lazy dog'"
    # "brown"
    colour: output|extract('/quick ([a-z]+) fox/', 1)
```

### format_bytes

Formats a number of bytes as `B`, `KB`, `MB`, `GB` or `TB`. The optional
argument is the number of decimal places (default `2`).

```yaml
success: There are {{ bytes|format_bytes }} of data.
# There are 1.2 MB of data.
```

### heading

Renders a heading for profile report templates, with an ID and class so the
HTML report can include it in the table of contents. The optional argument
is the heading level (default `2`).

```twig
{{ 'Findings'|heading }}
{{ response.policy.title|heading(3) }}
```

### json_decode

Decodes a JSON string, like PHP's
[`json_decode`](https://www.php.net/json_decode).

```yaml
parameters:
  variables:
    data: output|json_decode
```

### semver

Converts a Drupal-style version, such as `8.x-3.10`, into a semantic
version, such as `3.10`. Versions that are already semantic are returned
unchanged.

```yaml
parameters:
  failIf: semver_satisfies(modules.purge.version|semver, '<3.4')
```

Pass `'join'` to keep the major version (`8.x-3.10` becomes `8.3.10`) or
`'shift'` to return only the major version (`8`).

### sum

Sums a list of numbers, like PHP's [`array_sum`](https://www.php.net/array_sum).

```yaml
# 10
total: '[1, 2, 3, 4]|sum'
```

### unique

Removes duplicate values, like PHP's
[`array_unique`](https://www.php.net/array_unique).

```yaml
# [1, 2, 3, 4]
values: '[1, 2, 1, 3, 2, 4, 3]|unique'
```

### values

Returns the values of a keyed list as a list, like PHP's
[`array_values`](https://www.php.net/array_values).

```yaml
# ['bar']
values: "{foo: 'bar'}|values"
```

### yaml_dump

Dumps a value as YAML. Useful for debugging and for showing configuration
in messages.

````yaml
failure: |
  Your configuration is incorrect:
  ```yaml
  {{ configuration|yaml_dump }}
  ```
````

### array_merge (deprecated)

The same as Twig's [`merge`](https://twig.symfony.com/doc/3.x/filters/merge.html)
filter. Use `merge` instead.

## Functions

### chart_and_table

Renders a Markdown table and a chart of its data. Takes the table headers,
the rows, and a chart from the policy's `chart` field. The first column is
used for the x-axis and each other column becomes a series. Rows can be
lists, or keyed by header; missing values are left blank.

```yaml
chart:
  speed:
    type: line
    title: Speed over time
build_parameters:
  '!headers': [Seconds, Car, Bike]
  '!rows':
    - [1, 20, 30]
    - [2, 25, 40]
    - [3, 30, 50]
success: |
  {{ chart_and_table(headers, rows, chart.speed) }}
```

### pie_and_table

Like `chart_and_table`, but for `pie` and `doughnut` charts. Each header is
a slice label and the row holds the values, so pass one row:

```yaml
success: |
  {{ pie_and_table(['Pass', 'Fail'], [[passes, failures]], chart.results) }}
```

### combine

Combines a list of keys and a list of values, like PHP's
[`array_combine`](https://www.php.net/array_combine).

```yaml
# {foo: 'bar'}
data: "combine(['foo'], ['bar'])"
```

### is_target

Checks the target's type. The first argument is the target and the second
is a target type from `drutiny target:sources` or a class or interface name.
In expressions, `Target.typeOf()` is shorter.

```yaml
depends:
  - expression: is_target(target, 'drush')
```

### parse_url

Parses a URL, like PHP's [`parse_url`](https://www.php.net/parse_url).
The result can have `scheme`, `host`, `port`, `user`, `pass`, `path`,
`query` and `fragment` keys.

```yaml
parameters:
  variables:
    host: parse_url(uri).host
```

### pluralize

Chooses a singular or plural word. The first argument is a number or a list
(which is counted). Values of 1 or less use the singular form.

```twig
Found {{ files|length }} {{ pluralize(files, 'file', 'files') }}.
```

### policy_result

Renders a policy result in profile templates. Takes the result and the
`assessment`:

```twig
{{ policy_result(assessment.getPolicyResult('Test:Pass'), assessment) }}
```

### semver_satisfies

Checks a version against a
[Composer version constraint](https://getcomposer.org/doc/articles/versions.md).
`SemVer.satisfies()` is the same.

```yaml
parameters:
  failIf: semver_satisfies(core.version, '<10.3')
```

### base64File and bscolor

Helpers for HTML report templates. `base64File(path)` renders a template
and returns it as base64. `bscolor(state)` maps an outcome or severity, such
as `failure` or `high`, to a Bootstrap colour class.

### explode (deprecated)

Like PHP's [`explode`](https://www.php.net/explode). Use Twig's
[`split`](https://twig.symfony.com/doc/3.x/filters/split.html) filter
instead.

## Tests

### numeric

True if the value is a number or a numeric string, like PHP's
[`is_numeric`](https://www.php.net/is_numeric).

```yaml
failIf: value is not numeric
```

### keyed

True if the value is a list whose first key is a string.

```yaml
values: "data is keyed ? data|values : data"
```

## Expression functions

Expression functions are grouped into namespaces, such as `Drupal` and
`Policy`, and can be used in any expression, including `depends`. To list
them all, including those from extensions:

```
drutiny expression:reference
```

Function | Returns
-------- | -------
`Policy.succeeds(name)`, `Policy.fails(name)`, `Policy.errors(name)`, `Policy.warns(name)`, `Policy.omits(name)` | Whether another policy has that outcome against the target. The other policy is audited if it hasn't been already.
`Target.typeOf(type)` | Whether the target is, or extends, a type. See [Dependencies](../Audit/Dependencies.md#expressions).
`Drupal.isBootstrapped` | Whether Drush can bootstrap Drupal.
`Drupal.versionSatisfies(constraint)` | Whether Drupal core matches a version constraint.
`Drupal.isVersion10orLater`, `Drupal.isVersion9orLater`, `Drupal.isVersion8orLater` | Whether Drupal core is at least that major version.
`Drupal.isVersion10`, `Drupal.isVersion9`, `Drupal.isVersion8`, `Drupal.isVersion7`, `Drupal.isVersion6` | Whether Drupal core is that major version.
`Drupal.installProfileIs(profile)` | Whether the site uses an install profile.
`Drupal.moduleIsEnabled(module)` | Whether a module is enabled.
`Drupal.hasModule(module)` | Whether a module is in the codebase.
`Drupal.moduleVersionSatisfies(module, constraint)` | Whether a module is enabled and its version matches a constraint.
`Drupal.config(name, collection)` | Drupal configuration, from Drupal 8 or later.
`SemVer.satisfies(version, constraint)` | The same as `semver_satisfies()`.
`Util.*`, `JSON.decode`, `Format.*` | Aliases for the functions and filters above.

Functions without arguments are used like properties, for example
`Drupal.isBootstrapped`.

### Custom expression functions

Add a `dependencies.drutiny.yml` file to your
[extension directory](../GettingStarted.md#how-drutiny-finds-extensions).
Each top-level key is a namespace, and each key under it is a function:

```yaml
# dependencies.drutiny.yml
Acme:
  isProduction:
    description: The target URI is the production domain.
    expression: uri ends with 'acme.com'
    return: bool
  uriEndsWith:
    description: The target URI ends with the given suffix.
    arguments:
      - suffix
    expression: uri ends with suffix
    return: bool
```

Policies can then use `Acme.isProduction` and
`Acme.uriEndsWith('acme.com')`.

Key | Description
--- | -----------
`description` | Shown by `expression:reference`. Required.
`expression` | A Twig expression that returns the result. The function's arguments and the target's properties (such as `uri`, `domain` and `drush.root`) are available as variables. `target` itself isn't available.
`arguments` | The names to give the function's arguments, in order. A name that starts with `$` is replaced with the literal value in the expression, which is useful with `use_audit`.
`use_audit` | Run an audit class first and make its tokens available to the expression. Arguments that match the audit's parameters are passed as parameters.
`return` | The return type: `bool` (default), `array`, `string`, `int`, `float` or `object`.
`depends` | A list of expressions that must all be true. If one isn't, the function returns `default`.
`default` | The value to return when `depends` isn't met.

For example, Drutiny defines `Drupal.moduleIsEnabled` like this:

```yaml
Drupal:
  moduleIsEnabled:
    description: Ensures a given Drupal module is enabled.
    use_audit: Drutiny\Audit\Drupal\ModuleAnalysis
    expression: Drupal.isBootstrapped and modules[$module] is defined and modules[$module].status|lower == 'enabled'
    arguments:
      - $module
    return: bool
```

These files are read when the service container is built. In the
`production` environment, run `drutiny cache:clear` after changing one.
