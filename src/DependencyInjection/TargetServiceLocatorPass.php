<?php

namespace Drutiny\DependencyInjection;

use Drutiny\Target\Service\ServiceFactory;
use Drutiny\Target\Transport\TransportInterface;
use ReflectionNamedType;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Register target services and the dependencies ServiceFactory may resolve.
 *
 * Target services receive a runtime TransportInterface, so they are built by
 * ServiceFactory rather than the container. This pass gives the factory a
 * locator of only the types their constructors declare.
 */
class TargetServiceLocatorPass extends TagCollectionPass
{
    public function process(ContainerBuilder $container): void
    {
        parent::process($container);

        $services = [];
        foreach ($container->getParameter($this->parameter) as $id) {
            $class = $container->getParameterBag()->resolveValue($container->getDefinition($id)->getClass());
            $constructor = $container->getReflectionClass($class)?->getConstructor();
            foreach ($constructor?->getParameters() ?? [] as $parameter) {
                $type = $parameter->getType();
                if (!$type instanceof ReflectionNamedType || $type->isBuiltin() || $type->getName() === TransportInterface::class) {
                    continue;
                }
                // Missing services keep failing when the target service is requested, not at compile time.
                $services[$type->getName()] = new Reference($type->getName(), ContainerInterface::IGNORE_ON_INVALID_REFERENCE);
            }
        }
        $container->findDefinition(ServiceFactory::class)->setArgument('$container', new ServiceLocatorArgument($services));
    }
}
