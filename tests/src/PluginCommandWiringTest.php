<?php

namespace DrutinyTests;

use Drutiny\Attribute\Plugin as PluginAttribute;
use Drutiny\Attribute\PluginField;
use Drutiny\Config\ConfigFile;
use Drutiny\Console\Command\PluginDeleteCommand;
use Drutiny\Console\Command\PluginListCommand;
use Drutiny\Console\Command\PluginSetupCommand;
use Drutiny\Console\Command\PluginViewCommand;
use Drutiny\Plugin;
use Drutiny\Plugin\FieldType;
use Drutiny\Plugin\PluginCollection;
use Drutiny\Plugin\PluginInterface;
use Drutiny\PluginFactory;
use Drutiny\Settings;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[PluginAttribute(name: 'test-plugin')]
#[PluginField(name: 'setting', description: 'Test setting')]
#[PluginField(name: 'token', description: 'Test token', type: FieldType::CREDENTIAL)]
class PluginCommandFixture
{
}

class PluginCommandWiringTest extends KernelTestCase
{
    public function testPluginLocatorIncludesPluginsAndCollections(): void
    {
        $factory = $this->container->get(PluginFactory::class);
        $registry = $this->container->getParameter('plugin.registry');
        $this->assertTrue($factory->has('github'));
        $this->assertFalse($factory->has('missing'));
        $this->assertInstanceOf(Plugin::class, $factory->get('github'));
        $this->assertInstanceOf(PluginCollection::class, $factory->getEntry('http:authorization'));
        $this->assertSame($this->container->get($registry['github']), $factory->getEntry('github'));
        $this->assertSame(array_keys($registry), array_keys(iterator_to_array($factory->all())));
    }

    public function testPluginLocatorIncludesRegistryEntriesAddedByExtensions(): void
    {
        $kernel = new Kernel('phpunit', 'test-dev');
        $kernel->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                $registry = $container->getParameter('plugin.registry');
                $registry['github-alias'] = $registry['github'];
                $container->setParameter('plugin.registry', $registry);
            }
        }, PassConfig::TYPE_BEFORE_OPTIMIZATION, -200);
        $container = $kernel->getContainer();
        $factory = $container->get(PluginFactory::class);

        $this->assertTrue($factory->has('github-alias'));
        $this->assertSame($factory->getEntry('github'), $factory->getEntry('github-alias'));
    }

    public function testPluginListSortsVisiblePluginsAndReportsState(): void
    {
        $installed = $this->createMock(PluginInterface::class);
        $installed->method('isHidden')->willReturn(false);
        $installed->method('isInstalled')->willReturn(true);
        $uninstalled = $this->createMock(PluginInterface::class);
        $uninstalled->method('isHidden')->willReturn(false);
        $uninstalled->method('isInstalled')->willReturn(false);
        $hidden = $this->createMock(PluginInterface::class);
        $hidden->method('isHidden')->willReturn(true);
        $plugins = $this->createMock(PluginFactory::class);
        $plugins->method('all')->willReturn(['zeta' => $installed, 'hidden' => $hidden, 'alpha' => $uninstalled]);

        $tester = new CommandTester(new PluginListCommand($plugins));
        $this->assertSame(Command::SUCCESS, $tester->execute(['--format' => 'json']));
        $this->assertSame([
            'alpha' => ['alpha', 'Not Installed'],
            'zeta' => ['zeta', 'Installed'],
        ], json_decode($tester->getDisplay(), true));
    }

    public function testPluginSetupViewAndDeleteUseTheFactory(): void
    {
        $config = new ConfigFile($this->testTmpDir . '/config.yml');
        $credentials = new ConfigFile($this->testTmpDir . '/credentials.yml');
        $state = new ConfigFile($this->testTmpDir . '/state.yml');
        $plugin = new Plugin(
            $config->load('test-plugin'),
            $credentials->load('test-plugin'),
            $state->load('test-plugin'),
            new ArrayInput([]),
            new BufferedOutput(),
            PluginAttribute::fromClass(PluginCommandFixture::class),
            $this->container->get(Settings::class),
            new NullLogger(),
        );
        $factory = $this->createMock(PluginFactory::class);
        $factory->method('has')->with('test-plugin')->willReturn(true);
        $factory->method('getEntry')->with('test-plugin')->willReturn($plugin);

        $setup = new CommandTester(new PluginSetupCommand($factory));
        $setup->setInputs(['example-setting', 'demo-token']);
        $this->assertSame(Command::SUCCESS, $setup->execute(['namespace' => 'test-plugin']));
        $this->assertSame('example-setting', $plugin->setting);
        $this->assertSame('demo-token', $plugin->token);

        $view = new CommandTester(new PluginViewCommand($factory));
        $this->assertSame(Command::SUCCESS, $view->execute(['namespace' => 'test-plugin']));
        $this->assertStringContainsString('example-setting', $view->getDisplay());
        $this->assertStringNotContainsString('demo-token', $view->getDisplay());

        $show = new CommandTester(new PluginViewCommand($factory));
        $this->assertSame(Command::SUCCESS, $show->execute(['namespace' => 'test-plugin', '--show' => true]));
        $this->assertStringContainsString('demo-token', $show->getDisplay());

        $delete = new CommandTester(new PluginDeleteCommand($factory));
        $delete->setInputs(['yes']);
        $this->assertSame(Command::SUCCESS, $delete->execute(['namespace' => 'test-plugin']));
        $this->assertStringNotContainsString('demo-token', file_get_contents($credentials->getFilepath()));
    }

    #[DataProvider('pluginCommands')]
    public function testUnknownPluginReportsError(string $command): void
    {
        $input = new ArrayInput(['command' => $command, 'namespace' => 'missing-plugin']);
        $this->assertSame(Command::FAILURE, $this->application->run($input, $this->output));
        $this->assertStringContainsString('No such plugin found: missing-plugin.', $this->output->fetch());
    }

    public static function pluginCommands(): iterable
    {
        yield ['plugin:view'];
        yield ['plugin:setup'];
        yield ['plugin:delete'];
    }
}
