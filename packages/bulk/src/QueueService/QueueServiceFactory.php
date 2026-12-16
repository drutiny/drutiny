<?php

namespace Drutiny\Bulk\QueueService;

use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

class QueueServiceFactory {
    /**
     * @param ContainerInterface $container
     *   Transports keyed by name. Each is registered only when its SDK is
     *   installed (see drutiny.php).
     */
    public function __construct(
        #[AutowireLocator(['amqp' => '?' . AmqpService::class, 'sqs' => '?' . AwsSqsService::class])]
        protected ContainerInterface $container
    )
    {}

    /**
     * Load a queue service.
     */
    public function load(string $name):QueueServiceInterface {
        return $this->container->get($name);
    }
}
