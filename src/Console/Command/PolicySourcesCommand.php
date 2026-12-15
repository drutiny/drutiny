<?php

namespace Drutiny\Console\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Drutiny\LanguageManager;
use Drutiny\PolicyFactory;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Drutiny\PolicySource\PushablePolicySourceInterface;

/**
 *
 */
#[AsCommand(name: 'policy:sources', description: 'Show all policy sources.')]
class PolicySourcesCommand extends DrutinyBaseCommand
{
    use LanguageCommandTrait;

    public function __construct(
        protected PolicyFactory $policyFactory,
        protected LanguageManager $languageManager
    ) {
        parent::__construct();
    }
  /**
   * @inheritdoc
   */
    protected function configure(): void
    {
        $this->configureLanguage();
    }

  /**
   * @inheritdoc
   */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach ($this->policyFactory->sources as $source) {
            $driver = $this->policyFactory->getSource($source->name);
            $pushable = ($driver instanceof PushablePolicySourceInterface) ? 'Yes' : 'No';
            $rows[] = [$source->name, get_class($driver), $source->weight, $pushable];
        }

        $io = new SymfonyStyle($input, $output);
        $headers = ['Source', 'Class', 'Weight', 'Pushable'];
        $io->table($headers, $rows);

        return 0;
    }

  /**
   *
   */
    protected function formatDescription($text)
    {
        $lines = explode(PHP_EOL, $text);
        $text = implode(' ', $lines);
        return wordwrap($text, 50);
    }
}
