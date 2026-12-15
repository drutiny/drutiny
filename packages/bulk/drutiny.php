<?php

/**
 * Conditional registration of the bulk queue transports.
 *
 * The bulk package activates whenever EITHER transport dependency is installed
 * (see package.yml `requires_any`). Each transport's service is only registered
 * when its SDK classes are actually available, so the compiled container never
 * references a class from an uninstalled dependency.
 *
 * @var \Symfony\Component\DependencyInjection\ContainerBuilder $container
 */

use Aws\Sqs\SqsClient;
use Drutiny\Bulk\Commands\RunQueueServiceCommand;
use Drutiny\Bulk\QueueService\AmqpService;
use Drutiny\Bulk\QueueService\AwsSqsService;
use Drutiny\Bulk\QueueService\SqsClientFactory;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use Symfony\Component\DependencyInjection\Reference;

$register = function (string $id) use ($container) {
    return $container->register($id, $id)
        ->setAutowired(true)
        ->setAutoconfigured(true)
        ->setPublic(true);
};

// AMQP transport — needs php-amqplib/php-amqplib.
if (class_exists(AMQPStreamConnection::class)) {
    $register(AmqpService::class);
    // AMQP-specific helper command (defines the queue:amqp plugin dependency).
    $register(RunQueueServiceCommand::class)->addTag('command');
}

// AWS SQS transport — needs aws/aws-sdk-php. The SqsClient is built from
// drutiny settings via a factory because its constructor is not autowirable.
if (class_exists(SqsClient::class)) {
    $register(SqsClientFactory::class);

    $container->register(SqsClient::class, SqsClient::class)
        ->setFactory([new Reference(SqsClientFactory::class), 'create'])
        ->setPublic(true);

    $register(AwsSqsService::class);
}
