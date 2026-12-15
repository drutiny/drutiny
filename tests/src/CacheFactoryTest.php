<?php

namespace DrutinyTests;

use Drutiny\Attribute\Name;
use Drutiny\CacheFactory;
use Drutiny\DependencyInjection\RegistryLocatorPass;
use Drutiny\Settings;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

#[Name('named')]
class NamedTestCache extends FilesystemAdapter
{
}

class CacheFactoryTest extends TestCase
{
    public function testLocatorPreservesRegistryIdsAndLoadsCachesLazily(): void
    {
        $container = new ContainerBuilder();
        $container->register('first.cache', FilesystemAdapter::class)
            ->setSynthetic(true)->setPublic(true)->addTag('cache', ['cache' => 'different-index']);
        $container->register('second.cache', NamedTestCache::class)
            ->setSynthetic(true)->setPublic(true)->addTag('cache');
        $container->register(Settings::class)->setSynthetic(true)->setPublic(true);
        $container->register(CacheFactory::class)->setAutowired(true)->setPublic(true);
        $container->addCompilerPass(new RegistryLocatorPass('cache', 'cache.registry', CacheFactory::class));
        $container->compile();

        $registry = $container->getParameter('cache.registry');
        $this->assertSame([0 => 'first.cache', 'named' => 'second.cache'], $registry);
        $settings = new Settings(new Container(new ParameterBag(['cache.registry' => $registry])));
        $container->set(Settings::class, $settings);
        $factory = $container->get(CacheFactory::class);
        $this->assertFalse($container->initialized('first.cache'));
        $this->assertFalse($container->initialized('second.cache'));

        $first = $this->createMock(FilesystemAdapter::class);
        $second = $this->createMock(NamedTestCache::class);
        $first->expects($this->once())->method('clear')->willReturn(true);
        $second->expects($this->once())->method('clear')->willReturn(true);
        $container->set('first.cache', $first);
        $container->set('second.cache', $second);

        $this->assertSame($first, $factory->get('first.cache'));
        $this->assertSame(['first.cache' => $first, 'second.cache' => $second], $factory->all());
        $factory->clearAll();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('No such caching service: missing. Available: first.cache, second.cache');
        $factory->get('missing');
    }
}
