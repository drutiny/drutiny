<?php

namespace Drutiny\Mcp;

use Drutiny\DependencyInjection\TwigEvaluatorPass;
use Drutiny\Settings;
use Drutiny\Twig\HelperDefinition;
use Drutiny\Twig\HelperType;
use Drutiny\Twig\Registry;
use Twig\Environment;

/**
 * Describes the functions, filters, tests and variables available to policy
 * expressions and messages.
 *
 * Drutiny's Twig helpers come from Drutiny\Twig\Registry and expression
 * functions come from dependencies.drutiny.yml files, so this reference is
 * the same as what the twig service provides.
 */
class ExpressionReference
{
    public const DOCS = 'https://github.com/drutiny/drutiny/blob/main/docs/Develop/Policy/TwigExtensions.md';
    public const TWIG_DOCS = 'https://twig.symfony.com/doc/3.x/';

    public function __construct(
        protected Environment $twig,
        protected Settings $settings,
        protected Registry $registry,
    ) {
    }

    /**
     * @param string|null $origin Only include definitions from files in this
     *   directory, excluding its vendor directory. Used to document an
     *   extension's own definitions. Twig built-ins are omitted when set.
     */
    public function build(?string $origin = null): array
    {
        $included = fn (string $file) => $this->isFrom($file, $origin);

        $expressionFunctions = [];
        foreach ((new TwigEvaluatorPass())->getRegistryByDirectory($this->settings) as $dir => $namespaces) {
            if (!$included($dir . '/' . TwigEvaluatorPass::FILENAME)) {
                continue;
            }
            foreach ($namespaces as $namespace => $functions) {
                $expressionFunctions[$namespace] = [];
                foreach ($functions as $function => $meta) {
                    $signature = "$namespace.$function";
                    if (isset($meta['arguments'])) {
                        $signature .= '(' . implode(', ', array_map(fn ($a) => ltrim($a, '$'), $meta['arguments'])) . ')';
                    }
                    $expressionFunctions[$namespace][] = [
                        'signature' => $signature,
                        'return' => $meta['return'] ?? 'bool',
                        'description' => $meta['description'] ?? '',
                    ];
                }
            }
        }

        $reference = [
            'syntax' => 'Expressions (expression, failIf, variables, depends, ...) are Twig expressions without {{ }}. '
                . 'Messages (success, failure, warning, remediation) are Twig templates.',
            'variables' => [
                'target' => "The target. Read properties with target['php_version'] or target['drush.drupal-version']; "
                    . "use targetInfo to list them. Not available in expression function definitions.",
                'parameters and tokens' => 'Audit parameters and the tokens the audit sets are variables, e.g. variables you define in the variables parameter.',
                'namespaces' => 'Expression functions below are grouped by namespace, e.g. Drupal.moduleIsEnabled(\'views\'). '
                    . 'Functions without arguments are used like properties.',
            ],
            'expression_functions' => array_merge([], ...array_values($expressionFunctions)),
            'drutiny_filters' => $this->helpers(HelperType::FILTER, $included),
            'drutiny_functions' => $this->helpers(HelperType::FUNCTION, $included),
            'drutiny_tests' => $this->helpers(HelperType::TEST, $included),
            'twig_extensions' => $this->describe($this->registry->getExtensions(), 'service', $included),
            'twig_globals' => $this->describe($this->registry->getGlobals(), 'name', $included),
        ];

        if ($origin === null) {
            $reference['twig_builtins'] = [
                'filters' => $this->builtins(HelperType::FILTER, array_keys($this->twig->getFilters())),
                'functions' => $this->builtins(HelperType::FUNCTION, array_keys($this->twig->getFunctions())),
                'tests' => $this->builtins(HelperType::TEST, array_keys($this->twig->getTests())),
                'documentation' => self::TWIG_DOCS,
            ];
        }
        $reference['documentation'] = self::DOCS;
        return $reference;
    }

    protected function helpers(HelperType $type, callable $included): array
    {
        $helpers = [];
        foreach ($this->registry->getHelpers($type) as $helper) {
            if ($included($helper->origin)) {
                $helpers[] = $this->describeHelper($helper);
            }
        }
        return $helpers;
    }

    protected function describeHelper(HelperDefinition $helper): array
    {
        return array_filter([
            'name' => $helper->name,
            'signature' => $helper->signature,
            'description' => $helper->description,
            'details' => $helper->details,
            'examples' => $helper->examples,
            'deprecated' => $helper->deprecated,
        ], fn ($value) => $value !== null && $value !== []);
    }

    protected function describe(array $items, string $key, callable $included): array
    {
        $described = [];
        foreach ($items as $name => $item) {
            if ($included($item['origin'])) {
                $described[] = [$key => $name, 'description' => $item['description']];
            }
        }
        return $described;
    }

    protected function builtins(HelperType $type, array $registered): array
    {
        $drutiny = array_map(fn (HelperDefinition $h) => $h->name, $this->registry->getHelpers($type));
        $names = array_values(array_diff($registered, $drutiny));
        sort($names);
        return $names;
    }

    protected function isFrom(string $file, ?string $origin): bool
    {
        if ($origin === null) {
            return true;
        }
        $origin = rtrim(realpath($origin) ?: $origin, '/') . '/';
        $file = realpath($file) ?: $file;
        return str_starts_with($file, $origin) && !str_starts_with($file, $origin . 'vendor/');
    }
}
