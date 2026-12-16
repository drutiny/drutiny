# bulk

This extension runs many Drutiny `profile:run` jobs through a message queue,
processed by any number of workers. It supports AMQP (for example RabbitMQ)
and AWS SQS queues.

## Installation

The bulk commands are available once at least one queue transport's dependency
is installed alongside Drutiny:

- AMQP (e.g. RabbitMQ): `composer require php-amqplib/php-amqplib:^3.8`
- AWS SQS: `composer require aws/aws-sdk-php:^3.400`

## Spin up RabbitMQ with Docker

A quick way to get an [AMQP](https://www.amqp.org/) service is to spin up
[RabbitMQ](https://www.rabbitmq.com/) in a
[docker container](https://hub.docker.com/_/rabbitmq). This extensions ships a
simple command that will run this for you:

     drutiny bulk:run-queue-service

This will run in the foreground and can be killed and exited using Ctrl-C. It is
ephemeral so the queue will be lost if you exit the service.

## Sending profile:run jobs to the queue.

To send jobs to the queue, use the `bulk:queue` command. You can either send
individual jobs to the queue one at a time or send a batch of jobs using a file.

Both `bulk:queue` and `bulk:work` take `--queue-service` (`-s`): `amqp`
(the default) or `sqs`. Set up the AMQP connection with
`drutiny plugin:setup queue:amqp`. SQS is configured with `queue.sqs.*`
parameters; see [Bundled packages](../../docs/Usage/Packages.md#bulk).

### Sending an individual job

     drutiny bulk:queue my_custom_profile @sitealias.dev -f html -f json

The above command will send a job to the queue to `profile:run` the `my_custom_profile`
profile against the `@sitealias.dev` target and render the results in html and json formats.

### Sending a batch of jobs

    drutiny bulk:queue my_custom_profile --target-list=targets.txt -f html

The above command will send a job to the queue for each line in `targets.txt`
where each line is a target like `drush:@sitealias.dev`.

## Processing jobs from the queue.

    drutiny bulk:work

You can run as many workers in parallel as you like. Consider using
something like [Supervisord](http://supervisord.org/) to keep them running.
