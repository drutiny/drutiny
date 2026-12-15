<?php

namespace DrutinyTests;

use Drutiny\CacheFactory;
use Drutiny\Console\Command\SelfUpdateCommand;
use Drutiny\Console\UpdateManager;

class ModernCommandIntegrationTest extends KernelTestCase
{
    public function testApplicationRegistersSelfUpdateWithoutInitializingManager(): void
    {
        $this->assertFalse($this->container->initialized(UpdateManager::class));
        $this->assertInstanceOf(SelfUpdateCommand::class, $this->application->find('self-update'));
        $this->assertFalse($this->container->initialized(UpdateManager::class));
    }

    public function testCacheLocatorResolvesRegisteredServices(): void
    {
        $ids = array_values($this->container->getParameter('cache.registry'));
        $this->assertNotEmpty($ids);
        $factory = $this->container->get(CacheFactory::class);

        $this->assertSame($ids, array_keys($factory->all()));
        foreach ($ids as $id) {
            $this->assertSame($this->container->get($id), $factory->get($id));
        }
    }

    public function testUpdateManagerAutowiresExplicitServices(): void
    {
        $this->assertFalse($this->container->initialized(UpdateManager::class));
        $manager = $this->container->get(UpdateManager::class);

        $this->assertInstanceOf(UpdateManager::class, $manager);
        $this->assertInstanceOf(
            UpdateManager::class,
            UpdateManager::create($this->container, $this->container->get('plugingithub'))
        );
    }
}
