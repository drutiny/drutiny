<?php

namespace DrutinyTests;

use Drutiny\Attribute\UseService;
use Drutiny\Audit;
use Drutiny\Audit\AbstractComparison;
use Drutiny\Audit\Drupal\ModuleUpdateAnalysis;
use Drutiny\AuditFactory;
use Drutiny\Http\Audit\Http;
use Drutiny\Http\Client;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Settings;
use Drutiny\Target\TargetFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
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

class WithPolicyAuditFixture extends Audit
{
    public function audit(Sandbox $sandbox)
    {
        return $this->withPolicy('Test:Pass')->isSuccessful();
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
        $this->assertSame(ServiceLocator::class, $locator->getClass());
        $this->assertSame([Settings::class], array_keys($locator->getArgument(0)));
    }
}
