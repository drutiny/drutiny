<?php

namespace Drutiny\Twig;

use InvalidArgumentException;

/**
 * A Twig filter, function or test and its documentation.
 *
 * Definitions are stored as arrays in the twig.helpers container parameter,
 * so the callable must be a function name or a [class, method] pair. A
 * non-static method is called on the class's Twig runtime service.
 */
final class HelperDefinition
{
    /**
     * @param string $signature How the helper is used. Empty until
     *   TwigRegistryPass derives it from the callable's parameters.
     * @param array<int, array{lang: string, code: string}> $examples
     */
    public function __construct(
        public readonly HelperType $type,
        public readonly string $name,
        public readonly string|array $callable,
        public readonly string $description,
        public readonly string $signature,
        public readonly array $options = [],
        public readonly ?string $details = null,
        public readonly array $examples = [],
        public readonly ?string $deprecated = null,
        public readonly string $origin = '',
    ) {
    }

    /**
     * Create a definition from a twig.drutiny.yml entry or #[TwigDoc] values.
     */
    public static function fromArray(HelperType $type, string $name, array $definition, string $origin = ''): self
    {
        $where = sprintf('Twig %s "%s"%s', rtrim($type->value, 's'), $name, $origin ? " in $origin" : '');

        $callable = $definition['callable'] ?? throw new InvalidArgumentException("$where has no callable.");
        if (!is_string($callable) && !(is_array($callable) && array_is_list($callable) && count($callable) == 2)) {
            throw new InvalidArgumentException("$where must have a callable that is a function name or a [class, method] pair.");
        }
        $description = $definition['description'] ?? throw new InvalidArgumentException("$where has no description.");

        if ($unknown = array_diff(array_keys($definition), ['callable', 'description', 'signature', 'options', 'details', 'examples', 'deprecated'])) {
            throw new InvalidArgumentException("$where has unknown keys: " . implode(', ', $unknown) . '.');
        }

        return new self(
            type: $type,
            name: $name,
            callable: $callable,
            description: trim($description),
            signature: $definition['signature'] ?? '',
            options: $definition['options'] ?? [],
            details: isset($definition['details']) ? trim($definition['details']) : null,
            examples: array_map(self::normaliseExample(...), $definition['examples'] ?? []),
            deprecated: $definition['deprecated'] ?? null,
            origin: $origin,
        );
    }

    private static function normaliseExample(string|array $example): array
    {
        if (is_string($example)) {
            $example = ['code' => $example];
        }
        return [
            'lang' => $example['lang'] ?? 'yaml',
            'code' => rtrim($example['code'] ?? throw new InvalidArgumentException('An example must have code.')),
        ];
    }

    public function withSignature(string $signature): self
    {
        return new self(...['signature' => $signature, 'type' => $this->type] + $this->toArray());
    }

    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'name' => $this->name,
            'callable' => $this->callable,
            'description' => $this->description,
            'signature' => $this->signature,
            'options' => $this->options,
            'details' => $this->details,
            'examples' => $this->examples,
            'deprecated' => $this->deprecated,
            'origin' => $this->origin,
        ];
    }

    /**
     * Restore a definition from toArray().
     */
    public static function restore(array $data): self
    {
        $data['type'] = HelperType::from($data['type']);
        return new self(...$data);
    }
}
