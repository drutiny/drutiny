# Drutiny Pantheon

Adds the `pantheon` target type for sites hosted on
[Pantheon](https://pantheon.io). This package is always on. It needs the
[Terminus](https://docs.pantheon.io/terminus) CLI and Drush.

The target ID is `<site>.<environment>`, which maps to the Drush alias
`@pantheon.<site>.<environment>`:

```bash
drutiny target:list pantheon
drutiny profile:run <profile> pantheon:mysite.live
```

See [Bundled packages](../../docs/Usage/Packages.md#pantheon).
