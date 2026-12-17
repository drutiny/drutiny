<?php

namespace DrutinyTests;

use Drutiny\Attribute\UseService;
use Drutiny\Audit;
use Drutiny\Attribute\DataProvider as DataProviderAttribute;
use Drutiny\Audit\AbstractAnalysis;
use Drutiny\Audit\AbstractComparison;
use Drutiny\Audit\RuntimeAnalysis;
use Drutiny\Audit\AuditValidationException;
use Drutiny\Audit\Exception\ServiceNotInjectedException;
use Drutiny\Audit\Drupal\ModuleUpdateAnalysis;
use Drutiny\AuditFactory;
use Drutiny\Cloudflare\Audit\ApiEnabledAudit;
use Drutiny\Cloudflare\Audit\ApiEnabledAuditTrait;
use Drutiny\Cloudflare\Client as CloudflareClient;
use Drutiny\Http\Audit\Http;
use Drutiny\Http\Audit\HttpTrait;
use Drutiny\Http\Client;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Report\FormatFactory;
use Drutiny\PolicyFactory;
use Drutiny\Settings;
use Drutiny\Target\TargetFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionProperty;
use Symfony\Component\Finder\Finder;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ServiceLocator;

class ComparisonAuditFixture extends AbstractComparison
{
    public function audit(Sandbox $sandbox)
    {
        return $this->compare($this->getParameter('reading'), $this->getParameter('value'), $sandbox);
    }

    public function check(mixed $reading, mixed $value, string $comp_type): mixed
    {
        $this->setParameter('comp_type', $comp_type);
        return $this->compare($reading, $value, new Sandbox($this));
    }
}

class HttpAuditFixture extends Http
{
    public function audit(Sandbox $sandbox)
    {
        return true;
    }
}

class HttpTraitWithoutServiceFixture extends Audit
{
    use HttpTrait;

    public function audit(Sandbox $sandbox)
    {
        return $this->getHttpClientFactory();
    }
}

class CloudflareTraitWithoutServiceFixture extends Audit
{
    use ApiEnabledAuditTrait;

    public function audit(Sandbox $sandbox)
    {
        return $this->api();
    }
}

class CloudflareAuditFixture extends ApiEnabledAudit
{
    public function audit(Sandbox $sandbox)
    {
        return true;
    }
}

#[UseService(id: 'missing.audit.service', method: 'setMissing')]
class MissingServiceAuditFixture extends Audit
{
    public function audit(Sandbox $sandbox)
    {
        return true;
    }

    public function setMissing(object $service): void
    {
    }
}

class DataProviderAuditFixture extends AbstractAnalysis
{
    #[DataProviderAttribute]
    protected function provide(PolicyFactory $policyFactory): void
    {
        $this->set('policy_factory', $policyFactory);
    }
}

class UnavailableDataProviderAuditFixture extends AbstractAnalysis
{
    #[DataProviderAttribute]
    protected function provide(UnregisteredTargetServiceDependency $dependency): void
    {
    }
}

class LegacyContainerAuditFixture extends Audit
{
    public function audit(Sandbox $sandbox)
    {
        return $this->container->get('http.client');
    }
}

class WithPolicyAuditFixture extends Audit
{
    public function audit(Sandbox $sandbox)
    {
        return $this->withPolicy('Test:Pass')->state->isSuccessful();
    }
}

#[UseService(id: Settings::class, method: 'setSettings')]
class UseServiceFixture
{
    public ?Settings $settings = null;

    public function setSettings(Settings $settings): void
    {
        $this->settings = $settings;
    }
}

class AuditServiceAccessTest extends KernelTestCase
{
    public function testAuditFactoryOnlyReachesServicesAuditsDeclare(): void
    {
        $factory = $this->container->get(AuditFactory::class);
        $locator = (new ReflectionProperty($factory, 'container'))->getValue($factory);
        $services = array_keys($locator->getProvidedServices());

        // Constructor types of Audit and #[UseService] IDs declared by discovered audits.
        foreach ([\Psr\Log\LoggerInterface::class, \Drutiny\Audit\SyntaxProcessor::class, 'http.client', 'policy.factory', 'cloudflare.api'] as $id) {
            $this->assertContains($id, $services);
        }
        $this->assertNotContains(FormatFactory::class, $services);
        $this->assertNotContains(\Symfony\Component\DependencyInjection\ContainerInterface::class, $services);
        $this->assertNotContains(\Psr\Container\ContainerInterface::class, $services);
    }

