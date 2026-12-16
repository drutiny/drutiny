# Profiles

A profile is a set of policies that are run together against a target and
rendered into one report. Profiles are loaded from profile sources; Drutiny
ships with the `localfs` source, which reads `*.profile.yml` files. To write
your own, see [Writing profiles](../Develop/Profile/GettingStarted.md).

## Find profiles

```bash
drutiny profile:list
drutiny profile:sources
```

## Inspect a profile

```bash
# The profile's description and the policies it runs.
drutiny profile:info <profile>

# The full profile definition as YAML (or --format=json).
drutiny profile:show <profile>
```

Use `policy:info` to learn more about each policy in the profile.

## Run a profile

```bash
drutiny profile:run <profile> <target>
```

For example, to run the bundled `test` profile against the null target:

```bash
drutiny profile:run test none:none
```

By default the report is printed to the terminal. To write HTML and JSON
reports to a directory:

```bash
drutiny profile:run <profile> <target> --format=html --format=json --report-dir=reports
```

See [Reports](Reports.md) for all formats, file names and storage options.

### Audit more than one URI

Pass `--uri` (`-l`) more than once, or use a domain source, to audit
several URIs on the same target. Drutiny audits them in parallel (up to the
`process.max_concurrency` setting) and writes one report per URI. Add
`--report-summary` to also render a summary report across all of them.

See [Target URIs and multisites](Target.md#target-uris-and-multisites).

### Add or remove policies

Use `--include-policy` (`-p`) and `--exclude-policy` (`-e`) to change the
profile for one run. Both can be repeated:

```bash
drutiny profile:run <profile> <target> -p Composer:SecurityAudit -e Test:Error
```

You can't override policy parameters on the command line for a profile. Set
them in the profile instead.

### Check dependencies before running

Profiles can declare dependency policies that a target must pass before the
profile runs. `--preflight` evaluates the dependencies and policy
`depends` rules and tells you which policies would run, without running the
audits:

```bash
drutiny profile:run <profile> <target> --preflight
```

If a target fails a profile dependency, Drutiny doesn't run the profile and
prints a dependency report instead.

### Other options

Option | Purpose
------ | -------
`--title` (`-t`) | Override the report title.
`--language` | Run the profile in another language. See [Languages](Policy.md#languages).
`--exit-on-severity` (`-x`) | Return a non-zero exit code. See [Exit codes](#exit-codes).

## Set a reporting period

Some audits report on data over a time range, such as logs or analytics.
By default the reporting period is the 24 hours up to the current hour.

```bash
# Last 7 days, relative to now.
drutiny profile:run <profile> <target> --reporting-period-start='-7 days'

# An absolute range.
drutiny profile:run <profile> <target> \
  --reporting-period-start='2026-01-01 00:00:00' \
  --reporting-period-end='2026-02-01 00:00:00'

# The same range as one option. Dates are DD/MM/YYYY.
drutiny profile:run <profile> <target> --reporting-period='01/01/2026 00:00:00 to 01/02/2026 00:00:00'
```

Start and end accept anything PHP's
[`DateTime`](https://www.php.net/manual/en/datetime.formats.php) understands.
Times are in your system timezone unless you set `--reporting-timezone`
(`-z`). `drutiny reporting:timezones` lists valid timezone names.

These options work with `policy:audit` and `audit:run` too.

## Exit codes

By default `profile:run` exits with `0`, even when policies fail. Use
`--exit-on-severity` (`-x`) with a severity weight to fail CI builds:

Weight | Meaning
------ | -------
1 | low
2 | normal
4 | high
8 | critical
32 | dependency failures

The exit code is the highest severity weight of any policy that didn't pass
(across all URIs). A target that fails the profile dependencies returns `32`
plus that weight. If the exit code is lower than the weight you gave,
Drutiny exits with `0`.

```bash
# Fail the build if a high or critical policy fails.
drutiny profile:run <profile> <target> -x 4
```

!!! note
    A report's severity starts at `normal` (2), so `-x 1` and `-x 2` return
    a non-zero exit code even when every policy passes. Use `-x 4` or higher.
