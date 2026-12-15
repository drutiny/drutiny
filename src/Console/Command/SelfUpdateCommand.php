<?php

namespace Drutiny\Console\Command;

use Drutiny\Console\UpdateManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * Self update command.
 */
#[AsCommand(name: 'self-update', description: 'Update Drutiny by downloading latest phar release.')]
class SelfUpdateCommand extends Command
{
    /** @param \Closure(): UpdateManager $updateManager */
    public function __construct(
        #[AutowireServiceClosure(UpdateManager::class)]
        private \Closure $updateManager,
    ) {
        parent::__construct();
    }

    /**
     * {@inheritdoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $exit = ($this->updateManager)()->checkForUpdates($input, $output, []);

        if ($exit === Command::INVALID) {
            $output->writeln("<info>No updates available.</info>");
            return Command::SUCCESS;
        }
        return $exit;
    }
}
