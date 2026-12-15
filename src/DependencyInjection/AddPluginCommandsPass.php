<?php

namespace Drutiny\DependencyInjection;

use Drutiny\Attribute\Plugin;
use Drutiny\Console\Command\PluginCollectionActionCommand;
use Drutiny\Console\Command\PluginCollectionCommand;
use ReflectionClass;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Generate list/add/delete commands for each plugin collection.
 *
 * Commands are tagged with their name and description so that
 * AddConsoleCommandPass can register them lazily.
 */
class AddPluginCommandsPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        foreach ($container->getParameter('plugin.collections') as $id => $class_name) {
            $collectionName = (new ReflectionClass($class_name))->getAttributes(Plugin::class)[0]->newInstance()->name;

            foreach (PluginCollectionCommand::COMMANDS as $action => [$factory]) {
                $container->setDefinition("command.$action.$id", (new Definition(PluginCollectionActionCommand::class))
                    ->setFactory([PluginCollectionCommand::class, $factory])
                    ->setArgument('$pluginCollection', new Reference($id))
                    ->addTag('command', [
                        'command' => PluginCollectionCommand::getCommandName($action, $collectionName),
                        'description' => PluginCollectionCommand::getCommandDescription($action, $collectionName),
                    ]));
            }
        }
    }
}
