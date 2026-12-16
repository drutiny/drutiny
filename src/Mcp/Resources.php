<?php

namespace Drutiny\Mcp;

use Drutiny\AuditFactory;
use Drutiny\Policy\AuditClass;
use Drutiny\PolicyFactory;
use Drutiny\Profile;
use Drutiny\ProfileFactory;
use Mcp\Schema\Content\TextResourceContents;
use Mcp\Server\Exception\ResourceNotFoundException;
use Mcp\Server\Exception\ResourceReadException;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use Throwable;

/**
 * MCP resources exposing Drutiny policies, profiles and audit classes.
 */
class Resources
{
    public const POLICY_SCHEMA = 'meta://policy_schema';
    public const EXPRESSION_REFERENCE = 'meta://expression_reference';
    public const MIME_TYPE = 'application/json';
    private const JSON_FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    public function __construct(
        protected PolicyFactory $policyFactory,
        protected ProfileFactory $profileFactory,
        protected AuditFactory $auditFactory,
        protected PolicySchema $policySchema,
        protected ExpressionReference $expressionReference,
        protected ResultFormatter $formatter,
        protected ExecutionLock $lock,
        protected LoggerInterface $logger,
    ) {
    }

    public static function policyUri(array $listItem): string
    {
        return 'policy://' . rawurlencode($listItem['uuid'] ?? $listItem['name']);
    }

    public static function profileUri(array $listItem): string
    {
        // Local profiles only have a uuid (their filepath) once loaded.
        return 'profile://' . rawurlencode($listItem['uuid'] ?? $listItem['filepath'] ?? $listItem['name']);
    }

    /**
     * Audit class URIs use "/" in place of "\" to form a valid URI.
     */
    public static function auditUri(string $class): string
    {
        return 'audit://' . str_replace('\\', '/', ltrim($class, '\\'));
    }

    public static function auditClassFromUri(string $uri): string
    {
        $class = rawurldecode(preg_replace('#^audit://#', '', $uri));
        return str_replace('/', '\\', ltrim($class, '/\\'));
    }

    public function list(): array
    {
        $resources = [[
            'uri' => self::POLICY_SCHEMA,
            'name' => 'policy_schema',
            'title' => 'Policy definition JSON Schema',
            'description' => 'JSON Schema for policy definitions used by policyCreate, policyUpdate '
                . 'and runtimePolicyAudit.',
            'mimeType' => self::MIME_TYPE,
        ], [
            'uri' => self::EXPRESSION_REFERENCE,
            'name' => 'expression_reference',
            'title' => 'Expression and template reference',
            'description' => 'Functions, filters, tests and variables available in policy expressions '
                . '(e.g. expression, failIf, variables) and messages.',
            'mimeType' => self::MIME_TYPE,
        ]];

        array_push($resources, ...$this->listPolicies());

        foreach ($this->profileFactory->getProfileList() as $item) {
            $resources[] = [
                'uri' => self::profileUri($item),
                'name' => $item['name'],
                'title' => $item['title'] ?? $item['name'],
                'description' => 'Profile from ' . $item['source'] . '.',
                'mimeType' => self::MIME_TYPE,
            ];
        }

        foreach ($this->getAuditClasses() as $class) {
            $resources[] = [
                'uri' => self::auditUri($class),
                'name' => $class,
                'description' => 'Audit class.',
                'mimeType' => self::MIME_TYPE,
            ];
        }
        return $resources;
    }

    public function listPolicies(): array
    {
        $resources = [];
        foreach ($this->policyFactory->getPolicyList() as $item) {
            $resources[] = [
                'uri' => self::policyUri($item),
                'name' => $item['name'],
                'title' => $item['title'] ?? $item['name'],
                'description' => 'Policy from ' . $item['source'] . '.',
                'mimeType' => self::MIME_TYPE,
            ];
        }
        return $resources;
    }

    public function templates(): array
    {
        return [
            [
                'uriTemplate' => 'policy://{policy_uuid}',
                'name' => 'policy',
                'description' => 'A policy by its (URL encoded) UUID. The policy name is also accepted.',
                'mimeType' => self::MIME_TYPE,
            ],
            [
                'uriTemplate' => 'profile://{profile_uuid}',
                'name' => 'profile',
                'description' => 'A profile by its (URL encoded) UUID. The profile name is also accepted.',
                'mimeType' => self::MIME_TYPE,
            ],
            [
                'uriTemplate' => 'audit://{audit_class}',
                'name' => 'audit',
                'description' => 'An audit class and the parameters it accepts, by its URL encoded class name, '
                    . 'e.g. audit://Drutiny%5CAudit%5CAbstractAnalysis. Each available audit class is also listed '
                    . 'as a resource, e.g. audit://Drutiny/Audit/AbstractAnalysis.',
                'mimeType' => self::MIME_TYPE,
            ],
        ];
    }

