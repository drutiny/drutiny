# Drutiny Code Climate format

Adds the `codeclimate` report format, which writes the
[Code Climate engine specification](https://github.com/codeclimate/platform/blob/master/spec/analyzers/SPEC.md)
JSON format. GitLab's [Code Quality](https://docs.gitlab.com/ee/ci/testing/code_quality.html)
widget reads this format. This package is always on.

```bash
drutiny profile:run <profile> <target> --format=codeclimate --store=fs
```

See [Bundled packages](../../docs/Usage/Packages.md#code-climate).
