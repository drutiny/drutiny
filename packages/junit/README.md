# Drutiny JUnit format

Adds the `junit` report format, which writes JUnit XML for CI test reports.

This package switches on when `llaumgui/junit-xml` is installed:

```bash
composer require llaumgui/junit-xml
drutiny profile:run <profile> <target> --format=junit --store=fs
```

See [Bundled packages](../../docs/Usage/Packages.md#junit).
