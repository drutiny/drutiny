# Targets

A target is the thing Drutiny audits. Each target type knows how to load
metadata about a site and how to run commands against it, locally, over SSH
or inside a container.

## Target references

Commands that take a `<target>` argument expect a target reference in the
form `<type>:<id>`:

```bash
drutiny policy:audit Test:Pass none:none
drutiny profile:run <profile> ddev:mysite
drutiny profile:run <profile> drush:@mysite.prod
```

If you leave out the type, Drutiny assumes `drush`, so `@mysite.prod` and
`drush:@mysite.prod` are the same target.

A target reference can also be the path to a target export file. See
[Exporting a target](#exporting-a-target).

## Built-in target types

Type | ID | Requires | Notes
---- | -- | -------- | -----
`drush` | A Drush site alias, such as `@mysite.prod` | `drush` | The default type. Reads the alias with `drush site:alias` and `drush status`. Aliases with a remote host are reached over SSH, using the alias's `ssh-options`.
`ddev` | A DDEV project name | `ddev` | The project must be running. Commands run inside the web container.
`lando` | A Lando app name | `lando` | The app must be running. Commands run inside the `appserver` service.
`docksal` | A Docksal alias from `fin alias list` | `fin` | Commands run inside the project's CLI container.
`git` | A local path or a Git remote URL | `git` | A remote is cloned into a temporary `.drutinyVcsGit` directory.
`none` | Anything, for example `none:none` | Nothing | A null target for testing policies and audits that don't need a site.

The `ddev`, `lando` and `docksal` targets extend the `drush` target, so
Drush-based audits work against them too.

[Bundled packages](Packages.md) and other extensions can add more types,
such as `pantheon`.

!!! warning "Known issue"
    `git` targets currently fail to load with `No such service exists: local`.

## Discover targets

List the target types (sources) that are available:

```bash
drutiny target:sources
```

Some target types can list the targets they know about:

```bash
drutiny target:list drush
drutiny target:list ddev
drutiny target:list lando
```

## Target URIs and multisites

Every target has a URI. Many audits use it, for example HTTP audits request
it, and Drush commands are run with `--uri`. By default the URI comes from
the target, for example the `uri` in a Drush alias.

Use `--uri` (`-l`) to set or override it. On `profile:run` you can pass
`--uri` more than once to audit several sites on the same target (such as a
Drupal multisite). Each URI gets its own report:

```bash
drutiny profile:run <profile> @mysite.prod -l https://one.example.com -l https://two.example.com
```

To read the URIs from a file instead, use a domain source. The built-in
`yaml` domain source reads a YAML file with a `domains` list:

```yaml
# domains.yml
domains:
  - one.example.com
  - two.example.com
```

```bash
drutiny profile:run <profile> @mysite.prod --domain-source-yaml-filepath=domains.yml
drutiny domain-source:list @mysite.prod --yaml-filepath=domains.yml
```

Use `--domain-source-whitelist` and `--domain-source-blacklist` with a
regular expression to filter the list.

## Target metadata

When a target loads, it collects properties that audits and policies can
use, such as `uri`, `domain`, `drush.root` or `php_version`. To see them:

```bash
drutiny target:info @mysite.prod
drutiny target:info @mysite.prod --format=yaml
```

Knowing what properties a target has is useful when you write policies, for
example with `{target.uri}` [token replacement](../Develop/Policy/DynamicParameters.md)
or `target['drush.root']` in Twig.

## Exporting a target

Loading a target can be slow. You can export a loaded target to a file and
use that file as the target reference:

```bash
drutiny target:info @mysite.prod --export
# Prints the path of the export file.
drutiny profile:run <profile> /path/to/export/file
```