    public function testAuditsReadingTheRemovedContainerGetMigrationSteps(): void
    {
        $audit = $this->container->get(AuditFactory::class)->mock(LegacyContainerAuditFixture::class);

        try {
            $audit->audit(new Sandbox($audit));
            $this->fail('Reading $this->container must fail.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString(
                LegacyContainerAuditFixture::class . ' reads $this->container, which was removed from ' . Audit::class . ' in drutiny/drutiny 4.0.',
                $e->getMessage()
            );
            $this->assertStringContainsString('#[UseService(', $e->getMessage());
        }
    }

    public function testAuditsRequiringUnavailableServicesExplainTheFix(): void
    {
        $this->expectException(AuditValidationException::class);
        $this->expectExceptionMessage(MissingServiceAuditFixture::class . " requires the 'missing.audit.service' service, which is not available to audits.");
        $this->container->get(AuditFactory::class)->mock(MissingServiceAuditFixture::class);
    }

    public function testDataProvidersReceiveServicesFromTheAuditLocator(): void
    {
        $audit = $this->container->get(AuditFactory::class)->mock(DataProviderAuditFixture::class);
        $data = $audit->getGatheredData([], new Sandbox($audit));

        $this->assertSame($this->container->get(PolicyFactory::class), $data->get('policy_factory'));

        $factory = $this->container->get(AuditFactory::class);
        $locator = (new ReflectionProperty($factory, 'container'))->getValue($factory);
        $this->assertNotContains(\Psr\Container\ContainerInterface::class, array_keys($locator->getProvidedServices()));
    }

    public function testDataProvidersRequiringUnavailableServicesExplainTheFix(): void
    {
        $audit = $this->container->get(AuditFactory::class)->mock(UnavailableDataProviderAuditFixture::class);

        $this->expectException(AuditValidationException::class);
        $this->expectExceptionMessage(
            UnavailableDataProviderAuditFixture::class . "::provide() requires '"
            . UnregisteredTargetServiceDependency::class . "', which is not available to audits."
        );
        $audit->getGatheredData([], new Sandbox($audit));
    }

