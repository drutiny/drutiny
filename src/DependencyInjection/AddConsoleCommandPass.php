<?php

namespace Drutiny\DependencyInjection;

use Drutiny\Console\Application;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Reference;

class AddConsoleCommandPass implements CompilerPassInterface
{
    /**
     * You can modify the container here before it is dumped to PHP code.
     */
    public function process(ContainerBuilder $container): void
    {
        $definition = $container->getDefinition(Application::class);
        foreach ($container->findTaggedServiceIds('command', true) as $id => $events) {
            $definition->addMethodCall('addCommand', [
                new Reference($id)
            ]);

        }
    }
}
