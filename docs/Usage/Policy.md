# Policies

A policy defines what to check and how to report it. It names an audit
class, sets that audit's parameters and provides the messages to show for
each outcome. Policies are loaded from policy sources; Drutiny ships with the
`localfs` source, which reads YAML files. To write your own, see
[Writing policies](../Develop/Policy/GettingStarted.md).

## Find policies

```bash
# All policies.
drutiny policy:list

# Filter by tag or source.
drutiny policy:list --filter=Security --source=localfs

# Show how many profiles use each policy.
drutiny policy:list --show-profile-usage

# Machine-readable output: table (default), json, yaml or csv.
drutiny policy:list --format=json

# Search policy titles and names, or match a tag exactly.
drutiny policy:search composer
```

List the configured policy sources with `drutiny policy:sources`.

## Inspect a policy

```bash
# Description, parameters, dependencies and an example command.
drutiny policy:info Composer:SecurityAudit

# The full policy definition as YAML (or --format=json).
drutiny policy:show Composer:SecurityAudit
```

## Audit a target against a policy

```bash
drutiny policy:audit <policy> <target>
```

For example:

```bash
drutiny policy:audit Composer:SecurityAudit @mysite.prod
```

See [Targets](Target.md) for the target argument. `policy:audit` also takes
the [report options](Reports.md) (`--format`, `--store`, `--report-dir`) and
the [reporting period options](Profile.md#set-a-reporting-period).

### Override parameters

Use `--set-parameter` (`-p`) to set policy parameters at run time. Values
are parsed as YAML, so numbers, booleans and lists keep their type:

```bash
drutiny policy:audit -p max_size=600 -p 'filetypes=[php, inc]' <policy> <target>
```

!!! warning
    Parameters set with `-p` replace the policy's parameters instead of
    merging with them. If the policy relies on other parameters, such as
    `failIf` or `variables`, set those too. Use `policy:show` to see the
    policy's parameters.

### Exit codes

By default `policy:audit` exits with `0`. Use `--exit-on-severity` (`-x`)
with a severity weight to return a non-zero exit code when the policy doesn't
pass. This is useful in CI:

Severity | Weight
-------- | ------
low | 1
normal | 2
high | 4
critical | 8

The exit code is the severity weight of the failed policy, if it is greater
than or equal to the weight you gave. For example, `-x 4` makes failures of
`high` and `critical` policies return `4` or `8`.

!!! note
    `-x` only accepts weights. Severity names such as `high` are accepted
    but don't change the exit code.

## Run all policies matching a keyword

`keyword:audit` audits a target against every policy that `policy:search`
would find for a keyword. Use lowercase keywords, because titles and names
are compared in lowercase:

```bash
drutiny keyword:audit --keyword=security @mysite.prod
```

## Download, compare and push policies

Command | Purpose
------- | -------
`policy:download <policy> [<source>]` | Save a copy of a policy as a local YAML file, so you can change it or use it as a template.
`policy:diff <policy> [<source1> [<source2>]]` | Compare a policy between two sources.
`policy:push <policy> [<source>]` | Push a local policy to a source that supports it.
`policy:update [--source=<source>]` | Refresh the cached policy lists from remote sources.

The `localfs` source is read directly from disk, so you don't need to run
`policy:update` after you change a local policy file.

## Languages

Policies can be written in different languages. Drutiny uses the language
from the `language_default` parameter (English by default). Use `--language`
to choose another:

```bash
drutiny policy:list --language=ja
drutiny policy:audit <policy> <target> --language=ja
```

Only policies in the selected language are listed. Your policy sources must
provide policies in that language.
