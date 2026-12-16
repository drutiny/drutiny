<?php

namespace Drutiny\Console;

use Monolog\ErrorHandler;
use Monolog\Handler\AbstractHandler;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Application as BaseApplication;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\ListCommand;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\GenericEvent;

/**
 * @author Fabien Potencier <fabien@symfony.com>
 */
class Application extends BaseApplication
{
    /** @param \Closure(): LoggerInterface $phpLogger */
    public function __construct(
        string $name,
        string $version,
        protected EventDispatcher $dispatcher,
        protected LoggerInterface $logger,
        #[AutowireServiceClosure('logger.php')]
        protected \Closure $phpLogger,
        #[Autowire(service: 'logger.logfile')]
        protected AbstractHandler $logfile,
    ) {
        parent::__construct($name, $version);
        $this->setDispatcher($dispatcher);
    }

    protected function getDefaultInputDefinition(): InputDefinition
    {
        $definition = parent::getDefaultInputDefinition();
        $definition->addOption(
            new InputOption('dtag', null, InputOption::VALUE_OPTIONAL, 'Tag for internal use.')
        );
        return $definition;
    }

    /**
     * {@inheritdoc}
     */
    public function doRun(InputInterface $input, OutputInterface $output): int
    {
        $event = new GenericEvent('application.run', [
        'input' => $input,
        'output' => $output,
        'name' => $this->getName(),
        'version' => $this->getVersion(),
        ]);
        $this->dispatcher->dispatch($event, $event->getSubject());
        return parent::doRun($input, $output);
    }

    /**
     * {@inheritdoc}
     */
    protected function doRunCommand(Command $command, InputInterface $input, OutputInterface $output): int
    {
        ErrorHandler::register(($this->phpLogger)());
        $startTimer = microtime(true);
        switch ($output->getVerbosity()) {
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

        try {
            if (!$command instanceof ListCommand) {
                $returnCode = parent::doRunCommand($command, $input, $output);
                $endTimer = microtime(true);

                $event = new GenericEvent('command.exit', [
                'command' => $command,
                'input' => $input,
                'output' => $output,
                'exitCode' => $returnCode,
                'runtime' => ($endTimer-$startTimer),
                ]);
                $this->dispatcher->dispatch($event, $event->getSubject());

                return $returnCode;
            }

            $returnCode = parent::doRunCommand($command, $input, $output);
            $endTimer = microtime(true);
        } catch (\Exception $e) {
            $this->logger->error($e->getMessage());
            throw $e;
        }

        $this->logger->debug("Application Command {command} completed in {runtime} seconds.", [
          'command' => $command->getName(),
          'runtime' => ($endTimer-$startTimer),
        ]);

        return $returnCode;
    }
}
