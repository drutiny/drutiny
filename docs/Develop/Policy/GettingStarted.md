# Writing policies

A policy is a YAML file that tells Drutiny what to check and what to say
about the result. It names an [audit class](../Audit/GettingStarted.md),
configures it with parameters, and provides messages for each outcome.

```yaml
title: Syslog module is enabled
name: Acme:SyslogEnabled
class: Drutiny\Audit\Drupal\ModuleAnalysis
description: |
  Syslog sends Drupal's logs to the system logger, where they can be
  collected centrally.
tags:
  - Logging
severity: normal
depends:
  - expression: Target.typeOf('drush')
    on_fail: omit
parameters:
  failIf: modules.syslog is not defined or modules.syslog.status|lower != 'enabled'
success: The syslog module is enabled.
failure: The syslog module is not enabled.
remediation: |
  Enable the module with `drush pm:install syslog` and export your
  configuration.
```

## Where to put policies

Drutiny's `localfs` policy source loads files that end in `.policy.yml`
from:

- any [extension directory](../GettingStarted.md#how-drutiny-finds-extensions)
  (a directory with a `drutiny.yml` file), or one directory below it, such as
  `Policies/`, and
- `~/.drutiny/policy/` (the `policy.library.fs` parameter).

Deeper directories aren't searched. Changes are picked up immediately, with
no need to run `policy:update`.

If two policies have the same `name`, Drutiny uses the first one it finds
and logs a warning. Run `policy:list` to check your policy is found. A
policy is only listed when its audit `class` can be found.

!!! tip
    Start from an existing policy with `drutiny policy:download <policy>`,
    then change its `name`.

## Fields

Field | Required | Description
----- | -------- | -----------
[`title`](#title) | Yes | A short, human-readable title.
[`name`](#name) | Yes | The machine name.
[`class`](#class) | Yes | The audit class to use.
[`description`](#description) | Yes | Why the policy matters.
[`success`](#messages) | No | The message when the policy passes.
[`failure`](#messages) | No | The message when the policy fails.
[`warning`](#messages) | No | The message added when the outcome has a warning.
[`remediation`](#messages) | No | How to fix a failure.
`notes` | No | Notes for policy maintainers. Shown by `policy:info`, not in reports.
[`parameters`](#parameters) | No | Parameters for the audit class.
[`build_parameters`](#build_parameters) | No | Parameters worked out at run time.
[`depends`](#depends) | No | Conditions the target must meet.
[`severity`](#severity) | No | How important a failure is. Defaults to `normal`.
[`type`](#type) | No | `audit` (default) or `data`.
[`tags`](#tags) | No | Labels for grouping and filtering.
`weight` | No | Sort order within a profile. Lower weights come first. Defaults to `0`.
`language` | No | The language code. Defaults to `language_default`.
[`chart`](#chart) | No | Charts for the HTML report.
[`audit_build_info`](#audit_build_info) | No | Audit class versions the policy was written for.

Sources set the `uuid`, `uri` and `source` fields for you.

### title

The title should say what the policy checks in as few words as possible.
Use the `description` for more detail.

```yaml
title: Shield module is enabled
```

### name

The machine name, used with `policy:audit` and in profiles. By convention,
use colons to separate a namespace and CamelCase for the rest:

```yaml
name: Acme:ShieldEnabled
```

### class

The fully qualified name of the audit class, without a leading backslash.
Run `drutiny audit:list` for the classes available, or see the
[bundled audit classes](../Audit/Reference.md).

```yaml
class: Drutiny\Audit\Drupal\ModuleAnalysis
```

If the class doesn't exist, or Drutiny can't find it, the policy isn't
listed.

### description

Explain what the policy checks and why it matters, so a reader can make
sense of the result. Descriptions are Markdown and can use
[Twig](#messages).

```yaml
description: |
  Use the pipe (|) symbol in YAML to write
  a description over multiple lines.
```

### Messages

`success`, `failure`, `warning` and `remediation` are shown in reports
depending on the outcome:

Field | Shown when
----- | ----------
`success` | The policy passes, or returns a notice.
`failure` | The policy fails.
`warning` | The outcome has a warning, in addition to `success` or `failure`.
`remediation` | The policy fails. HTML reports also collect these into a recommendations section.

Messages are Markdown and are rendered with [Twig](https://twig.symfony.com/doc/3.x/).
The audit's tokens and the policy's parameters are available as variables.
Target properties aren't, so copy any you need into a token with
[`build_parameters`](#build_parameters), for example `host: domain`.

```yaml
success: The module {{ module }} is enabled.
failure: |
  The following large files were found:
  {% for file in files %}
  - {{ file.path }} ({{ file.size|format_bytes }})
  {% endfor %}
```

!!! warning
    In YAML, a value that starts with `{` must be quoted or written as a
    block. `failure: {{ module }} is disabled.` is invalid YAML; use
    `failure: "{{ module }} is disabled."`.

To see the tokens a policy can use, run it with `-vvv`, or render a `json`
report, which includes every token. The
[bundled audit classes](../Audit/Reference.md) page lists the main tokens
for each class. See [Twig extensions](TwigExtensions.md) for the filters
and functions Drutiny adds.

When an audit errors, reports show the error message from the `exception`
token instead of these messages.

### parameters

Parameters configure the audit class. Which parameters you can set depends
on the class. Run `drutiny audit:info '<class>'` to list them. Setting a
parameter the class doesn't declare is an error.

```yaml
class: Drutiny\Http\Audit\HttpHeaderMatch
parameters:
  header: X-Frame-Options
  header_value: SAMEORIGIN
```

Parameter values are static unless you prefix the name with a symbol. See
[Dynamic parameters](DynamicParameters.md).

### Parameters for AbstractAnalysis

Most audit classes extend `Drutiny\Audit\AbstractAnalysis`, which adds
parameters that let the policy decide the outcome from the gathered data.
They are evaluated in this order:

1. `not_applicable`
2. `omitIf`
3. `variables`
4. `failIf`, then `expression`
5. `warningIf`
6. `severityNormalIf`, `severityHighIf` and `severityCriticalIf` (only on failure)

All of them take [Twig expressions](TwigExtensions.md). They can use the
audit's tokens, the policy's parameters, target properties (such as `uri`
or `drush.root`) and `target` itself. Expressions can span several lines;
lines that start with `#` are treated as comments.

#### variables

A keyed list of expressions. Each result is stored as a token with that
name, in order, so later variables can use earlier ones. Use variables to
turn raw audit data into something easier to test and to show in messages.

```yaml
parameters:
  variables:
    disabled: modules|filter(m => m.status|lower != 'enabled')|keys
    disabled_count: disabled|length
  failIf: disabled_count > 0
failure: "{{ disabled_count }} modules are disabled: {{ disabled|join(', ') }}"
```

Variable names can use the [dynamic parameter](DynamicParameters.md)
prefixes to change how they are processed.

#### failIf

The policy fails if the expression is true, and passes otherwise.

```yaml
parameters:
  failIf: alerts|length > 0
```

#### expression

Returns the outcome directly. Use it when there are more than two possible
outcomes. If `failIf` is set and true, `expression` isn't evaluated. The
expression can return a boolean or one of these constants:

Constant | Outcome
-------- | -------
`SUCCESS` or `PASS` | Pass
`FAILURE` or `FAIL` | Fail
`NOTICE` | Notice
`WARNING` | Pass with a warning
`WARNING_FAIL` | Fail with a warning
`ERROR` | Error
`NOT_APPLICABLE` | Not applicable
`IRRELEVANT` | Left out of the report

```yaml
parameters:
  expression: |
    response.results is defined
    ? (response.results|length > 0 ? SUCCESS : FAILURE)
    : IRRELEVANT
```

`expression` and `not_applicable` use the syntax set by the `syntax`
parameter. Its default, `expression_language`, translates some old Symfony
ExpressionLanguage syntax (such as `||` and `!`) into Twig before
evaluating. Set `syntax: twig` to use Twig as written. The other
expressions are always Twig.

#### not_applicable

If true, the outcome is not applicable and the remaining expressions aren't
evaluated.

```yaml
parameters:
  not_applicable: error.message is defined and 'incompatible' in error.message
```

#### omitIf

If true, the policy is left out of the report. `omitIf` is evaluated
before `variables`, so it can't use them.

```yaml
parameters:
  omitIf: response is not defined
```

#### warningIf

If true, adds a warning to a pass or fail outcome, and the policy's
`warning` message is shown.

```yaml
parameters:
  warningIf: response.errors|length > 0
  failIf: response.results|length == 0
```

#### severityNormalIf, severityHighIf and severityCriticalIf

When the policy fails, these raise its severity if the expression is true.
They never lower it, so set `severity` to the lowest level and raise it
from there:

```yaml
severity: low
parameters:
  failIf: errors|length > 1
  severityNormalIf: errors|length > 5
  severityHighIf: errors|length > 10
  severityCriticalIf: errors|length > 30
```

#### fail_on_error

Set to `true` to make an error while gathering data a failure instead of an
error.

### build_parameters

Each value is evaluated as Twig before the audit runs, and the result is
set as a token. If the audit class declares a parameter with the same name,
the result is also passed to it as that parameter. Use `build_parameters`
when a parameter depends on the target:

```yaml
build_parameters:
  domain: target.uri|split('/')[2]
```

Prefix a name with `!` or `^` to use a static or token-replaced value
instead. See [Dynamic parameters](DynamicParameters.md).

### depends

Conditions the target must meet before the policy runs. Each item has an
`expression`, evaluated as Twig, and an optional `on_fail` behaviour:

```yaml
depends:
  - expression: Drupal.isVersion10orLater
    on_fail: omit
  - expression: Drupal.moduleIsEnabled('syslog')
  - Acme:OtherPolicy
```

A plain string is shorthand for
`expression: Policy.succeeds('<string>')`, which requires another policy to
pass.

`on_fail` | Outcome
--------- | -------
`fail` | The policy fails. This is the default.
`omit` | The policy is left out of the report.
`error` | The policy is reported as an error.
`report_only` | The policy is reported as not applicable.

Run `drutiny expression:reference` for the functions you can use, such as
`Drupal.*`, `Policy.*` and `Target.typeOf()`. See
[Twig extensions](TwigExtensions.md#expression-functions).

### severity

How important a failure is. In order: `none`, `low`, `normal` (the
default), `high` and `critical`. Profiles can override it.

```yaml
severity: high
```

### type

`audit` policies pass or fail. `data` policies only present information:
their outcome is reported as a notice unless the audit errors, is not
applicable or is omitted. Use `data` with severity `none`.

```yaml
type: data
severity: none
```

An `audit` policy can also return a notice, for example from `expression`.

### tags

Labels to group policies. Use them with `policy:list --filter`:

```yaml
tags:
  - Drupal
  - Performance
```

### audit_build_info

The audit class versions a policy was written for, as `<class>:<version>`
strings. Drutiny uses this to check the installed audit classes can still run
the policy. `policy:download` adds it for you.

```yaml
audit_build_info:
  - 'Drutiny\Audit\AbstractAnalysis:2.1'
```

See [Audit versions](../Audit/Version.md).

### chart

Charts add a [Chart.js](https://www.chartjs.org/) chart to HTML reports,
drawn from a table in the policy's message. Define one or more charts by
ID, then render them in a message with the `chart` filter:

```yaml
chart:
  requests:
    type: doughnut
    title: Request distribution by domain
    labels: tr td:first-child
    series:
      - tr td:nth-child(2)
    legend: left
    height: 300
success: |
  Domain | Requests
  ------ | --------
  {% for row in rows %}
  {{ row.domain }} | {{ row.count }}
  {% endfor %}

  {{ chart.requests|chart }}
```

The chart reads its data from the first table before it in the message.
`labels` and `series` are CSS selectors for the cells to use.

Property | Default | Description
-------- | ------- | -----------
`type` | `bar` | `bar`, `horizontalBar`, `line`, `pie` or `doughnut`.
`title` | | The chart title.
`labels` | | A CSS selector for the labels (pie) or x-axis values.
`series` | `[]` | A list of CSS selectors, one per data series.
`series-labels` | `[]` | A list of CSS selectors for the series names.
`colors` | `[]` | A list of colours, such as `rgba(52, 73, 94, 1.0)`.
`legend` | `right` | `top`, `bottom`, `left`, `right` or `none`.
`height` | | The canvas height, as CSS.
`width` | `100%` | The canvas width, as CSS.
`x-axis` | | The x-axis label.
`y-axis` | | The y-axis label.
`hide-table` | `false` | Hide the source table.
`stacked` | `false` | Stack the series.
`table-index` | `0` | Which preceding table to read.
`maintain-aspect-ratio` | `false` | Keep the chart's aspect ratio.

Chart properties can be written in kebab case (`hide-table`) or camel case
(`hideTable`). The [`chart_and_table`](TwigExtensions.md#chart_and_table)
and [`pie_and_table`](TwigExtensions.md#pie_and_table) functions render a
table and a chart together.
