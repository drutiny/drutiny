<?php

namespace Drutiny\DependencyInjection;

use Drutiny\Attribute\KeyableAttributeInterface;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

class RegistryLocatorPass extends TagCollectionPass
{
    public function __construct(
        string $tag,
        string $parameter,
        private string|array $consumer,
        string $keyableInterface = KeyableAttributeInterface::class,
    ) {
        parent::__construct($tag, $parameter, $keyableInterface);
    }

    public function process(ContainerBuilder $container): void
    {
        parent::process($container);

        $services = [];
        foreach ($container->getParameter($this->parameter) as $id) {
            $services[$id] = new Reference($id);
        }
        foreach ((array) $this->consumer as $consumer) {
            $container->findDefinition($consumer)->setArgument('$container', new ServiceLocatorArgument($services));
        }
    }
}
