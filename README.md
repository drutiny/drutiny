# Drutiny - automated site auditing

<img src="https://github.com/drutiny/drutiny/raw/3.2.x/assets/logo.png" alt="Drutiny logo" align="right"/>

[![CI](https://github.com/drutiny/drutiny/actions/workflows/ci.yml/badge.svg)](https://github.com/drutiny/drutiny/actions/workflows/ci.yml)
[![Latest Stable Version](https://poser.pugx.org/drutiny/drutiny/v/stable)](https://packagist.org/packages/drutiny/drutiny)
[![Total Downloads](https://poser.pugx.org/drutiny/drutiny/downloads)](https://packagist.org/packages/drutiny/drutiny)
[![License](https://poser.pugx.org/drutiny/drutiny/license)](https://packagist.org/packages/drutiny/drutiny)

Drutiny is a command line tool and PHP framework for auditing websites,
typically Drupal sites. It runs policies against a target (such as a Drush
alias or a DDEV project) and renders the results as a terminal, Markdown,
HTML or JSON report.

## Installation

Drutiny 4 needs PHP 8.4.1 or later. Install it into a Composer project:

    composer require drutiny/drutiny:^4.0
    ./vendor/bin/drutiny list

To audit Drupal sites you also need the tools your targets use, such as
`drush`, `ddev` or `lando`.

## Quick start

    # Run the bundled test profile against the null target.
    ./vendor/bin/drutiny profile:run test none:none

    # Find targets, policies and profiles.
    ./vendor/bin/drutiny target:list drush
    ./vendor/bin/drutiny policy:list
    ./vendor/bin/drutiny profile:list

    # Audit a Drupal site.
    ./vendor/bin/drutiny policy:audit Composer:SecurityAudit @mysite.prod
    ./vendor/bin/drutiny profile:run <profile> @mysite.prod --format=html --report-dir=reports

## Documentation

The documentation is in the [`docs`](docs/README.md) directory:

- **Using Drutiny:** [installation](docs/Usage/Installation.md),
  [targets](docs/Usage/Target.md), [policies](docs/Usage/Policy.md),
  [profiles](docs/Usage/Profile.md), [reports](docs/Usage/Reports.md),
  [configuration](docs/Usage/Setup.md) and
  [bundled packages](docs/Usage/Packages.md).
- **Building on Drutiny:** [create your own tool](docs/Develop/GettingStarted.md),
  [write policies](docs/Develop/Policy/GettingStarted.md),
  [profiles](docs/Develop/Profile/GettingStarted.md) and
  [audit classes](docs/Develop/Audit/GettingStarted.md), and
  [extend Drutiny](docs/Develop/Extending/Container.md).
- **Upgrading from Drutiny 3:** see [Upgrading to Drutiny 4](docs/Develop/Upgrading.md)
  and the [CHANGELOG](CHANGELOG.md).

## Getting help

    ./vendor/bin/drutiny help profile:run

Add `-vvv` to any command to see the commands Drutiny runs against a target.

## Credits

- [Theodoros Ploumis](https://github.com/theodorosploumis) for [creating the logo](https://github.com/drutiny/drutiny/issues/79) for Drutiny.
