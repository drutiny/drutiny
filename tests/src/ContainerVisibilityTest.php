<?php

namespace DrutinyTests;

use Drutiny\Console\Application;
use Drutiny\PolicyFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;

class ContainerVisibilityTest extends TestCase
{
    public function testOnlyEntryPointsArePublicAndTheContainerIsNotAutowirable(): void
    {
        $container = (new Kernel('phpunit', 'x.y.z-dev', exposeServices: false))->getContainer();

        $this->assertInstanceOf(Application::class, $container->get(Application::class));
        $this->assertInstanceOf(EventDispatcherInterface::class, $container->get('event_dispatcher'));
        foreach ([PolicyFactory::class, ContainerInterface::class, \Symfony\Component\DependencyInjection\ContainerInterface::class] as $id) {
            try {
                $container->get($id);
                $this->fail("$id must not be fetchable from the container.");
            } catch (ServiceNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testCommandsAndReportsRunWithPrivateServices(): void
    {
        $application = (new Kernel('phpunit', 'x.y.z-dev', exposeServices: false))->getApplication();
        $application->setAutoExit(false);
        $reportDir = sys_get_temp_dir() . '/drutiny-visibility-' . mt_rand(1000, 9999);
        (new Filesystem())->mkdir($reportDir);

        try {
            $output = new BufferedOutput();
            $code = $application->run(new ArrayInput(['command' => 'policy:audit', 'policy' => 'Test:Pass', 'target' => 'none:none']), $output);
            $this->assertSame(0, $code, $output->fetch());

            // HTML rendering uses the Twig runtime loader, which no longer has the container.
            $code = $application->run(new ArrayInput([
                'command' => 'profile:run',
                'profile' => 'test',
                'target' => 'none:none',
                '--format' => ['html'],
                '--report-dir' => $reportDir,
            ]), $output);
            $this->assertSame(0, $code, $output->fetch());
            $this->assertNotEmpty(glob("$reportDir/*.html"));
        } finally {
            (new Filesystem())->remove($reportDir);
        }
    }
}