    /**
     * Read a resource.
     *
     * @throws ResourceNotFoundException
     * @throws ResourceReadException
     */
    public function read(string $uri): TextResourceContents
    {
        $scheme = strstr($uri, '://', true);
        $id = rawurldecode(substr($uri, strlen((string) $scheme) + 3));

        try {
            $data = $this->lock->run("reading $uri", fn () => match ($scheme) {
                'meta' => match ($uri) {
                    self::POLICY_SCHEMA => $this->policySchema->build(),
                    self::EXPRESSION_REFERENCE => $this->expressionReference->build(),
                    default => null,
                },
                'policy' => $this->readPolicy($id),
                'profile' => $this->readProfile($id),
                'audit' => $this->auditInfo(self::auditClassFromUri($uri)),
                default => null,
            });
        } catch (Throwable $e) {
            // The SDK hides the message of unexpected exceptions from the client.
            throw new ResourceReadException("Failed to read $uri: " . $e->getMessage(), 0, $e);
        }

        if ($data === null) {
            throw new ResourceNotFoundException($uri);
        }
        return new TextResourceContents($uri, self::MIME_TYPE, json_encode($data, self::JSON_FLAGS));
    }

    /**
     * Find a listed policy by UUID, falling back to name.
     */
    public function findPolicy(string $id): ?array
    {
        $list = $this->policyFactory->getPolicyList();
        foreach ($list as $item) {
            if (($item['uuid'] ?? null) === $id) {
                return $item;
            }
        }
        return $list[$id] ?? null;
    }

    /**
     * Find a listed profile by UUID, falling back to name.
     */
    public function findProfile(string $id): ?array
    {
        $list = $this->profileFactory->getProfileList();
        foreach ($list as $item) {
            if (($item['uuid'] ?? $item['filepath'] ?? null) === $id) {
                return $item;
            }
        }
        return $list[$id] ?? null;
    }

    private function readPolicy(string $id): ?array
    {
        $item = $this->findPolicy($id);
        if ($item === null) {
            return null;
        }
        return $this->formatter->policy($this->policyFactory->loadPolicyByName($item['name']), $item);
    }

    private function readProfile(string $id): ?array
    {
        $item = $this->findProfile($id);
        if ($item === null) {
            return null;
        }
        return $this->profileInfo($this->profileFactory->loadProfileByName($item['name']), $item);
    }

    public function profileInfo(Profile $profile, array $listItem): array
    {
        $export = $profile->export();
        unset($export['format']);

        $policies = [];
        foreach (array_keys($profile->policies) as $name) {
            $item = $this->policyFactory->getPolicyList(true)[$name] ?? null;
            $policies[] = array_filter([
                'name' => $name,
                'title' => $item['title'] ?? null,
                'uri' => $item ? self::policyUri($item) : null,
                'available' => $item ? $this->auditFactory->has($item['class']) : false,
            ], fn ($v) => $v !== null);
        }

        return [
            'uri' => self::profileUri($listItem),
            'profile' => $export,
            'policy_index' => $policies,
        ];
    }

    /**
     * Describe an audit class and the parameters it accepts.
     */
    public function auditInfo(string $class): ?array
    {
        if (!$this->auditFactory->has($class)) {
            return null;
        }
        $class = $this->auditFactory->registry[$class];
        $audit = AuditClass::fromClass($class);
        $reflection = new ReflectionClass($class);

        $parameters = [];
        try {
            foreach ($this->auditFactory->mock($class)->getDefinition()->getParameters() as $param) {
                $parameters[$param->name] = [
                    'name' => $param->name,
                    'description' => $param->description,
                    'type' => $param->type?->value,
                    'required' => $param->isRequired(),
                    'default' => $param->default,
                    'enums' => $param->enums,
                    'preprocess' => $param->preprocess->getTitle(),
                    'defined_by' => $param->class,
                ];
            }
        } catch (Throwable $e) {
            $this->logger->warning("Cannot load parameters of $class: " . $e->getMessage());
        }

        $policies = [];
        foreach ($this->policyFactory->getPolicyList() as $item) {
            if ($item['class'] == $class) {
                $policies[] = ['name' => $item['name'], 'uri' => self::policyUri($item)];
            }
        }

        return [
            'uri' => self::auditUri($class),
            'class' => $class,
            'version' => $audit->version?->version,
            'compatibility' => $audit->version?->compatibilty,
            'extends' => $reflection->getParentClass() ? $reflection->getParentClass()->name : null,
            'description' => $this->getDocComment($reflection),
            'parameters' => array_values($parameters),
            'policies' => $policies,
            'filename' => $reflection->getFileName(),
        ];
    }

    /**
     * @return string[]
     */
    public function getAuditClasses(): array
    {
        $classes = array_values(array_unique($this->auditFactory->registry));
        sort($classes);
        return $classes;
    }

    private function getDocComment(ReflectionClass $reflection): ?string
    {
        $comment = $reflection->getDocComment();
        if ($comment === false) {
            return null;
        }
        $lines = array_map(fn ($l) => preg_replace('#^\s*(/\*\*|\*/|\*)\s?#', '', $l), explode("\n", $comment));
        return trim(implode("\n", $lines)) ?: null;
    }
}
