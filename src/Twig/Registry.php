<?php

namespace Drutiny\Twig;

/**
 * The Twig helpers, extensions and globals Drutiny registers.
 *
 * Built at compile time by Drutiny\DependencyInjection\TwigRegistryPass from
 * twig.drutiny.yml files and #[AsTwigFilter], #[AsTwigFunction] and
 * #[AsTwigTest] attributes. EnvironmentFactory uses it to build the Twig
 * environment and ExpressionReference uses it to document what's available.
 */
class Registry
{
    /**
     * @var HelperDefinition[]
     */
    protected array $helpers;

    /**
     * @param array $helpers Definitions from HelperDefinition::toArray().
     * @param array<string, array{description: string, origin: string}> $extensions Keyed by service ID.
     * @param array<string, array{description: string, origin: string}> $globals Keyed by variable name.
     */
    public function __construct(
        array $helpers = [],
        protected array $extensions = [],
        protected array $globals = [],
    ) {
        $this->helpers = array_map(HelperDefinition::restore(...), $helpers);
    }

    /**
     * @return HelperDefinition[]
     */
    public function getHelpers(?HelperType $type = null): array
    {
        if ($type === null) {
            return $this->helpers;
        }
        return array_values(array_filter($this->helpers, fn (HelperDefinition $h) => $h->type === $type));
    }

    public function getExtensions(): array
    {
        return $this->extensions;
    }

    public function getGlobals(): array
    {
        return $this->globals;
    }

    /**
     * A hash of how each helper is called.
     *
     * Compiled templates call helpers directly, so they must be recompiled
     * when a helper's callable or options change.
     */
    public function getSignature(): string
    {
        $calls = array_map(fn (HelperDefinition $h) => [$h->type->value, $h->name, $h->callable, $h->options], $this->helpers);
        return substr(hash('xxh128', serialize($calls)), 0, 16);
    }
}
