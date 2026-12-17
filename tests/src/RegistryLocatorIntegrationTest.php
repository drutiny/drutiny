<?php

namespace DrutinyTests;

use Drutiny\DomainSource;
use Drutiny\Pantheon\PantheonTarget;
use Drutiny\PolicyFactory;
use Drutiny\ProfileFactory;
use Drutiny\Profile\FormatDefinition;
use Drutiny\Report\Format\JSON;
use Drutiny\Report\FormatFactory;
use Drutiny\Report\Store\FilesystemStore;
use Drutiny\Report\Store\TerminalStore;
use Drutiny\Report\StoreFactory;
use Drutiny\Target\TargetFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Symfony\Component\DependencyInjection\ServiceLocator;

class RegistryLocatorIntegrationTest extends KernelTestCase
{
    public function testDomainSourcesPreserveRegistryNamesAndResolveDomains(): void
    {
        $registry = $this->container->getParameter('domain_list.registry');
        $sources = $this->container->get(DomainSource::class);
        $all = iterator_to_array($sources->getAll());
        $this->assertSame(array_keys($registry), array_keys($all));
        $this->assertSame($this->container->get($registry['yaml']), $all['yaml']);

        $file = $this->testTmpDir . '/domains.yml';
        file_put_contents($file, "domains:\n  - example.com\n");
        $target = $this->container->get(TargetFactory::class)->mock('none');
        $this->assertSame(['example.com'], $sources->getDomains($target, 'yaml', ['filepath' => $file]));
    }

    public function testReportFormatsRemainNonShared(): void
    {
        $factory = $this->container->get(FormatFactory::class);
        $first = $factory->create('json', new FormatDefinition('first'));
        $second = $factory->create('json', new FormatDefinition('second'));

        $this->assertInstanceOf(JSON::class, $first);
        $this->assertInstanceOf(JSON::class, $second);
        $this->assertNotSame($first, $second);
    }

    public function testStoresAndTargetsRetainTheirRegistryLookups(): void
    {
        $stores = $this->container->get(StoreFactory::class);
        $this->assertInstanceOf(TerminalStore::class, $stores->get('terminal'));
        $this->assertInstanceOf(FilesystemStore::class, $stores->get('fs'));
        $storeRegistry = $this->container->getParameter('store.registry');
        $this->assertSame($this->container->get($storeRegistry['terminal']), $stores->get('terminal'));

        $targets = $this->container->get(TargetFactory::class);
        $targetRegistry = $this->container->getParameter('target.registry');
        $this->assertSame($this->container->getParameter('target.registry.classes'), $targets->getTypes());
        $this->assertSame($this->container->get($targetRegistry['none']), $targets->mock('none'));
        $this->assertSame('none:none', $targets->create('none:none')->getTargetName());
    }

    public function testTargetTypesResolveClassesOfServicesWithNonClassIds(): void
    {
        $targets = $this->container->get(TargetFactory::class);
        $this->assertSame('target.pantheon', $this->container->getParameter('target.registry')['pantheon']);
        $this->assertSame(PantheonTarget::class, $targets->getTypes()['pantheon']);

        $this->assertTrue($targets->typeOf($targets->mock('pantheon'), 'pantheon'));
        $this->assertFalse($targets->typeOf($targets->mock('none'), 'pantheon'));
        $this->assertTrue($targets->typeOf($targets->mock('none'), 'none'));
    }

    #[DataProvider('sourceFactories')]
    public function testPolicyAndProfileSourcesResolveThroughTheirLocators(string $factoryId, string $registry): void
    {
        $sourceRegistry = $this->container->getParameter($registry);
        $factory = $this->container->get($factoryId);

        $this->assertSame($this->container->get($sourceRegistry['localfs']), $factory->getSource('localfs'));

        $locator = (new ReflectionProperty($factory, 'container'))->getValue($factory);
        $this->assertInstanceOf(ServiceLocator::class, $locator);
        $this->assertEqualsCanonicalizing(array_values($sourceRegistry), array_keys($locator->getProvidedServices()));
    }

    public function testFactoryServiceIdsShareTheClassInstance(): void
    {
        $this->assertSame($this->container->get(PolicyFactory::class), $this->container->get('policy.factory'));
        $this->assertSame($this->container->get(ProfileFactory::class), $this->container->get('profile.factory'));
    }

    public static function sourceFactories(): iterable
    {
        yield 'policy factory' => ['policy.factory', 'policy.source.registry'];
        yield 'policy factory class' => [PolicyFactory::class, 'policy.source.registry'];
        yield 'profile factory' => ['profile.factory', 'profile.source.registry'];
        yield 'profile factory class' => [ProfileFactory::class, 'profile.source.registry'];
    }

    #[DataProvider('unknownRegistryNames')]
    public function testUnknownNamesKeepTheirExistingErrors(string $registry, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        match ($registry) {
            'domain' => $this->container->get(DomainSource::class)->getDomains(
                $this->container->get(TargetFactory::class)->mock('none'),
                'missing'
            ),
            'format' => $this->container->get(FormatFactory::class)->create('missing', new FormatDefinition('missing')),
            'store' => $this->container->get(StoreFactory::class)->get('missing'),
            'target' => $this->container->get(TargetFactory::class)->create('missing:value'),
        };
    }

    public static function unknownRegistryNames(): iterable
    {
        yield 'domain' => ['domain', 'No such DomainList source exists: missing.'];
        yield 'format' => ['format', "Reporting format 'missing' is not supported."];
        yield 'store' => ['store', "'missing' is not a valid storage name."];
        yield 'target' => ['target', 'missing is not a valid target tag.'];
    }
}
