# Bundled packages

Drutiny 4 bundles several integrations that used to be separate Composer
packages. They live in the `packages/` directory of `drutiny/drutiny`. Some
are always on. Others stay switched off until you install their optional
dependencies with Composer; they then switch on automatically.

Package | Provides | Needs
------- | -------- | -----
[AWS](#aws) | A shared AWS client factory for other extensions. | `async-aws/core`
[Bulk](#bulk) | Queue-based bulk profile runs. | `php-amqplib/php-amqplib:^3.8` or `aws/aws-sdk-php:^3.400`
[Cloudflare](#cloudflare) | Cloudflare audits. | Nothing
[Code Climate](#code-climate) | The `codeclimate` report format. | Nothing
[JUnit](#junit) | The `junit` report format. | `llaumgui/junit-xml`
[Pantheon](#pantheon) | The `pantheon` target. | Nothing (uses `terminus` and `drush`)

The older standalone packages (`drutiny/bulk`, `drutiny/cloudflare` and so
on) conflict with Drutiny 4. Remove them from your project when you upgrade.

## AWS

Registers an `AsyncAws\Core\AwsClientFactory` service that other extensions
can inject.

```bash
composer require async-aws/core
```

## Bulk

Runs many `profile:run` jobs through a message queue, with any number of
workers. Install one of the queue transports:

```bash
# AMQP, for example RabbitMQ.
composer require php-amqplib/php-amqplib:^3.8

# AWS SQS.
composer require aws/aws-sdk-php:^3.400
```

Command | Purpose
------- | -------
`bulk:queue <profile> [<target>]` | Queue a profile run. Use `--target-list=<file>` to queue one job per line in a file, such as `drush:@mysite.prod`. `--format` defaults to `json` and `--store` to `fs`.
`bulk:work` | Process jobs from the queue. Run as many workers as you like, for example under [Supervisord](http://supervisord.org/).
`bulk:run-queue-service` | Run an ephemeral RabbitMQ container with Docker for local testing (AMQP only).

Both `bulk:queue` and `bulk:work` take `--queue-service` (`-s`), either
`amqp` (the default) or `sqs`.

```bash
drutiny bulk:run-queue-service
drutiny bulk:queue <profile> --target-list=targets.txt -f html
drutiny bulk:work
```

Configure the AMQP connection with `drutiny plugin:setup queue:amqp`.
Configure SQS with parameters in `drutiny.yml`:

```yaml title="drutiny.yml"
parameters:
  queue.sqs.region: us-east-1
  # Optional. Passed to the Aws\Sqs\SqsClient constructor.
  queue.sqs.client: {}
  queue.sqs.VisibilityTimeout: 600
  queue.sqs.pollDelay: 5
  queue.sqs.earlyAck: false
```

Errors from bulk runs are logged to `%log.directory%/bulk-errors.log.json`.

## Cloudflare

Audit classes for Cloudflare zones, DNS, firewall rules, page rules,
analytics and account members. See the
[Cloudflare audit class reference](../Develop/Audit/Reference/cloudflare.md).

Set up your API credentials first:

```bash
drutiny plugin:setup cloudflare:api
```

## Code Climate

Adds the `codeclimate` format, which writes the
[Code Climate engine specification](https://github.com/codeclimate/platform/blob/master/spec/analyzers/SPEC.md)
JSON format. GitLab's
[Code Quality](https://docs.gitlab.com/ee/ci/testing/code_quality.html)
widget reads this format.

```bash
drutiny profile:run <profile> <target> --format=codeclimate --store=fs
```

## JUnit

Adds the `junit` format, which writes JUnit XML for CI test reports.

```bash
composer require llaumgui/junit-xml
drutiny profile:run <profile> <target> --format=junit --store=fs
```

## Pantheon

Adds the `pantheon` target type for sites hosted on Pantheon. It needs the
[Terminus](https://docs.pantheon.io/terminus) CLI and Drush. The target ID is
`<site>.<environment>`, which maps to the Drush alias
`@pantheon.<site>.<environment>`:

```bash
drutiny target:list pantheon
drutiny profile:run <profile> pantheon:mysite.live
```
