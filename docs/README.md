# Drutiny - automated site auditing

<img src="https://github.com/drutiny/drutiny/raw/3.2.x/assets/logo.png" alt="Drutiny logo" align="right"/>

[![Latest Stable Version](https://poser.pugx.org/drutiny/drutiny/v/stable)](https://packagist.org/packages/drutiny/drutiny)
[![Total Downloads](https://poser.pugx.org/drutiny/drutiny/downloads)](https://packagist.org/packages/drutiny/drutiny)
[![License](https://poser.pugx.org/drutiny/drutiny/license)](https://packagist.org/packages/drutiny/drutiny)

Drutiny is a command line tool and PHP framework for auditing websites,
typically Drupal sites. It runs checks against a site, scores them and
renders the results as a report in the terminal, Markdown, HTML, JSON or
another format.

These docs are for two audiences:

- **Auditors** who run Drutiny against their sites. Start with
  [Installation](Usage/Installation.md) and the usage guides.
- **Developers** who build their own auditing tools on top of Drutiny with
  Composer, or extend it with new audits, policies, profiles, targets,
  formats and commands. Start with
  [Building on Drutiny](Develop/GettingStarted.md).

## Core concepts

Concept | What it is | Learn more
------- | ---------- | ----------
**Target** | The thing being audited, such as a Drush alias, a DDEV project or a Git repository. Targets give audits a way to run commands and read metadata. | [Targets](Usage/Target.md)
**Audit** | A PHP class that gathers data from a target and decides an outcome. | [Audit reference](Develop/Audit/GettingStarted.md)
**Policy** | A YAML file that configures an audit and provides the human-readable messages for each outcome. | [Policies](Usage/Policy.md)
**Profile** | A collection of policies that are run together and rendered into a report. | [Profiles](Usage/Profile.md)
**Format** and **store** | How a report is rendered (terminal, HTML, JSON, ...) and where it is written (stdout or the filesystem). | [Reports](Usage/Reports.md)
**Source** | Where policies and profiles are loaded from. Drutiny ships a local filesystem source; extensions can add others. | [Sources](Develop/Extending/Sources.md)
**Extension** | Any directory with a `drutiny.yml` (or `drutiny.php`) file. Extensions add services, audits, policies, profiles and commands. | [Building on Drutiny](Develop/GettingStarted.md)

## Quick start

Drutiny ships with a few test policies and a `test` profile. You can run
them against the built-in null target (`none:none`), which needs no site:

```bash
drutiny policy:list
drutiny policy:audit Test:Pass none:none
drutiny profile:run test none:none
```

To audit a real Drupal site, use a Drush alias as the target:

```bash
# Discover the Drush aliases available to Drutiny.
drutiny target:list drush

# Check Composer dependencies for known security advisories.
drutiny policy:audit Composer:SecurityAudit @mysite.prod

# Run a profile and write an HTML report to ./reports.
drutiny profile:run <profile> @mysite.prod --format=html --report-dir=reports
```

Drutiny core ships only a small set of policies. Most policies come from
policy libraries installed alongside Drutiny, from your own extension, or
from policies you write yourself. See [Writing policies](Develop/Policy/GettingStarted.md).

## Getting help

Drutiny is a [Symfony Console](https://symfony.com/doc/current/components/console.html)
application, so the usual help commands work:

```bash
drutiny list
drutiny help profile:run
```

Add `-v`, `-vv` or `-vvv` to any command to see more detail, including the
commands Drutiny runs against a target. See [Troubleshooting](Usage/Troubleshooting.md).

## Credits

- [Theodoros Ploumis](https://github.com/theodorosploumis) for [creating the logo](https://github.com/drutiny/drutiny/issues/79) for Drutiny.