    public function testRuntimeAnalysisOnlyLoadsServicesTaggedForTheRuntime(): void
    {
        $kernel = new Kernel('phpunit', 'test-dev');
        $kernel->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                $container->findDefinition(Settings::class)->addTag('audit.runtime');
            }
        }, PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
        $container = $kernel->getContainer();
        $factory = $container->get(AuditFactory::class);

        $audit = $factory->mock(RuntimeAnalysis::class);
        $data = $audit->getGatheredData(['services' => ['settings' => Settings::class]], new Sandbox($audit));
        $this->assertSame($container->get(Settings::class), $data->get('settings'));

        $audit = $factory->mock(RuntimeAnalysis::class);
        $this->expectException(AuditValidationException::class);
        $this->expectExceptionMessage("Service 'policy.factory' cannot be loaded into the policy runtime. Tag the service with 'audit.runtime' to allow policies to load it.");
        $audit->getGatheredData(['services' => ['factory' => 'policy.factory']], new Sandbox($audit));
    }

    #[DataProvider('comparisons')]
    public function testDeprecatedComparisonsEvaluateWithTheSyntaxProcessor(mixed $reading, mixed $value, string $type, bool $expected): void
    {
        $audit = $this->container->get(AuditFactory::class)->mock(ComparisonAuditFixture::class);
        $this->assertSame($expected, (bool) $audit->check($reading, $value, $type));
    }

    public static function comparisons(): iterable
    {
        yield 'lt' => [1, 2, 'lt', true];
        yield 'gte' => [1, 2, 'gte', false];
        yield 'identical' => ['1', 1, 'identical', false];
        yield 'equal' => ['1', 1, 'equal', true];
        yield 'matches' => ['abc', '/b/', '~', true];
    }

    public function testHttpAuditsReceiveTheirClientFactory(): void
    {
        $factory = $this->container->get(AuditFactory::class);
        foreach ([HttpAuditFixture::class, ModuleUpdateAnalysis::class] as $class) {
            $audit = $factory->mock($class);
            $client = (new ReflectionProperty($audit, 'httpClientFactory'))->getValue($audit);
            $this->assertInstanceOf(Client::class, $client, $class);
        }
    }

    public function testCloudflareAuditsReceiveALazyApiClient(): void
    {
        $audit = $this->container->get(AuditFactory::class)->mock(CloudflareAuditFixture::class);
        $client = (new ReflectionProperty($audit, 'cloudflareApi'))->getValue($audit);

        $this->assertInstanceOf(CloudflareClient::class, $client);
        // The plugin may not be set up, so the client must not be built until used.
        $this->assertTrue((new ReflectionClass($client))->isUninitializedLazyObject($client));
    }

    public function testCloudflareTraitUsersDeclareTheApiService(): void
    {
        $factory = $this->container->get(AuditFactory::class);
        $files = (new Finder())->in(dirname(__DIR__, 2) . '/packages/cloudflare/src/Audit')->name('*.php')->contains('use ApiEnabledAuditTrait;');
        $this->assertNotEmpty(iterator_to_array($files));
        foreach ($files as $file) {
            $class = 'Drutiny\\Cloudflare\\Audit\\' . $file->getBasename('.php');
            $reflection = new ReflectionClass($class);
            $services = array_map(fn ($attribute) => $attribute->newInstance(), $reflection->getAttributes(UseService::class));
            $this->assertContainsEquals(new UseService('cloudflare.api', 'setCloudflareApi'), $services, $class);

            if (!$reflection->isAbstract()) {
                $audit = $factory->mock($class);
                $this->assertInstanceOf(CloudflareClient::class, (new ReflectionProperty($audit, 'cloudflareApi'))->getValue($audit), $class);
                $this->assertSame('true', $audit->getDefinition()->getParameter('expression')->default, $class);
            }
        }
    }

    #[DataProvider('traitsWithoutServices')]
    public function testTraitsRequireUseServiceOnTheClass(string $class, string $attribute): void
    {
        $audit = $this->container->get(AuditFactory::class)->mock($class);

        $this->expectException(ServiceNotInjectedException::class);
        $this->expectExceptionMessage("Add $attribute to $class.");
        $audit->audit(new Sandbox($audit));
    }

    public static function traitsWithoutServices(): iterable
    {
        yield 'http' => [HttpTraitWithoutServiceFixture::class, "#[UseService(id: 'http.client', method: 'setHttpClientFactory')]"];
        yield 'cloudflare' => [CloudflareTraitWithoutServiceFixture::class, "#[UseService(id: 'cloudflare.api', method: 'setCloudflareApi')]"];
    }

    public function testWithPolicyRequiresInjectedFactories(): void
    {
        $audit = (new ReflectionClass(WithPolicyAuditFixture::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(Audit::class, 'logger'))->setValue($audit, new \Psr\Log\NullLogger());

        $this->expectException(ServiceNotInjectedException::class);
        $this->expectExceptionMessage("#[UseService(id: 'policy.factory', method: 'setPolicyFactory')]");
        $audit->withPolicy('Test:Pass');
    }

    public function testWithPolicyAuditsTheNamedPolicyAgainstTheCurrentTarget(): void
    {
        $target = $this->container->get(TargetFactory::class)->create('none:none');
        $audit = $this->container->get(AuditFactory::class)->mock(WithPolicyAuditFixture::class, $target);

        $this->assertTrue($audit->audit(new Sandbox($audit)));
    }

    public function testUseServiceDecoratorsOnlyReceiveTheirService(): void
    {
        $kernel = new Kernel('phpunit', 'test-dev');
        $kernel->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                $container->register('use_service.fixture', UseServiceFixture::class)->setPublic(true);
            }
        }, PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
        $container = $kernel->getContainer();

        $fixture = $container->get('use_service.fixture');
        $this->assertSame($container->get(Settings::class), $fixture->settings);

        $locator = $container->getDefinition('use_service.fixture.setSettings.' . Settings::class . '.decorator')->getArgument(1);
        if ($locator instanceof \Symfony\Component\DependencyInjection\Reference) {
            $locator = $container->getDefinition((string) $locator);
        }
        $this->assertSame(ServiceLocator::class, $locator->getClass());
        $this->assertSame([Settings::class], array_keys($locator->getArgument(0)));
    }
}
