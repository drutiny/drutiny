<?php

namespace DrutinyTests;

use Drutiny\Attribute\AsService;
use Drutiny\Target\Service\Drush;
use Drutiny\Target\Service\ServiceFactory;
use Drutiny\Target\Service\ServiceInterface;
use Drutiny\Target\Transport\TransportInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ServiceLocator;

interface UnregisteredTargetServiceDependency
{
}

#[AsService(name: 'fixture')]
class TargetServiceFixture implements ServiceInterface
{
    public function __construct(public TransportInterface $transport, public UnregisteredTargetServiceDependency $dependency)
    {
    }
}

class TargetServiceFactoryTest extends KernelTestCase
{
    public function testTargetServicesUseTheTransportAndDeclaredDependencies(): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->method('send')->willReturn('/usr/local/bin/drush');

        $factory = $this->container->get(ServiceFactory::class);
        $drush = $factory->get('drush', $transport);

        $this->assertInstanceOf(Drush::class, $drush);
        $this->assertSame($transport, (new ReflectionProperty($drush, 'transport'))->getValue($drush));
        $this->assertSame($this->container->get(LoggerInterface::class), (new ReflectionProperty($drush, 'logger'))->getValue($drush));

        $locator = (new ReflectionProperty($factory, 'container'))->getValue($factory);
        $this->assertInstanceOf(ServiceLocator::class, $locator);
        $this->assertSame([LoggerInterface::class], array_keys($locator->getProvidedServices()));
    }

    public function testMissingDependenciesFailWhenTheServiceIsRequested(): void
    {
        $kernel = new Kernel('phpunit', 'test-dev');
        $kernel->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                $container->register(TargetServiceFixture::class, TargetServiceFixture::class)->addTag('service');
            }
        }, PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
        $factory = $kernel->getContainer()->get(ServiceFactory::class);

        $this->expectException(NotFoundExceptionInterface::class);
        $factory->get('fixture', $this->createStub(TransportInterface::class));
    }
}
