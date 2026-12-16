# Writing profiles

A profile is a YAML file that groups policies into one report, for example
a production-readiness check, a security review or your organisation's
standards.

```yaml
title: Acme baseline
description: |
  The checks every Acme Drupal site must pass before launch.
include:
  - test
excluded_policies:
  - Test:Error
dependencies:
  Acme:IsDrupal: {}
policies:
  Acme:ReleaseChannel:
    severity: critical
  Composer:SecurityAudit: {}
  Acme:FileCount:
    weight: 10
    parameters:
      failIf: count > 50000
```

## Where to put profiles

Drutiny's `localfs` profile source loads files that end in `.profile.yml`
from:

- any [extension directory](../GettingStarted.md#how-drutiny-finds-extensions)
  (a directory with a `drutiny.yml` file), or one directory below it, such as
  `Profiles/`, and
- `~/.drutiny/profile/` (the `profile.library.fs` parameter).

The file name sets the profile's machine name: `acme.profile.yml` is the
`acme` profile. Run `drutiny profile:list` to check your profile is found.

## Fields

Field | Required | Description
----- | -------- | -----------
`title` | Yes | The report title.
`description` | Yes | What the profile is for. Markdown.
[`policies`](#policies) | No | The policies to run.
[`dependencies`](#dependencies) | No | Policies the target must pass before the profile runs.
[`include`](#include) | No | Other profiles to include.
[`excluded_policies`](#excluded_policies) | No | Policies to leave out.
[`format`](#format) | No | Options for each report format.
`language` | No | The language code. Defaults to `language_default`.

### policies

A keyed list of policy names. Each policy can override some of its fields
for this profile. Use `{}` for no overrides.

```yaml
policies:
  Test:Pass: {}
  Database:Size:
    severity: critical
    weight: -10
    parameters:
      max_size: 900
```

Key | Description
--- | -----------
`severity` | Override the policy's [severity](../Policy/GettingStarted.md#severity).
`weight` | Sort order in the report. Lower weights come first. Policies with the same weight are sorted by name.
`parameters` | Override the policy's parameters.
`build_parameters` | Override the policy's build parameters.

!!! warning
    `parameters` and `build_parameters` **replace** the policy's own values
    instead of merging with them. Repeat any of the policy's parameters you
    still need, such as `failIf`. Run `drutiny policy:show <policy>` to see
    them.

### dependencies

Policies that must pass for the target to be suitable for the profile. They
use the same format as `policies`. If any dependency doesn't pass, Drutiny
doesn't run the profile and prints a dependency report instead.

```yaml
dependencies:
  Acme:IsDrupal: {}
```

Use `profile:run --preflight` to check dependencies without running the
profile. Dependencies aren't included in the report.

### include

Include the policies and dependencies of other profiles, by machine name.

```yaml
include:
  - security
  - performance
```

!!! note
    If a policy is listed both in your profile and in an included profile,
    the included profile's settings (such as `severity`) win. To change an
    included policy's settings, list the policies in your own profile
    instead of including the other profile.

### excluded_policies

Policy names to leave out, including policies from included profiles.

```yaml
excluded_policies:
  - Test:Error
```

### format

Options for the report formats, keyed by format name. The `html`,
`markdown` and `terminal` formats accept:

Key | Description
--- | -----------
`content` | A Twig template for the body of the report, made of `{% block %}` sections.
`template` | The Twig template for the page around the content.

```yaml
format:
  html:
    content: |
      {% block summary %}
        {{ 'Summary'|heading }}
        {% for response in assessment.results %}
          {{ policy_result(response, assessment) }}
        {% endfor %}
      {% endblock %}
  markdown:
    content: |
      {% block summary %}
      ## Summary for {{ assessment.uri }}
      {% for response in assessment.results %}
      - {{ response.policy.title }}: {{ response.state.name }}
      {% endfor %}
      {% endblock %}
```

`terminal` uses the `markdown` templates but is a separate format, so set
it separately if you want the same content in the terminal.

#### format.*.content

Each `{% block %}` in the content is rendered as a section of the report,
in order. Anything outside a block is ignored.

If you don't set `content`, Drutiny uses its default report:
`report/profile.html.twig` for HTML and `report/profile.md.twig` for
Markdown. Its blocks are `purpose`, `period`, `recommendations`, `findings`
and `appendix`. Copy one of those templates from Drutiny's `twig/report/`
directory as a starting point.

#### format.*.template

The page template. The defaults are `report/page.html.twig` and
`report/page.md.twig`. Include the template's file extension.

To use your own template, register a directory of templates with a
`twig.loader` service in your `drutiny.yml`:

```yaml title="drutiny.yml"
services:
  acme.templates:
    class: Twig\Loader\FilesystemLoader
    arguments: ['%project_dir%/templates']
    tags: [twig.loader]
```

```twig
{# templates/acme-page.html.twig #}
<!DOCTYPE html>
<html lang="en">
<head>
  <title>{{ profile.title }} - {{ assessment.uri }}</title>
</head>
<body>
  <h1>{{ profile.title }}</h1>
  {{ profile.description|markdown_to_html }}
  {% include 'report/page/sections.html.twig' %}
  {% include 'report/page/footer.html.twig' %}
</body>
</html>
```

```yaml
format:
  html:
    template: acme-page.html.twig
```

`report/page/sections.html.twig` renders the content sections, and
`report/page/footer.html.twig` adds the scripts for charts and the table of
contents. Give your templates distinctive names, because all template
directories share one namespace.

## Template variables

These variables are available in `content` and `template`:

Variable | Description
-------- | -----------
`assessment` | The results. See below.
`profile` | The `Drutiny\Profile`, with `title`, `description` and the other fields.
`target` | The target that was audited.
`uri` | The URI that was audited.
`results` | The results, keyed by policy name.
`reportingPeriodStart`, `reportingPeriodEnd` | The reporting period.
`severity` | The highest severity of any policy that didn't pass.
`successful` | Whether every policy passed.
`language` | The report language.
`settings` | Drutiny's configuration parameters.
`sections` | The rendered content sections. Used by page templates.

`assessment` has these properties and methods:

Name | Description
---- | -----------
`assessment.results` | A list of `Drutiny\AuditResponse\AuditResponse` objects.
`assessment.uri` | The URI that was audited.
`assessment.reportingPeriodStart`, `assessment.reportingPeriodEnd` | The reporting period.
`assessment.getPolicyResult(name)` | The result for one policy.
`assessment.hasPolicyResult(name)` | Whether the report has a result for a policy.

Each result has:

Name | Description
---- | -----------
`policy` | The `Drutiny\Policy` that was audited, with its `title`, `success`, `failure`, `remediation` and other fields.
`state` | The outcome. Test it with `state.isSuccessful`, `state.isFailure`, `state.hasWarning`, `state.isNotice`, `state.hasError`, `state.isNotApplicable` and `state.isIrrelevant`. `state.name` is the outcome's name, such as `FAILURE`.
`tokens` | The tokens the audit gathered.

To render a policy's own messages in your content, use `policy_result()`,
or render a message with the result's tokens:

```twig
{% for result in assessment.results|filter(r => r.state.isFailure) %}
  {% with result.tokens %}
    {{ include(template_from_string(result.policy.remediation))|markdown_to_html }}
  {% endwith %}
{% endfor %}
```
