<?php

namespace Drutiny\Mcp;

use Drutiny\Attribute\AuditDoc;
use Drutiny\Attribute\RenamedFrom;
use Drutiny\Audit;
use Drutiny\AuditFactory;
use Drutiny\Policy\AuditClass;
use Drutiny\Policy\Dependency;
use Drutiny\PolicyFactory;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use Throwable;

/**
 * Describes audit classes and the parameters and tokens they provide.
 *
 * Combines #[AuditDoc] with what the class declares: parameters, version,
 * parent class, dependencies and deprecation. The same description is used
 * by audit:info, audit:reference, the MCP auditInfo tool and audit://
 * resources.
 */
class AuditReference
{
    public const DOCS = 'https://github.com/drutiny/drutiny/blob/main/docs/Develop/Audit/Reference.md';

    public function __construct(
        protected AuditFactory $auditFactory,
        protected PolicyFactory $policyFactory,
        protected LoggerInterface $logger,
    ) {
    }

    /**
     * Audit class names, sorted.
     *
     * @param string|null $origin Only include classes from files in this
     *   directory, excluding its vendor and tests directories.
     * @return string[]
     */
    public function classes(?string $origin = null): array
    {
        $classes = array_values(array_unique($this->auditFactory->registry));
        if ($origin !== null) {
            $classes = array_values(array_filter($classes, fn ($class) => $this->isFrom((new ReflectionClass($class))->getFileName(), $origin)));
        }
        sort($classes);
        return $classes;
    }

    /**
     * Describe every audit class.
     *
     * Policies are left out: they depend on the policy sources configured.
     */
    public function build(?string $origin = null): array
    {
        return [
            'audits' => array_map(fn ($class) => $this->describe($class, false), $this->classes($origin)),
            'documentation' => self::DOCS,
        ];
    }

    /**
     * A short description of each audit class, for finding one to use.
     */
    public function summary(): array
    {
        return array_map(function ($class) {
            $reflection = new ReflectionClass($class);
            $doc = $this->getAuditDoc($reflection);
            return array_filter([
                'class' => $class,
                'group' => $doc?->group ?? $this->groupFromNamespace($reflection),
                'description' => $doc?->description ?? $this->getDocCommentSummary($reflection),
                'known_issue' => $doc?->knownIssue,
            ], fn ($value) => $value !== null && $value !== '');
        }, $this->classes());
    }

    /**
     * Describe an audit class.
     *
     * @param string $class The class name, or a name it was renamed from.
     * @param bool $withPolicies Include the policies that use the class.
     * @return array|null Null when the class is not an available audit class.
     */
    public function describe(string $class, bool $withPolicies = true): ?array
    {
        if (!$this->auditFactory->has($class)) {
            return null;
        }
        $class = $this->auditFactory->registry[$class];
        $reflection = new ReflectionClass($class);
        $doc = $this->getAuditDoc($reflection);
        $version = AuditClass::fromClass($class)->version;

        $deprecation = null;
        $parameters = [];
        $error = null;
        try {
            $audit = $this->auditFactory->mock($class);
            if ($audit->isDeprecated()) {
                $deprecation = $audit instanceof Audit ? $audit->getDeprecationMessage() : '';
            }
            foreach ($audit->getDefinition()->getParameters() as $param) {
                $parameters[] = [
                    'name' => $param->name,
                    'description' => $param->description,
                    'type' => $param->type?->value,
                    'required' => $param->isRequired(),
                    'default' => $param->default,
                    'enums' => $param->enums,
                    'preprocess' => $param->preprocess->value === '' ? null : [
                        'prefix' => $param->preprocess->value,
                        'title' => $param->preprocess->getTitle(),
                    ],
                    'defined_by' => $param->class,
                ];
            }
        } catch (Throwable $e) {
            $error = "Cannot load the parameters of $class: " . $e->getMessage();
            $this->logger->warning($error);
        }

        $tokens = [];
        foreach ($doc?->tokens ?? [] as $name => $description) {
            $tokens[] = is_int($name) ? ['name' => $description] : ['name' => $name, 'description' => $description];
        }

        $info = [
            'class' => $class,
            'name' => $reflection->getShortName(),
            'group' => $doc?->group ?? $this->groupFromNamespace($reflection),
            'description' => $doc?->description ?? $this->getDocCommentSummary($reflection),
            'details' => $doc?->details,
            'version' => $version?->version,
            'compatibility' => $version?->compatibilty,
            'extends' => $reflection->getParentClass() ? $reflection->getParentClass()->name : null,
            'deprecated' => $deprecation !== null,
            'deprecation' => $deprecation ?: null,
            'known_issue' => $doc?->knownIssue,
            'renamed_from' => array_map(fn ($a) => $a->newInstance()->oldName, $reflection->getAttributes(RenamedFrom::class)),
            'dependencies' => $this->getDependencies($reflection),
            'parameters' => $parameters,
            'tokens' => $tokens,
            'examples' => array_map($this->normaliseExample(...), $doc?->examples ?? []),
            'error' => $error,
        ];

        if ($withPolicies) {
            $info['policies'] = [];
            foreach ($this->policyFactory->getPolicyList() as $item) {
                if ($item['class'] == $class) {
                    $info['policies'][] = array_filter([
                        'name' => $item['name'],
                        'title' => $item['title'] ?? null,
                        'uuid' => $item['uuid'] ?? null,
                    ], fn ($value) => $value !== null);
                }
            }
        }
        $info['filename'] = $reflection->getFileName();
        return $info;
    }

