<?php

namespace Drutiny\DependencyInjection;

use Drutiny\Attribute\CompilerPass;
use Drutiny\PluginFactory;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

#[CompilerPass(priority: -900)]
class PluginLocatorPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $services = [];
        foreach ($container->getParameter('plugin.registry') as $id) {
            $services[$id] = new Reference($id);
        }
        $container->findDefinition(PluginFactory::class)->setArgument('$container', new ServiceLocatorArgument($services));
    }
}
