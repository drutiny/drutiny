<?php

namespace Drutiny\Console\Command;

use Drutiny\Event\RuntimeDependencyCheckEvent;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 *
 */
class StatusCommand extends DrutinyBaseCommand
{

    public function __construct(protected EventDispatcher $eventDispatcher)
    {
        parent::__construct();
    }
    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this
        ->setName('status')
        ->setDescription('Review key details about Drutiny\'s runtime environment')
        ;
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $style = new SymfonyStyle($input, $output);

        $headers = ['Criteria', 'Status', 'Value', 'Details'];
        $rows = [];

        $event = new RuntimeDependencyCheckEvent();
        $this->eventDispatcher->dispatch($event, 'status');

        foreach ($event->getRuntimeDependencies() as $dependency) {
            $rows[] = [
              $dependency->getName(),
              $dependency->getStatus() ? 'Pass' : 'Fail',
              $dependency->getValue(),
              $dependency->getDetails(),
            ];
        }

        $style->table($headers, $rows);

        return 0;
    }
}
