<?php

namespace Drutiny\Console\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Drutiny\Plugin\FieldType;
use Drutiny\PluginFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Yaml\Yaml;

/**
 *
 */
#[AsCommand(name: 'plugin:view', description: 'View configuration of a particular plugin.')]
class PluginViewCommand extends Command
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
        )
        ->addOption(
            'show',
            null,
            InputOption::VALUE_NONE,
            'Print credential values to the terminal.'
        )
        ;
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

        foreach ($plugin->getFieldAttributes() as $name => $field) {
            $value = Yaml::dump($plugin->{$name});
            if ($field->type == FieldType::CREDENTIAL && !$input->getOption('show')) {
                $value = str_pad('', strlen($value), '*');
            }
            $rows[] = [$name, $field->type->key(), $value];
        }
        $io->table(['Name', 'Type', 'Value'], $rows);
        return 0;
    }
}
