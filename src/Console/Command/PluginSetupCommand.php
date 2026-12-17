<?php

namespace Drutiny\Console\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Drutiny\Attribute\PluginField;
use Drutiny\Plugin;
use Drutiny\Plugin\FieldType;
use Drutiny\Plugin\Question;
use Drutiny\PluginFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Output\OutputInterface;
use Drutiny\Console\Style\DrutinyStyle;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 *
 */
#[AsCommand(name: 'plugin:setup', description: 'Register credentials against an API drutiny integrates with.')]
class PluginSetupCommand extends Command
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
            'The service to authenticate against.',
        );
    }

  /**
   * @inheritdoc
   */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new DrutinyStyle($input, $output);
        $namespace = $input->getArgument('namespace');
        if (!$this->plugins->has($namespace)) {
            $io->error("No such plugin found: $namespace.");
            return 1;
        }

        $plugin = $this->plugins->getEntry($namespace);

        $values = [];
        foreach ($plugin->getFieldAttributes() as $field) {
            $values[$field->name] = $this->setupField($field, $plugin, $io);
        }

        $plugin->saveAs($values);

        $io->success("Plugin '$namespace' has been setup.");
        return 0;
    }

    /**
     * Get user input to get the value of a field.
     */
    protected function setupField(PluginField $field, Plugin $plugin, SymfonyStyle $io)
    {
        $extra = '';
        $default_value = $field->default;
        if (isset($plugin->{$field->name})) {
            $default_value = $plugin->{$field->name};
            $extra = "<comment>";
            if ($field->type == FieldType::CONFIG) {
                $extra .= "Existing value: ".json_encode($default_value);
                if ($field->ask != Question::CONFIRMATION) {
                    $extra .= "\nLeave blank to use existing value.";
                }
            }

            $extra .= "</comment>\n";
        }
        $ask = sprintf("%s<info>[%s] </info>%s: ", $extra, $field->name, ucfirst($field->description));
        do {
            $value = match ($field->ask) {
                Question::CHOICE => $io->choice($ask, $field->choices, $default_value),
                Question::CONFIRMATION => $io->confirm($ask, $default_value ?? true),
                Question::DEFAULT => $io->ask($ask, $default_value)
            };
            if (!call_user_func($field->validation, $value)) {
                $type = gettype($value);
                $io->error("Input '$value' ($type) failed validation ({$field->validation})");
                continue;
            }
            break;
        } while (true);
        return $value;
    }
}
