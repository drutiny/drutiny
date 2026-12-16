<?php

namespace DrutinyTests;

use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\GenericEvent;

class ConsoleApplicationWiringTest extends KernelTestCase
{
    #[DataProvider('verbosityLevels')]
    public function testCommandVerbosityControlsLogLevel(int $verbosity, Level $level): void
    {
        $this->output->setVerbosity($verbosity);
        $code = $this->application->run(new ArrayInput(['command' => 'status']), $this->output);

        $this->assertSame(Command::SUCCESS, $code);
        $this->assertSame($level, $this->container->get('logger.logfile')->getLevel());
    }

    public static function verbosityLevels(): iterable
    {
        yield 'normal' => [OutputInterface::VERBOSITY_NORMAL, Level::Warning];
        yield 'verbose' => [OutputInterface::VERBOSITY_VERBOSE, Level::Notice];
        yield 'very verbose' => [OutputInterface::VERBOSITY_VERY_VERBOSE, Level::Info];
        yield 'debug' => [OutputInterface::VERBOSITY_DEBUG, Level::Debug];
    }

    public function testLifecycleEventsRetainCommandAndExitCode(): void
    {
        $dispatcher = $this->container->get(EventDispatcher::class);
        $events = [];
        $dispatcher->addListener('application.run', function (GenericEvent $event) use (&$events): void {
            $events['run'] = $event;
        });
        $dispatcher->addListener('command.exit', function (GenericEvent $event) use (&$events): void {
            $events['exit'] = $event;
        });
        $dispatcher->addListener(ConsoleEvents::COMMAND, function (ConsoleCommandEvent $event) use (&$events): void {
            $events['command'] = $event;
        });

        $this->assertSame(Command::SUCCESS, $this->application->run(new ArrayInput(['command' => 'status']), $this->output));
        $this->assertSame($this->application->getName(), $events['run']->getArgument('name'));
        $this->assertSame('status', $events['exit']->getArgument('command')->getName());
        $this->assertSame(Command::SUCCESS, $events['exit']->getArgument('exitCode'));
        $this->assertSame($this->output, $events['command']->getOutput());
    }

    public function testCommandExceptionsAreLoggedAndRethrown(): void
    {
        $logger = $this->container->get(Logger::class);
        $handler = new TestHandler();
        $logger->pushHandler($handler);
        $command = new Command('test:failure');
        $command->setCode(static function (): int {
            throw new RuntimeException('Expected command failure');
        });
        $this->application->addCommand($command);
        $this->application->setCatchExceptions(false);

        try {
            $this->application->run(new ArrayInput(['command' => 'test:failure']), $this->output);
            $this->fail('The command exception was not rethrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Expected command failure', $exception->getMessage());
            $this->assertTrue($handler->hasErrorRecords());
            $this->assertSame('Expected command failure', $handler->getRecords()[0]->message);
        } finally {
            $logger->popHandler();
        }
    }

    public function testPhpLoggerUsesCurrentHandlersForEachCommand(): void
    {
        $logger = $this->container->get(Logger::class);
        $earlier = $this->container->get('logger.php');
        $handler = new TestHandler();
        $logger->pushHandler($handler);

        try {
            $current = $this->container->get('logger.php');
            $earlier->warning('Earlier handler configuration');
            $this->assertFalse($handler->hasWarningRecords());
            $current->warning('Current handler configuration');
            $this->assertSame('php', $handler->getRecords()[0]->channel);
            $this->assertSame('Current handler configuration', $handler->getRecords()[0]->message);
        } finally {
            $logger->popHandler();
        }
    }
}
