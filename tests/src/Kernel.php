<?php

namespace DrutinyTests;

use Drutiny\Kernel as DrutinyKernel;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class Kernel extends DrutinyKernel
{
    /**
     * @param bool $exposeServices
     *   Make all services public so tests can fetch them by ID. Disable to
     *   test the production container, where services are private.
     */
    public function __construct(string $environment, string $version, bool $exposeServices = true)
    {
        parent::__construct($environment, $version);
        if ($exposeServices) {
            $this->addCompilerPass(new class implements CompilerPassInterface {
                public function process(ContainerBuilder $container): void
                {
                    foreach ($container->getDefinitions() as $definition) {
                        $definition->setPublic(true);
                    }
                    foreach ($container->getAliases() as $alias) {
                        $alias->setPublic(true);
                    }
                }
            }, PassConfig::TYPE_BEFORE_REMOVING);
        }
    }

    protected function getWorkingDirectory(): string
    {
        return dirname(__DIR__);
    }

    protected function writePhpContainer(): void
    {
       // Do not write during phpunit testing.
    }
}
