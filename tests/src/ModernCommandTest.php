<?php

namespace DrutinyTests;

use Drutiny\CacheFactory;
use Drutiny\Console\Command\AbstractBaseCommand;
use Drutiny\Console\Command\CacheClearCommand;
use Drutiny\Console\Command\SelfUpdateCommand;
use Drutiny\Console\UpdateManager;
use Drutiny\Settings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use LogicException;
use Psr\Container\ContainerInterface;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

class ModernCommandTest extends TestCase
{
    #[DataProvider('updateResults')]
    public function testSelfUpdateResolvesManagerOnlyWhenExecuted(int $managerResult, int $commandResult): void
    {
        $manager = $this->createMock(UpdateManager::class);
        $manager->expects($this->once())->method('checkForUpdates')->willReturn($managerResult);
        $resolved = false;
        $command = new SelfUpdateCommand(function () use ($manager, &$resolved): UpdateManager {
            $resolved = true;
            return $manager;
        });

        $this->assertFalse($resolved);
        $tester = new CommandTester($command);
        $this->assertSame($commandResult, $tester->execute([]));
        $this->assertTrue($resolved);
        if ($managerResult === Command::INVALID) {
            $this->assertStringContainsString('No updates available.', $tester->getDisplay());
        }
    }

    public static function updateResults(): iterable
    {
        yield 'no updates' => [Command::INVALID, Command::SUCCESS];
        yield 'failure' => [Command::FAILURE, Command::FAILURE];
    }

    public function testSelfUpdateAutowiresLazyServiceClosure(): void
    {
        $container = new ContainerBuilder();
        $container->register(UpdateManager::class)->setSynthetic(true)->setPublic(true);
        $container->register(SelfUpdateCommand::class)->setAutowired(true)->setPublic(true);
        $container->compile();
        $command = $container->get(SelfUpdateCommand::class);
        $manager = $this->createMock(UpdateManager::class);
        $manager->expects($this->once())->method('checkForUpdates')->willReturn(Command::INVALID);
        $container->set(UpdateManager::class, $manager);

        $tester = new CommandTester($command);
        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('No updates available.', $tester->getDisplay());
    }

    #[DataProvider('cacheOptions')]
    public function testCacheClearUsesInjectedServices(bool $twigOnly): void
    {
        $settings = new Settings(new ParameterBag([
            'cache.registry' => ['test.cache'],
            'source.cache.registry' => [],
            'twig.cache' => sys_get_temp_dir() . '/drutiny-missing-' . bin2hex(random_bytes(12)),
        ]));
        $cache = $this->createMock(AdapterInterface::class);
        $cache->expects($twigOnly ? $this->never() : $this->once())->method('clear')->willReturn(true);
        $container = $this->createMock(ContainerInterface::class);
        $container->expects($twigOnly ? $this->never() : $this->once())->method('get')->with('test.cache')->willReturn($cache);
        $command = new CacheClearCommand(new CacheFactory($container, $settings), $settings);
        $tester = new CommandTester($command);

        global $kernel;
        $originalKernel = $kernel ?? null;
        $kernel = new class {
            public function refresh(): void
            {
            }
        };
        try {
            $this->assertSame(Command::SUCCESS, $tester->execute($twigOnly ? ['--twig-only' => true] : []));
        } finally {
            $kernel = $originalKernel;
        }
        $this->assertStringContainsString('Cache is already cleared:', $tester->getDisplay());
        if (!$twigOnly) {
            $this->assertStringContainsString('test.cache is cleared.', $tester->getDisplay());
        }
    }

    public static function cacheOptions(): iterable
    {
        yield 'all caches' => [false];
        yield 'twig only' => [true];
    }

    public function testAbstractBaseCommandSubclassesFailWithMigrationInstructions(): void
    {
        try {
            new class ($this->createStub(ContainerInterface::class)) extends AbstractBaseCommand {
            };
            $this->fail('AbstractBaseCommand subclasses must not be constructible.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('extends ' . AbstractBaseCommand::class . ', which was removed in drutiny/drutiny 4.0', $e->getMessage());
            $this->assertStringContainsString('Extend ' . Command::class . ' instead.', $e->getMessage());
            $this->assertStringContainsString('Rename doExecute() to execute().', $e->getMessage());
        }
    }
}
