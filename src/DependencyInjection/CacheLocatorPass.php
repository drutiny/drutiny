<?php

namespace Drutiny\DependencyInjection;

use Drutiny\CacheFactory;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

class CacheLocatorPass extends TagCollectionPass
{
    public function __construct()
    {
        parent::__construct('cache', 'cache.registry');
    }

    public function process(ContainerBuilder $container): void
    {
        parent::process($container);

        $services = [];
        foreach ($container->getParameter('cache.registry') as $id) {
            $services[$id] = new Reference($id);
        }
        $container->findDefinition(CacheFactory::class)->setArgument('$container', new ServiceLocatorArgument($services));
    }
}
