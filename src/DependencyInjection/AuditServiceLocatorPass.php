<?php

namespace Drutiny\DependencyInjection;

use Drutiny\Attribute\DataProvider;
use Drutiny\Attribute\UseService;
use Drutiny\Audit\AuditClassFinder;
use Drutiny\AuditFactory;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Target\TargetInterface;
use ReflectionClass;
use ReflectionNamedType;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Give AuditFactory a locator of only the services audits depend on.
 *
 * Audits are discovered from extension directories rather than registered as
 * services, so their constructor types, #[DataProvider] argument types and
 * #[UseService] IDs (including those declared on parent classes) are collected
 * here at compile time. The locator is also available to audits as the
 * "audit.service_locator" service.
 */
class AuditServiceLocatorPass implements CompilerPassInterface
{
    public const SERVICE_ID = 'audit.service_locator';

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
            foreach (self::getDataProviderMethods($reflection) as $method) {
                foreach ($method->getParameters() as $parameter) {
                    $type = $parameter->getType();
                    if ($type instanceof ReflectionNamedType && !$type->isBuiltin() && $type->getName() !== Sandbox::class) {
                        $add($type->getName());
                    }
                }
            }
            do {
                foreach ($reflection->getAttributes(UseService::class) as $attribute) {
                    $add($attribute->newInstance()->id);
                }
            } while ($reflection = $reflection->getParentClass());
        }

        ksort($services);
        $locator = ServiceLocatorTagPass::register($container, $services);
        $container->setAlias(self::SERVICE_ID, (string) $locator);
        $container->findDefinition(AuditFactory::class)->setArgument('$container', new Reference(self::SERVICE_ID));
    }

    /**
     * Methods AbstractAnalysis invokes with injected arguments: #[DataProvider]
     * methods, or gather() when there are none.
     *
     * @return \ReflectionMethod[]
     */
    private static function getDataProviderMethods(ReflectionClass $reflection): array
    {
        $methods = array_filter($reflection->getMethods(), fn ($method) => !empty($method->getAttributes(DataProvider::class)));
        if (empty($methods) && $reflection->hasMethod('gather')) {
            $methods = [$reflection->getMethod('gather')];
        }
        return $methods;
    }
}
