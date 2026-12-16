<?php

namespace Drutiny\Bulk\EventDispatcher;

use Monolog\Handler\AbstractHandler;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class BulkEventSubscriber implements EventSubscriberInterface {

    public function __construct(
        #[Autowire(service: 'bulk.logger.logfile')]
        protected AbstractHandler $logfile,
    ) {
    }

    public static function getSubscribedEvents(): array {
        return [
            ConsoleEvents::COMMAND => 'commandRun',
        ];
    }

    /**
     * Set the bulk log level from the command's verbosity.
     */
    public function commandRun(ConsoleCommandEvent $event) {
        switch ($event->getOutput()->getVerbosity()) {
            case OutputInterface::VERBOSITY_VERBOSE:
              $this->logfile->setLevel('NOTICE');
              break;
            case OutputInterface::VERBOSITY_VERY_VERBOSE:
              $this->logfile->setLevel('INFO');
              break;
            case OutputInterface::VERBOSITY_DEBUG:
              $this->logfile->setLevel('DEBUG');
              break;
            default:
              $this->logfile->setLevel('WARNING');
              break;
          }
    }
}