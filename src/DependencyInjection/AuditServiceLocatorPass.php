<?php

namespace Drutiny\DependencyInjection;

use Drutiny\Attribute\UseService;
use Drutiny\Audit\AuditClassFinder;
use Drutiny\AuditFactory;
use Drutiny\Target\TargetInterface;
use ReflectionClass;
use ReflectionNamedType;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Give AuditFactory a locator of only the services audits depend on.
 *
 * Audits are discovered from extension directories rather than registered as
 * services, so their constructor types and #[UseService] IDs (including those
 * declared on parent classes) are collected here at compile time.
 */
class AuditServiceLocatorPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $services = [];
        $add = function (string $id) use (&$services): void {
            // Missing services keep failing when an audit needs them, not at compile time.
            $services[$id] = new Reference($id, ContainerInterface::IGNORE_ON_INVALID_REFERENCE);
        };

        foreach (array_unique(AuditClassFinder::find($container->getParameter('extension.dirs'))) as $class) {
            $reflection = new ReflectionClass($class);
            foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
                $type = $parameter->getType();
                if ($type instanceof ReflectionNamedType && !$type->isBuiltin() && $type->getName() !== TargetInterface::class) {
                    $add($type->getName());
                }
            }
            do {
                foreach ($reflection->getAttributes(UseService::class) as $attribute) {
                    $add($attribute->newInstance()->id);
                }
            } while ($reflection = $reflection->getParentClass());
        }

        ksort($services);
        $container->findDefinition(AuditFactory::class)->setArgument('$container', new ServiceLocatorArgument($services));
    }
}