    protected function getAuditDoc(ReflectionClass $reflection): ?AuditDoc
    {
        $attributes = $reflection->getAttributes(AuditDoc::class);
        return $attributes ? $attributes[0]->newInstance() : null;
    }

    /**
     * Dependencies declared by the class itself, as written.
     */
    protected function getDependencies(ReflectionClass $reflection): array
    {
        $dependencies = [];
        foreach ($reflection->getAttributes(Dependency::class) as $attribute) {
            $arguments = $attribute->getArguments();
            $dependency = $attribute->newInstance();
            $dependencies[] = array_filter([
                'expression' => $arguments['expression'] ?? $arguments[0] ?? $dependency->expression,
                'on_fail' => $dependency->onFail->label(),
                'description' => $dependency->description,
            ], fn ($value) => $value !== '');
        }
        return $dependencies;
    }

    /**
     * Derive a group from the namespace, e.g. "Drupal" for
     * Drutiny\Audit\Drupal\ModuleAnalysis or "Cloudflare" for
     * Drutiny\Cloudflare\Audit\ZoneAnalysis.
     */
    protected function groupFromNamespace(ReflectionClass $reflection): string
    {
        $parts = explode('\\', $reflection->getNamespaceName());
        $index = array_search('Audit', $parts, true);
        if ($index === false) {
            return end($parts) ?: 'Other';
        }
        return $parts[$index + 1] ?? $parts[$index - 1] ?? 'Other';
    }

    /**
     * The first paragraph of the class doc comment, ignoring annotations.
     */
    protected function getDocCommentSummary(ReflectionClass $reflection): string
    {
        $comment = $reflection->getDocComment();
        if ($comment === false) {
            return '';
        }
        $summary = [];
        foreach (explode("\n", $comment) as $line) {
            $line = trim(preg_replace('#^\s*(/\*\*|\*/|\*)\s?#', '', $line));
            if (str_starts_with($line, '@') || ($line === '' && $summary)) {
                break;
            }
            if ($line !== '') {
                $summary[] = $line;
            }
        }
        return implode(' ', $summary);
    }

    protected function normaliseExample(string|array $example): array
    {
        if (is_string($example)) {
            $example = ['code' => $example];
        }
        return [
            'lang' => $example['lang'] ?? 'yaml',
            'code' => rtrim($example['code'] ?? ''),
        ];
    }

    protected function isFrom(string $file, string $origin): bool
    {
        $origin = rtrim(realpath($origin) ?: $origin, '/') . '/';
        $file = realpath($file) ?: $file;
        return str_starts_with($file, $origin)
            && !str_starts_with($file, $origin . 'vendor/')
            && !str_starts_with($file, $origin . 'tests/');
    }
}
