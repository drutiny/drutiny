# Configuration

Drutiny works without any configuration. This page covers how to change its
settings, store credentials for plugins and change the language.

## Configuration files

Drutiny is configured with `drutiny.yml` files. These are
[Symfony service container](https://symfony.com/doc/current/service_container.html)
files with `parameters` and `services` keys. Drutiny loads them from these
locations, from highest to lowest priority:

1. The current working directory.
2. `~/.drutiny/`.
3. The Composer project directory (the directory that contains `vendor/`).
4. Any Composer package in `vendor/` that contains a `drutiny.yml`, including
   Drutiny itself.
5. [Bundled packages](Packages.md) whose dependencies are installed.

A setting in a higher priority file overrides the same setting in a lower
priority file. For example, to change the log level for your user:

```yaml
# ~/.drutiny/drutiny.yml
parameters:
  log.level: INFO
```

Each location can also have a `drutiny.php` file (a Symfony PHP
configuration file with access to `$container`) and environment-specific
files named `drutiny.<environment>.yml`. Environment files take precedence
over `drutiny.yml` in the same directory. The environment is `production`
when Composer dependencies were installed without dev packages
(`composer install --no-dev`), and `dev` otherwise. Drutiny ships a
`drutiny.production.yml` that turns off `twig.debug`.

!!! note
    In the `dev` environment Drutiny rebuilds its service container on every
    run. In `production` it caches the container and only rebuilds it when a
    configuration file changes. Run `drutiny cache:clear` to force a rebuild,
    for example after you install a Composer package that adds a
    `drutiny.yml`.

To view the configuration Drutiny has stored for plugins, run
`drutiny config:get`.

## Parameters

Parameter | Default | Description
--------- | ------- | -----------
`drutiny_config_dir` | `%user_home_dir%/.drutiny` | Where Drutiny stores its configuration, credentials, caches and logs.
`policy.library.fs` | `%drutiny_config_dir%/policy` | An extra directory to load local `*.policy.yml` files from.
`policy.library.mcp` | `%drutiny_config_dir%/mcp/policy` | Where the [MCP server](MCP.md) saves the policies it creates (the `mcp` source).
`profile.library.fs` | `%drutiny_config_dir%/profile` | An extra directory to load local `*.profile.yml` files from.
`policy.sources.fs` / `profile.sources.fs` | `%drutiny_config_dir%/sources/policy` / `.../profile` | Where cached policy and profile lists from remote sources are stored.
`sources.ttl` | `2592000` (30 days) | How long policy and profile source lists are cached, in seconds.
`cache.directory` | `%drutiny_config_dir%/cache` | Where cached items are stored.
`cache.ttl` | `3600` | Default lifetime of cached items, in seconds.
`config.local` | `%drutiny_config_dir%/config.yml` | Where plugin configuration is stored.
`config.credentials` | `%drutiny_config_dir%/.credentials.yml` | Where plugin credentials are stored.
`state.filepath` | `%drutiny_config_dir%/state.yml` | Where plugin state is stored.
`log.directory` | `%drutiny_config_dir%/logs` | Where log files are written.
`log.name` | `drutiny` | The log channel name and log file prefix.
`log.filepath` | `%log.directory%/%log.name%.log` | The log file. Logs rotate daily.
`log.level` | `WARNING` | The minimum level written to the log file. `-v`, `-vv` and `-vvv` raise it to `NOTICE`, `INFO` and `DEBUG` for one run.
`log.max_files` | `3` | How many rotated log files to keep.
`twig.templates` | `['%drutiny_core_dir%/twig', '%drutiny_core_dir%/twig/report']` | Directories to load Twig templates from.
`twig.cache` | `%drutiny_config_dir%/twig` | Where compiled Twig templates are cached.
`twig.debug` | `true` (`false` in production) | Enable Twig debugging.
`twig.auto_reload` | `true` | Recompile cached templates when their source changes.
`twig.strict` | `false` | Throw errors on undefined Twig variables.
`process.max_concurrency` | `7` | The maximum number of child processes, for example when auditing several URIs at once.
`process.timeout` | `600` (not set) | Timeout in seconds for commands run against targets.
`language_default` | `en` | The default language for policies and profiles.
`profile.allow_list` | Not set | A list of profile names. When set, only these profiles are available.
`progress_bar.template` | See `drutiny.yml` | The template for progress bars.

## Plugins and credentials

Some features need configuration or credentials, such as API keys. These
are provided by plugins.

```bash
# List plugins and whether they are set up.
drutiny plugin:list

# Set a plugin up. Drutiny prompts for each value.
drutiny plugin:setup <plugin>

# View a plugin's configuration. Add --show to reveal credentials.
drutiny plugin:view <plugin>

# Remove a plugin's configuration.
drutiny plugin:delete <plugin>
```

Plugin configuration is stored in `~/.drutiny/config.yml` and credentials in
`~/.drutiny/.credentials.yml`.

Core plugins include:

Plugin | Purpose
------ | -------
`http:user_agent` | Set the `User-Agent` header for HTTP requests Drutiny makes.
`http:authorization` | Add HTTP basic authentication for specific domains. This plugin holds a collection of entries, managed with `http:authorization:add`, `http:authorization:list` and `http:authorization:delete`.
`github` | A GitHub personal access token for `self-update`.

[Bundled packages](Packages.md) add more, such as `cloudflare:api`.

## Languages

Drutiny is written in English, but policies and profiles can be provided in
any language. Commands that load policies or profiles have a `--language`
option:

```bash
drutiny policy:list --language=es
drutiny profile:run <profile> <target> --language=ja
```

Your policy and profile sources must provide content in the language you
choose. To change the default, set `language_default`:

```yaml
parameters:
  language_default: ja
```
