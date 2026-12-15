<?php

namespace DrutinyTests;

use Drutiny\DomainSource;
use Drutiny\Profile\FormatDefinition;
use Drutiny\Report\Format\JSON;
use Drutiny\Report\FormatFactory;
use Drutiny\Report\Store\FilesystemStore;
use Drutiny\Report\Store\TerminalStore;
use Drutiny\Report\StoreFactory;
use Drutiny\Target\TargetFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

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
        $this->assertSame($targetRegistry, $targets->getTypes());
        $this->assertSame($this->container->get($targetRegistry['none']), $targets->mock('none'));
        $this->assertSame('none:none', $targets->create('none:none')->getTargetName());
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
