<?php

namespace Drutiny\DependencyInjection;

use Drutiny\Attribute\CompilerPass;
use Drutiny\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\DependencyInjection\AddConsoleCommandPass as SymfonyAddConsoleCommandPass;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Register "command" tagged services with the console application.
 *
 * Commands with a compile-time name (#[AsCommand] or a "command" tag
 * attribute) are loaded lazily through Symfony's ContainerCommandLoader.
 * Commands without one are still added eagerly.
 */
#[CompilerPass(priority: -100)]
class AddConsoleCommandPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        foreach ($container->findTaggedServiceIds('command', true) as $id => $tags) {
            $definition = $container->getDefinition($id);
            if (!$definition->hasTag('console.command')) {
                foreach ($tags as $attributes) {
                    $definition->addTag('console.command', $attributes);
                }
            }
        }

        (new SymfonyAddConsoleCommandPass())->process($container);

        // LazyCommand assumes commands are enabled. Defer to isEnabled() when a
        // command overrides it so disabled commands stay unregistered.
        foreach (array_keys($container->findTaggedServiceIds('console.command')) as $id) {
            $lazyId = '.'.$id.'.lazy';
            $class = $container->getParameterBag()->resolveValue($container->getDefinition($id)->getClass());
            if ($container->hasDefinition($lazyId) && (new \ReflectionMethod($class, 'isEnabled'))->getDeclaringClass()->name !== Command::class) {
                $container->getDefinition($lazyId)->setArgument(5, null);
            }
        }

        $application = $container->getDefinition(Application::class);
        $application->addMethodCall('setCommandLoader', [new Reference('console.command_loader')]);
        foreach ($container->getParameter('console.command.ids') as $id) {
            $application->addMethodCall('addCommand', [new Reference($id)]);
        }
    }
}
