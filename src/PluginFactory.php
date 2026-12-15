<?php

namespace Drutiny;

use Drutiny\Plugin\PluginInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\FrozenParameterBag;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

class PluginFactory
{
    protected ParameterBagInterface $plugins;
    public function __construct(protected ContainerInterface $container, Settings $settings)
    {
        $this->plugins = new FrozenParameterBag($settings->get('plugin.registry'));
    }

    /**
     * Get a plugin by its name.
     */
    public function get(string $name):Plugin
    {
        return $this->getEntry($name);
    }

    public function getEntry(string $name): PluginInterface
    {
        return $this->container->get($this->plugins->get($name));
    }

    public function has(string $name): bool
    {
        return $this->plugins->has($name);
    }

    /** @return iterable<string, PluginInterface> */
    public function all(): iterable
    {
        foreach ($this->plugins->all() as $name => $id) {
            yield $name => $this->container->get($id);
        }
    }
}
