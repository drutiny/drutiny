# Formats and stores

A format renders a report, and a store writes the rendered report
somewhere. See [Reports](../../Usage/Reports.md) for the built-in ones.

## Create a format

Implement `Drutiny\Report\FormatInterface`, or extend
`Drutiny\Report\Format\FilesystemFormat` for a format that can be written
to a file. Name the format and its file extension with `#[AsFormat]`:

```php
<?php

namespace Acme\SiteAudit\Format;

use Drutiny\Attribute\AsFormat;
use Drutiny\Report\Format\FilesystemFormat;
use Drutiny\Report\RenderedReport;
use Drutiny\Report\Report;

#[AsFormat(name: 'csv-summary', extension: 'csv')]
class CsvSummary extends FilesystemFormat
{
    public function render(Report $report): RenderedReport
    {
        $this->buffer->writeln('policy,outcome,severity');
        foreach ($report->results as $response) {
            $this->buffer->writeln(implode(',', [
                $response->policy->name,
                $response->getType(),
                $response->policy->severity->value,
            ]));
        }
        return new RenderedReport($report->getName(), $this->buffer);
    }
}
```

```yaml
services:
  _defaults:
    autowire: true
    autoconfigure: true

  Acme\SiteAudit\Format\CsvSummary:
    tags: [format]
```

```bash
drutiny profile:run <profile> <target> --format=csv-summary --store=fs
```

The `Drutiny\Report\Report` has the `results` (`AuditResponse` objects keyed
by policy name), `profile`, `target`, `uri`, `severity`, `successful` and the
reporting period. `$report->getName()` gives the default file name.

A format's `render()` can return several `RenderedReport` objects (as an
array or generator) to write more than one file.

For a template-based format, extend `Drutiny\Report\Format\HTML` or
`Markdown`. Those read the profile's [`format`](../Profile/GettingStarted.md#format)
settings.

The profile's options for your format arrive in `setDefinition()` as a
`Drutiny\Profile\FormatDefinition`, with `template` and `content`
properties.

## Stores

Implement `Drutiny\Report\Store\StoreInterface`, name the store with
`#[AsStore]` and tag it `store`. `store()` returns a URI for where the report
went, which Drutiny shows to the user.

```php
#[AsStore(name: 's3')]
class S3Store implements StoreInterface
{
    public function store(RenderedReport $render, FormatInterface $format, Report $report): Uri
    {
        // Upload (string) $render ...
        return new Uri("s3://reports/{$render->name}");
    }
}
```

```bash
drutiny profile:run <profile> <target> -f json --store=s3
```
