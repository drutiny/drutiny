# Contributing

Drutiny is developed at [github.com/drutiny/drutiny](https://github.com/drutiny/drutiny).
Bug reports and pull requests are welcome.

## Run Drutiny from source

```bash
git clone https://github.com/drutiny/drutiny.git
cd drutiny
composer install
./bin/drutiny list
```

Run `./bin/drutiny` from the repository root. A source checkout uses the
current directory as its project directory.

## Tests and coding standards

```bash
./vendor/bin/phpunit
./vendor/bin/phpunit --filter KernelExtensionDiscoveryTest
./vendor/bin/phpcs
```

Tests live in `tests/src`. `DrutinyTests\KernelTestCase` boots a test
container.

## Repository layout

Path | Contents
---- | --------
`src/` | The core framework.
`packages/` | Bundled integrations. Each has its own `drutiny.yml`, and optionally a `package.yml` dependency gate.
`Policies/`, `Profiles/` | The bundled test policies and profiles, and `Composer:SecurityAudit`.
`twig/` | Report and documentation templates.
`drutiny.yml`, `drutiny.php` | Core services and parameters.
`compiler.drutiny.yml` | Core compiler passes, with comments explaining each one.
`dependencies.drutiny.yml` | Core expression functions.
`twig.drutiny.yml` | Core Twig filters, functions, tests, extensions and globals. Run `composer docs:reference` after changing it.
`docs/` | This documentation.

## Documentation

The documentation is built with [Zensical](https://zensical.org/), which reads
its configuration from `mkdocs.yml`. To preview
it with Docker:

```bash
composer docs        # Serves the docs at http://localhost:8000
composer docs:build  # Builds the site into ./site
```

Or with Python:

```bash
pip install zensical
zensical serve
```

Add new pages to the `nav` in `mkdocs.yml`.
