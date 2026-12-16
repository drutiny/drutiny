<?php

namespace DrutinyTests\Twig;

use Drutiny\Audit\TwigEvaluator;
use Drutiny\Mcp\ExpressionReference;
use Drutiny\Twig\EnvironmentFactory;
use Drutiny\Twig\HelperDefinition;
use Drutiny\Twig\HelperType;
use Drutiny\Twig\ReferenceMarkdown;
use Drutiny\Twig\Registry;
use DrutinyTests\KernelTestCase;
use InvalidArgumentException;
use Twig\Loader\ArrayLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

class TwigRegistryTest extends KernelTestCase
{
    public function testHelpersFromManifestsAndAttributes(): void
    {
        $twig = $this->container->get(TwigEvaluator::class);

        // tests/twig.drutiny.yml
        $this->assertSame('cba', $twig->execute("'abc'|fixture_reverse"));
        $this->assertSame('@literal', $twig->execute('fixture_global'));
        // A non-static #[AsTwigFunction] method, called on the service through the runtime loader.
        $this->assertSame('HI!!', $twig->execute("fixture_shout('hi', 2)"));
        // Core twig.drutiny.yml, including a non-static service method.
        $this->assertSame(6, $twig->execute('[1, 2, 3]|sum'));
        $this->assertTrue($twig->execute('{a: 1} is keyed'));
        $this->assertTrue($twig->execute("is_target(target, 'none')", ['target' => $this->loadMockTarget()]));
    }

    public function testReferenceDescribesRegisteredHelpers(): void
    {
        $reference = $this->container->get(ExpressionReference::class);

        $all = $reference->build();
        $functions = array_column($all['drutiny_functions'], null, 'name');
        $this->assertSame('fixture_shout(word, times = 1)', $functions['fixture_shout']['signature']);
        $this->assertSame('Shouts a word.', $functions['fixture_shout']['description']);
        $filters = array_column($all['drutiny_filters'], null, 'name');
        $this->assertSame('text|fixture_reverse', $filters['fixture_reverse']['signature']);
        $this->assertSame('Use `merge` instead.', $filters['array_merge']['deprecated']);

        $fixtures = $reference->build(dirname(__DIR__, 2));
        $this->assertSame(['fixture_reverse'], array_column($fixtures['drutiny_filters'], 'name'));
        $this->assertSame([], $fixtures['expression_functions']);
        $this->assertArrayNotHasKey('twig_builtins', $fixtures);
    }

    public function testCompiledTemplatesAreKeyedByHelperDefinitions(): void
    {
        $cacheFor = fn (string $callable) => (new EnvironmentFactory(
            new Registry([(new HelperDefinition(HelperType::FUNCTION, 'f', $callable, 'A function.', 'f()'))->toArray()]),
            new FactoryRuntimeLoader(),
        ))->create(new ArrayLoader(), ['cache' => '/tmp/twig/'])->getCache();

        $this->assertStringStartsWith('/tmp/twig/', $cacheFor('strtoupper'));
        $this->assertSame($cacheFor('strtoupper'), $cacheFor('strtoupper'));
        $this->assertNotSame($cacheFor('strtoupper'), $cacheFor('strtolower'));
    }

    public function testMarkdownRegionsAreReplaced(): void
    {
        $markdown = new ReferenceMarkdown();
        $doc = "Intro\n<!-- BEGIN GENERATED: twig-helpers -->\nstale\n<!-- END GENERATED: twig-helpers -->\nOutro\n";

        $updated = $markdown->update($doc, ['twig-helpers' => "## Filters\n\n```yaml\na: 1\n```"]);
        $this->assertStringNotContainsString('stale', $updated);
        $this->assertStringContainsString("## Filters\n\n```yaml\na: 1\n```\n\n<!-- END GENERATED: twig-helpers -->\nOutro", $updated);
        $this->assertSame($updated, $markdown->update($updated, ['twig-helpers' => "## Filters\n\n```yaml\na: 1\n```"]));

        $this->expectException(InvalidArgumentException::class);
        $markdown->update($doc, ['expression-functions' => '']);
    }
}
