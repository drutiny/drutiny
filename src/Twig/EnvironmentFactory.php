<?php

namespace Drutiny\Twig;

use Twig\DeprecatedCallableInfo;
use Twig\Environment;
use Twig\Extension\ExtensionInterface;
use Twig\Loader\LoaderInterface;
use Twig\RuntimeLoader\RuntimeLoaderInterface;

/**
 * Builds the Twig environment from the Twig registry.
 *
 * Drutiny\DependencyInjection\TwigRegistryPass sets the extensions and
 * globals declared in twig.drutiny.yml files.
 */
class EnvironmentFactory
{
    /**
     * @param iterable<ExtensionInterface> $extensions
     * @param array<string, mixed> $globals
     */
    public function __construct(
        protected Registry $registry,
        protected RuntimeLoaderInterface $runtimeLoader,
        protected iterable $extensions = [],
        protected array $globals = [],
    ) {
    }

    public function create(LoaderInterface $loader, array $options = []): Environment
    {
        // Keep compiled templates apart from those compiled against other helper definitions.
        if (is_string($options['cache'] ?? null) && $options['cache'] !== '') {
            $options['cache'] = rtrim($options['cache'], '/') . '/' . $this->registry->getSignature();
        }
        $twig = new Environment($loader, $options);

        foreach ($this->extensions as $extension) {
            $twig->addExtension($extension);
        }

        foreach ($this->registry->getHelpers() as $helper) {
            $options = $helper->options;
            if (isset($options['deprecation_info']) && is_array($options['deprecation_info'])) {
                $options['deprecation_info'] = new DeprecatedCallableInfo(...$options['deprecation_info']);
            }
            $class = $helper->type->twigClass();
            $callable = new $class($helper->name, $helper->callable, $options);

            match ($helper->type) {
                HelperType::FILTER => $twig->addFilter($callable),
                HelperType::FUNCTION => $twig->addFunction($callable),
                HelperType::TEST => $twig->addTest($callable),
            };
        }

        $twig->addRuntimeLoader($this->runtimeLoader);

        foreach ($this->globals as $name => $value) {
            $twig->addGlobal($name, $value);
        }

        return $twig;
    }
}
