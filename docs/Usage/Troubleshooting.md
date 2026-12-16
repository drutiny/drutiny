# Troubleshooting

## See what Drutiny is doing

Add `-v`, `-vv` or `-vvv` to a command for more output. At `-vvv` Drutiny
prints debug logs, including the commands it runs against targets and the
tokens each audit gathered.

Logs are written to `~/.drutiny/logs/`. To view today's log:

```bash
drutiny logs
drutiny logs --tail
```

## Clear caches

Drutiny caches target data, policy and profile lists, compiled Twig
templates and its service container.

```bash
# Clear caches and rebuild the service container.
drutiny cache:clear

# Also clear cached policy and profile lists from remote sources.
drutiny cache:clear --include-source-cache

# Only clear compiled Twig templates.
drutiny cache:clear --twig-only
```

Clear caches when:

- you install or remove a Composer package that contains a `drutiny.yml`,
- a policy, audit class or service you added doesn't show up, or
- a target still shows old data.

## Check the runtime

```bash
drutiny status
```

`status` reports problems with the runtime, such as the PHP memory limit.

## Common problems

**A policy or profile I wrote doesn't appear in `policy:list` or
`profile:list`.**
Local policies and profiles must be in, or one directory below, a directory
with a `drutiny.yml` file, or in `~/.drutiny/policy` and
`~/.drutiny/profile`. The file name must end in `.policy.yml` or
`.profile.yml`, and the YAML must be valid. YAML errors are logged; run with
`-v` to see them. See [Writing policies](../Develop/Policy/GettingStarted.md#where-to-put-policies).

**A policy returns "not applicable" or "error".**
Run `policy:audit` with `-vvv`. The output and the log include the
exception message and the tokens the audit gathered. A failed `depends`
rule is reported as a dependency failure.

**A Drush target won't load.**
Check that `drush site:alias <alias> --format=json` and
`drush <alias> status` work from the same shell.

**`... requires the '<service>' service, which is not available to audits`.**
See [Services in audits](../Develop/Audit/GettingStarted.md#use-services).
