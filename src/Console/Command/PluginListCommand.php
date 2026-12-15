<?php

namespace Drutiny\Console\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Drutiny\PluginFactory;
use Symfony\Component\Yaml\Yaml;

/**
 *
 */
#[AsCommand(name: 'plugin:list', description: 'List all available plugins.')]
class PluginListCommand extends Command
{
    public function __construct(
        protected PluginFactory $plugins
    ) {
        parent::__construct();
    }

  /**
   * @inheritdoc
   */
    protected function configure(): void
    {
        $this
        ->addOption('format', 'f', InputOption::VALUE_OPTIONAL, 'Choose the output format (json or yaml)');
    }

  /**
   * @inheritdoc
   */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $rows = [];
        foreach ($this->plugins->all() as $name => $plugin) {
            if ($plugin->isHidden()) {
                continue;
            }

            $state = $plugin->isInstalled() ? 'Installed' : 'Not Installed';
            $rows[$name] = [$name, $state];
        }
        ksort($rows);

        $output->write(match ($input->getOption('format')) {
            'json' => json_encode($rows),
            'yaml' => Yaml::dump($rows),
            default => $io->table(['Namespace', 'Status'], $rows) ?? ''
        });

        return 0;
    }
}
