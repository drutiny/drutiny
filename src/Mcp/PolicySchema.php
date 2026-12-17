<?php

namespace Drutiny\Mcp;

use Drutiny\Attribute\Description;
use Drutiny\Policy;
use Drutiny\Policy\Chart;
use Drutiny\Policy\PolicyType;
use Drutiny\Policy\Severity;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Builds a JSON Schema describing a policy definition as authored in YAML.
 *
 * The schema reflects the Policy constructor (the input format) rather than
 * the hydrated object, e.g. tags are strings rather than Tag objects.
 */
class PolicySchema
{
    public function build(): array
    {
        $schema = $this->buildFromConstructor(Policy::class, [
            'type' => [
                'type' => 'string',
                'enum' => array_map(fn ($c) => $c->value, PolicyType::cases()),
                'default' => PolicyType::AUDIT->value,
            ],
            'severity' => [
                'type' => 'string',
                'enum' => array_map(fn ($c) => $c->value, Severity::cases()),
                'default' => Severity::NORMAL->value,
            ],
            'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
            'parameters' => [
                'type' => 'object',
                'additionalProperties' => true,
                'description' => 'Parameters passed to the audit class. See the audit://<audit_class> resource for the parameters an audit class accepts.',
            ],
            'build_parameters' => [
                'type' => 'object',
                'additionalProperties' => ['type' => 'string'],
                'description' => 'Parameters evaluated (as twig expressions) against the target before the audit runs. The target object is available.',
            ],
            'depends' => [
                'type' => 'array',
                'items' => ['oneOf' => [
                    ['type' => 'string', 'description' => 'The name of a policy that must pass.'],
                    ['$ref' => '#/$defs/Dependency'],
                ]],
            ],
            'chart' => [
                'type' => 'object',
                'description' => 'Charts keyed by chart ID.',
                'additionalProperties' => ['$ref' => '#/$defs/Chart'],
            ],
            'audit_build_info' => [
                'type' => 'array',
                'items' => ['type' => 'string', 'description' => 'Audit class version constraint, e.g. "Drutiny\\Audit\\AbstractAnalysis:1.0"'],
            ],
            'class' => [
                'description' => 'A PHP Audit class to pass the policy to be assessed. See audit://<audit_class> resources.',
            ],
        ]);

        $chart = $this->buildFromConstructor(Chart::class);
        unset($chart['properties']['id']);
        $chart['required'] = array_values(array_diff($chart['required'], ['id']));

        $schema['$defs'] = [
            'Chart' => $chart,
            'Dependency' => [
                'type' => 'object',
                'properties' => [
                    'expression' => ['type' => 'string', 'default' => 'true', 'description' => 'An expression that must evaluate to true for the policy to be audited.'],
                    'on_fail' => [
                        'type' => 'string',
                        'enum' => ['fail', 'omit', 'error', 'report_only'],
                        'default' => 'fail',
                        'description' => 'How to report the policy when the dependency fails.',
                    ],
                    'syntax' => ['type' => 'string', 'enum' => ['twig', 'expression_language'], 'default' => 'expression_language'],
                    'description' => ['type' => 'string', 'default' => ''],
                ],
                'additionalProperties' => false,
            ],
        ];

        return [
            '$schema' => 'https://json-schema.org/draft/2020-12/schema',
            '$id' => Resources::POLICY_SCHEMA,
            'title' => 'Drutiny policy definition',
        ] + $schema;
    }

    /**
     * Build an object schema from a class constructor's parameters.
     */
    private function buildFromConstructor(string $class, array $overrides = []): array
    {
        $reflection = new ReflectionClass($class);
        $properties = [];
        $required = [];

        foreach ($reflection->getConstructor()->getParameters() as $parameter) {
            $name = $parameter->getName();
            $property = array_filter([
                'description' => $this->getDescription($reflection, $parameter),
            ]);
            $property += $this->getType($parameter);
            if ($parameter->isDefaultValueAvailable()) {
                $property['default'] = $parameter->getDefaultValue();
            } else {
                $required[] = $name;
            }
            $properties[$name] = array_merge($property, $overrides[$name] ?? []);
        }

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => $required,
            'additionalProperties' => false,
        ];
    }

    private function getDescription(ReflectionClass $reflection, ReflectionParameter $parameter): ?string
    {
        $attributes = $parameter->getAttributes(Description::class);
        if (empty($attributes) && $reflection->hasProperty($parameter->getName())) {
            $attributes = $reflection->getProperty($parameter->getName())->getAttributes(Description::class);
        }
        return empty($attributes) ? null : trim($attributes[0]->newInstance()->value);
    }

    private function getType(ReflectionParameter $parameter): array
    {
        $type = $parameter->getType();
        $types = $type instanceof ReflectionNamedType ? [$type] : ($type?->getTypes() ?? []);
        $json = [];
        foreach ($types as $named) {
            $json[] = match ($named->getName()) {
                'int' => 'integer',
                'float' => 'number',
                'bool' => 'boolean',
                'array' => 'array',
                'null' => 'null',
                default => 'string',
            };
        }
        if ($type?->allowsNull() && !in_array('null', $json)) {
            $json[] = 'null';
        }
        $json = array_values(array_unique($json));
        return empty($json) ? [] : ['type' => count($json) == 1 ? $json[0] : $json];
    }
}
