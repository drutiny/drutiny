<?php

namespace DrutinyTests;

use Drutiny\CacheFactory;
use Drutiny\Console\Command\PluginCollectionActionCommand;
use Drutiny\Console\Command\PolicyListCommand;
use Drutiny\Console\Command\SelfUpdateCommand;
use Drutiny\Console\UpdateManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Console\Tester\CommandTester;

class UnnamedCommandFixture extends Command
{
    protected function configure(): void
    {
        $this->setName('fixture:unnamed');
    }
}

class ModernCommandIntegrationTest extends KernelTestCase
{
    public function testApplicationRegistersSelfUpdateWithoutInitializingManager(): void
    {
        $this->assertFalse($this->container->initialized(UpdateManager::class));
        $command = $this->application->find('self-update');
        $this->assertInstanceOf(LazyCommand::class, $command);
        $this->assertInstanceOf(SelfUpdateCommand::class, $command->getCommand());
        $this->assertFalse($this->container->initialized(UpdateManager::class));
    }

    public function testNamedCommandsAreConstructedOnlyWhenUsed(): void
    {
        $this->application->all();
        $this->assertFalse($this->container->initialized(PolicyListCommand::class));

        $command = $this->application->find('policy:list');
        $this->assertSame('Show all policies available.', $command->getDescription());
        $this->assertFalse($this->container->initialized(PolicyListCommand::class));

        $this->assertInstanceOf(PolicyListCommand::class, $command->getCommand());
        $this->assertTrue($this->container->initialized(PolicyListCommand::class));
    }

    public function testPluginCollectionCommandsAreRegisteredLazily(): void
    {
        $command = $this->application->find('http:authorization:list');
        $this->assertInstanceOf(LazyCommand::class, $command);
        $this->assertSame('List the available configurations for http:authorization.', $command->getDescription());
        $this->assertInstanceOf(PluginCollectionActionCommand::class, $command->getCommand());

        $tester = new CommandTester($command);
        $this->assertSame(0, $tester->execute([]));
        $this->assertStringContainsString('There are no plugins setup for http:authorization', $tester->getDisplay());
    }

    public function testCommandsWithoutCompileTimeNamesAreAddedEagerly(): void
    {
        $kernel = new Kernel('phpunit', 'test-dev');
        $kernel->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                $container->register(UnnamedCommandFixture::class, UnnamedCommandFixture::class)->addTag('command');
            }
        });

        $command = $kernel->getApplication()->find('fixture:unnamed');
        $this->assertInstanceOf(UnnamedCommandFixture::class, $command);
    }

    public function testLazyCommandsRespectIsEnabled(): void
    {
        // PharExtractCommand is only enabled when running from a phar.
        $this->assertFalse($this->application->has('phar-extract'));
    }

    public function testCacheLocatorResolvesRegisteredServices(): void
    {
        $ids = array_values($this->container->getParameter('cache.registry'));
        $this->assertNotEmpty($ids);
        $factory = $this->container->get(CacheFactory::class);

        $this->assertSame($ids, array_keys($factory->all()));
        foreach ($ids as $id) {
            $this->assertSame($this->container->get($id), $factory->get($id));
        }
    }

    public function testUpdateManagerAutowiresExplicitServices(): void
    {
        $this->assertFalse($this->container->initialized(UpdateManager::class));
        $manager = $this->container->get(UpdateManager::class);

        $this->assertInstanceOf(UpdateManager::class, $manager);
        $this->assertInstanceOf(
            UpdateManager::class,
            UpdateManager::create($this->container, $this->container->get('plugingithub'))
        );
    }
}
