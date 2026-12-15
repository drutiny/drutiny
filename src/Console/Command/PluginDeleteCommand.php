<?php

namespace Drutiny\Console\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Drutiny\PluginFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 *
 */
#[AsCommand(name: 'plugin:delete', description: 'Delete the configuration of a plugin.')]
class PluginDeleteCommand extends Command
{
    public function __construct(protected PluginFactory $plugins)
    {
        parent::__construct();
    }

  /**
   * @inheritdoc
   */
    protected function configure(): void
    {
        $this
        ->addArgument(
            'namespace',
            InputArgument::REQUIRED,
            'The plugin name.',
        );
    }

  /**
   * @inheritdoc
   */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $namespace = $input->getArgument('namespace');
        if (!$this->plugins->has($namespace)) {
            $io->error("No such plugin found: $namespace.");
            return 1;
        }

        $plugin = $this->plugins->getEntry($namespace);

        if (!$plugin->isInstalled()) {
            $io->error('Plugin is not installed. Run `plugin:setup '.$namespace.'` to install it.');
            return 1;
        }

        if (!$io->confirm("Are you sure you want to uninstall the '$namespace' plugin?")) {
            return 0;
        }

        $plugin->delete();
        $io->success("Plugin configuration removed.");

        return 0;
    }
}
