<?php

namespace Drutiny\DependencyInjection;

use Drutiny\Attribute\TwigDoc;
use Drutiny\Twig\EnvironmentFactory;
use Drutiny\Twig\HelperDefinition;
use Drutiny\Twig\HelperType;
use Drutiny\Twig\Registry;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Yaml\Yaml;
use Twig\DeprecatedCallableInfo;
use Twig\Environment;

/**
 * Builds the Twig registry from twig.drutiny.yml files and Twig attributes.
 *
 * Each extension directory may have a twig.drutiny.yml file declaring Twig
 * filters, functions, tests, extensions and globals. Services tagged
 * "twig.helper" may also declare filters, functions and tests with Twig's
 * #[AsTwigFilter], #[AsTwigFunction] and #[AsTwigTest] attributes and
 * document them with #[TwigDoc]. Services tagged "twig.extension" are added
 * as extensions.
 *
 * A helper with the same name as an earlier one replaces it. twig.drutiny.yml
 * files are read from the lowest priority extension directory to the highest,
 * then attributes are read.
 */
class TwigRegistryPass implements CompilerPassInterface
{
    public const FILENAME = 'twig.drutiny.yml';
    public const HELPER_TAG = 'twig.helper';
    public const EXTENSION_TAG = 'twig.extension';
    public const RUNTIME_TAG = 'twig.runtime';

    public function process(ContainerBuilder $container): void
    {
        $helpers = [];
        $extensions = [];
        $globals = [];
        $globalValues = [];

        foreach (array_reverse($container->getParameter('extension.dirs')) as $dir) {
            $file = $dir . '/' . self::FILENAME;
            if (!file_exists($file)) {
                continue;
            }
            $container->addResource(new FileResource($file));
            $manifest = Yaml::parseFile($file) ?? [];

            $keys = [...array_map(fn (HelperType $t) => $t->value, HelperType::cases()), 'extensions', 'globals'];
            if (!is_array($manifest) || $unknown = array_diff(array_keys($manifest), $keys)) {
                throw new InvalidArgumentException("$file may only contain the keys: " . implode(', ', $keys) . '.');
            }

            foreach (HelperType::cases() as $type) {
                foreach ($manifest[$type->value] ?? [] as $name => $definition) {
                    $helpers[$type->value][$name] = HelperDefinition::fromArray($type, $name, $definition ?? [], $file);
                }
            }
            foreach ($manifest['extensions'] ?? [] as $id => $definition) {
                $extensions[$id] = ['description' => $definition['description'] ?? '', 'origin' => $file];
            }
            foreach ($manifest['globals'] ?? [] as $name => $definition) {
                if (!is_array($definition) || !array_key_exists('value', $definition)) {
                    throw new InvalidArgumentException("Twig global \"$name\" in $file must have a value.");
                }
                $globals[$name] = ['description' => $definition['description'] ?? '', 'origin' => $file];
                $globalValues[$name] = $this->resolveValue($definition['value']);
            }
        }

        foreach ($container->findTaggedServiceIds(self::HELPER_TAG, true) as $id => $tags) {
            foreach ($this->readAttributes($this->getServiceReflection($container, $id)) as $helper) {
                $helpers[$helper->type->value][$helper->name] = $helper;
            }
        }

        foreach ($container->findTaggedServiceIds(self::EXTENSION_TAG, true) as $id => $tags) {
            $extensions[$id] = [
                'description' => $tags[0]['description'] ?? '',
                'origin' => (string) $this->getServiceReflection($container, $id)->getFileName(),
            ];
        }

        foreach (array_keys($extensions) as $id) {
            if (!$container->has($id)) {
                throw new InvalidArgumentException(sprintf('Twig extension "%s" in %s is not a service.', $id, $extensions[$id]['origin']));
            }
        }

        $definitions = [];
        foreach ($helpers as $byName) {
            foreach ($byName as $helper) {
                $definitions[] = $this->prepare($container, $helper)->toArray();
            }
        }

        $bag = $container->getParameterBag();
        $container->getDefinition(Registry::class)
            ->setArgument('$helpers', $bag->escapeValue($definitions))
            ->setArgument('$extensions', $bag->escapeValue($extensions))
            ->setArgument('$globals', $bag->escapeValue($globals));

        $container->getDefinition(EnvironmentFactory::class)
            ->setArgument('$extensions', array_map(fn ($id) => new Reference($id), array_keys($extensions)))
            ->setArgument('$globals', $globalValues);
    }

