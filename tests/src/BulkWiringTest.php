<?php

namespace DrutinyTests;

use Drutiny\Bulk\Commands\WorkCommand;
use Drutiny\Bulk\EventDispatcher\BulkEventSubscriber;
use Drutiny\Bulk\QueueService\AmqpService;
use Drutiny\Bulk\QueueService\QueueServiceFactory;
use Drutiny\Bulk\QueueService\QueueServiceInterface;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use PHPUnit\Framework\TestCase;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\EventDispatcher\EventDispatcher;

class BulkWiringTest extends TestCase
{
    private function buildContainer(bool $withAmqp): ContainerBuilder
    {
        $container = new ContainerBuilder();
        if ($withAmqp) {
            $container->register(AmqpService::class)->setSynthetic(true);
        }
        $container->register('bulk.logger', NullLogger::class);
        $container->register('bulk.logger.logfile', TestHandler::class)->setPublic(true);
        foreach ([QueueServiceFactory::class, BulkEventSubscriber::class, WorkCommand::class] as $class) {
            $container->register($class)->setAutowired(true)->setPublic(true);
        }
        $container->compile();
        return $container;
    }

    public function testQueueServicesResolveOnlyInstalledTransports(): void
    {
        $container = $this->buildContainer(true);
        $amqp = $this->createMock(QueueServiceInterface::class);
        $container->set(AmqpService::class, $amqp);

        $factory = $container->get(QueueServiceFactory::class);
        $this->assertSame($amqp, $factory->load('amqp'));

        $this->expectException(NotFoundExceptionInterface::class);
        $factory->load('sqs');
    }

    public function testWorkCommandAndSubscriberAutowireTheirServices(): void
    {
        $container = $this->buildContainer(false);

        $this->assertSame('bulk:work', $container->get(WorkCommand::class)->getName());

        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber($container->get(BulkEventSubscriber::class));
        $output = new BufferedOutput(OutputInterface::VERBOSITY_DEBUG);
        $dispatcher->dispatch(new ConsoleCommandEvent(new Command('test'), new ArrayInput([]), $output), ConsoleEvents::COMMAND);
        $this->assertSame(Level::Debug, $container->get('bulk.logger.logfile')->getLevel());
    }
}
