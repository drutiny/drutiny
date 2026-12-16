<?php

namespace Drutiny\DependencyInjection;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Build the allow-list of services policies may load with RuntimeAnalysis.
 *
 * Services tagged "audit.runtime" are available by service ID through the
 * "audit.runtime_services" locator.
 */
class AuditRuntimeServicesPass implements CompilerPassInterface
{
    public const TAG = 'audit.runtime';
    public const SERVICE_ID = 'audit.runtime_services';

    public function process(ContainerBuilder $container): void
    {
        $services = [];
        foreach (array_keys($container->findTaggedServiceIds(self::TAG)) as $id) {
            $services[$id] = new Reference($id);
        }
        $container->setAlias(self::SERVICE_ID, (string) ServiceLocatorTagPass::register($container, $services));
    }
}
