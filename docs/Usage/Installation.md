# Installation

## Requirements

- PHP `8.4.1` or later, run from the CLI. The `pcntl` extension is
  recommended.
- A memory limit of `-1` (unlimited) is recommended. `drutiny status`
  reports your PHP version and memory limit.
- The tools that your targets use, installed on the machine that runs
  Drutiny. For example `drush` for Drush targets, `ddev`, `lando` or `fin`
  (Docksal) for local environments, `git` for Git targets, and `ssh` for
  remote Drush aliases. Some audits need more, such as `composer` for
  `Composer:SecurityAudit`.

## Install with Composer

Drutiny is a library package. Install it into a Composer project and run it
from the project's `vendor/bin` directory:

```
composer require drutiny/drutiny:^4.0
./vendor/bin/drutiny list
```

This is also how you build your own auditing tool on top of Drutiny. See
[Building on Drutiny](../Develop/GettingStarted.md).

Some of the [bundled packages](Packages.md) only switch on when their
optional dependencies are installed. Run `composer suggest drutiny/drutiny`
to list them.

!!! note
    The examples in these docs call `drutiny` directly. If you installed with
    Composer, use `./vendor/bin/drutiny` or add `vendor/bin` to your `PATH`.

## Install from a phar release

Tools built on Drutiny can publish a self-contained phar file as a GitHub
release asset (Drutiny's CI builds one for each tag with
`bin/drutiny-packager`).

When you first run a phar, it extracts itself into
`~/.drutiny/releases/<version>` and creates a launcher at
`~/.drutiny/bin/drutiny`. Add `~/.drutiny/bin` to your `PATH` to use it.

Command | Purpose
------- | -------
`self-update` | Download and install the latest phar release from GitHub.
`version:select` | Switch between the releases you have installed.
`version:clean [<constraint>] [--before=<date>]` | Remove old releases.

!!! warning "Known issue"
    Phars built from the current 4.x code fail at start-up, because the
    kernel tries to create a `.cache` directory inside the read-only phar.
    Install with Composer until this is fixed.

`self-update` uses the GitHub API. To avoid rate limits, or to reach a
private repository, store a GitHub personal access token with
`drutiny plugin:setup github`.

## Check your install

```
drutiny status
drutiny list
```

`status` checks the runtime environment and lists any problems.