    /**
     * A string starting with "@" is a service reference. Use "@@" for a
     * literal "@". Container parameters such as "%drutiny_core_dir%" are
     * resolved.
     */
    protected function resolveValue(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map($this->resolveValue(...), $value);
        }
        if (!is_string($value) || !str_starts_with($value, '@')) {
            return $value;
        }
        return str_starts_with($value, '@@') ? substr($value, 1) : new Reference(substr($value, 1));
    }

    protected function getServiceReflection(ContainerBuilder $container, string $id): ReflectionClass
    {
        $class = $container->getParameterBag()->resolveValue($container->findDefinition($id)->getClass() ?? $id);
        return $container->getReflectionClass($class, false)
            ?? throw new InvalidArgumentException("Service \"$id\" has no class to read Twig attributes from.");
    }

    /**
     * Read #[AsTwigFilter], #[AsTwigFunction] and #[AsTwigTest] attributes.
     *
     * Options are worked out as Twig\Extension\AttributeExtension does.
     *
     * @return HelperDefinition[]
     */
    protected function readAttributes(ReflectionClass $class): array
    {
        $helpers = [];
        foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $doc = ($method->getAttributes(TwigDoc::class)[0] ?? null)?->newInstance();
            foreach (HelperType::cases() as $type) {
                foreach ($method->getAttributes($type->attributeClass()) as $attribute) {
                    $attribute = $attribute->newInstance();
                    $where = sprintf('%s::%s()', $class->getName(), $method->getName());

                    $options = [];
                    foreach (get_object_vars($attribute) as $property => $value) {
                        if ($property == 'name' || $value === null) {
                            continue;
                        }
                        if ($value instanceof DeprecatedCallableInfo) {
                            $value = $this->exportDeprecation($value);
                        }
                        $options[strtolower(preg_replace('/[A-Z]/', '_$0', $property))] = $value;
                    }
                    $options['needs_environment'] ??= $this->needsEnvironment($method);
                    $options['is_variadic'] = $method->isVariadic();

                    $description = $doc?->description ?? $this->docSummary($method)
                        ?? throw new InvalidArgumentException("$where has no description. Add #[TwigDoc] or a doc comment.");

                    $helpers[] = HelperDefinition::fromArray($type, $attribute->name, array_filter([
                        'callable' => [$class->getName(), $method->getName()],
                        'description' => $description,
                        'signature' => $doc?->signature,
                        'options' => $options,
                        'details' => $doc?->details,
                        'examples' => $doc?->examples,
                        'deprecated' => $doc?->deprecated ?? $this->describeDeprecation($options['deprecation_info'] ?? null),
                    ], fn ($v) => $v !== null), (string) $class->getFileName());
                }
            }
        }
        return $helpers;
    }

    /**
     * Check the callable exists, register runtime services and derive the signature.
     */
    protected function prepare(ContainerBuilder $container, HelperDefinition $helper): HelperDefinition
    {
        $where = sprintf('Twig %s "%s" in %s', rtrim($helper->type->value, 's'), $helper->name, $helper->origin);
        $callable = $helper->callable;

        if (is_string($callable) && str_contains($callable, '::')) {
            $callable = explode('::', $callable, 2);
        }

        if (is_string($callable)) {
            if (!function_exists($callable)) {
                throw new InvalidArgumentException("$where calls $callable() which doesn't exist.");
            }
            $reflection = new ReflectionFunction($callable);
        } else {
            [$class, $method] = $callable;
            if (!method_exists($class, $method)) {
                throw new InvalidArgumentException("$where calls $class::$method() which doesn't exist.");
            }
            $reflection = new ReflectionMethod($class, $method);
            if (!$reflection->isStatic()) {
                $this->registerRuntime($container, $class, $where);
            }
        }

        return $helper->signature !== '' ? $helper : $helper->withSignature($this->signature($helper, $reflection));
    }

    /**
     * Make a service available to Twig's runtime loader so Twig can call
     * non-static methods on it.
     */
    protected function registerRuntime(ContainerBuilder $container, string $class, string $where): void
    {
        if (!$container->has($class)) {
            throw new InvalidArgumentException("$where calls a non-static method on $class, which must be a service.");
        }
        $definition = $container->findDefinition($class);
        foreach ($definition->getTag(self::RUNTIME_TAG) as $tag) {
            if (($tag['key'] ?? null) === $class || (!isset($tag['key']) && $container->hasDefinition($class))) {
                return;
            }
        }
        $definition->addTag(self::RUNTIME_TAG, ['key' => $class]);
    }

    protected function signature(HelperDefinition $helper, ReflectionFunctionAbstract $reflection): string
    {
        $skip = 0;
        foreach (['needs_charset', 'needs_environment', 'needs_context', 'needs_is_sandboxed'] as $option) {
            $skip += empty($helper->options[$option]) ? 0 : 1;
        }
        $params = array_map($this->describeParameter(...), array_slice($reflection->getParameters(), $skip));

        if ($helper->type == HelperType::FUNCTION) {
            return $helper->name . '(' . implode(', ', $params) . ')';
        }
        $subject = array_shift($params) ?? 'value';
        $arguments = empty($params) ? '' : '(' . implode(', ', $params) . ')';
        return $helper->type == HelperType::FILTER
            ? "$subject|{$helper->name}$arguments"
            : "$subject is {$helper->name}$arguments";
    }

    protected function describeParameter(ReflectionParameter $param): string
    {
        $name = ($param->isVariadic() ? '...' : '') . $param->getName();
        if (!$param->isDefaultValueAvailable()) {
            return $name;
        }
        $default = $param->getDefaultValue();
        $default = match (true) {
            is_array($default) => '[]',
            is_string($default) => "'$default'",
            default => json_encode($default),
        };
        return "$name = $default";
    }

    protected function needsEnvironment(ReflectionMethod $method): bool
    {
        $type = ($method->getParameters()[0] ?? null)?->getType();
        return $type instanceof ReflectionNamedType && $type->getName() === Environment::class;
    }

    protected function docSummary(ReflectionMethod $method): ?string
    {
        $lines = array_map(fn ($l) => trim($l, " \t*/"), explode("\n", (string) $method->getDocComment()));
        foreach ($lines as $line) {
            if ($line !== '' && !str_starts_with($line, '@')) {
                return $line;
            }
        }
        return null;
    }

    /**
     * DeprecatedCallableInfo objects can't be stored in the compiled container.
     */
    protected function exportDeprecation(DeprecatedCallableInfo $info): array
    {
        $args = [];
        foreach (['package', 'version', 'altName', 'altPackage', 'altVersion'] as $property) {
            $args[$property] = (new ReflectionProperty($info, $property))->getValue($info);
        }
        return array_filter($args, fn ($v) => $v !== null);
    }

    protected function describeDeprecation(?array $info): ?string
    {
        if ($info === null) {
            return null;
        }
        $message = sprintf('Deprecated since %s %s.', $info['package'], $info['version']);
        return isset($info['altName']) ? "$message Use {$info['altName']} instead." : $message;
    }
}
