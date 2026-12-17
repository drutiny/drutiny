<?php

namespace Drutiny\Mcp;

use DateTime;
use DateTimeZone;
use Drutiny\AuditResponse\AuditResponse;
use Drutiny\Helper\Json;
use Drutiny\Policy;
use Drutiny\PolicyFactory;
use Drutiny\Profile;
use Drutiny\Profile\PolicyDefinition;
use Drutiny\ProfileFactory;
use Drutiny\Report\ReportFactory;
use Drutiny\Target\TargetFactory;
use Drutiny\Target\TargetInterface;
use InvalidArgumentException;
use Mcp\Server\ClientGateway;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Throwable;

/**
 * MCP tools exposing Drutiny operations.
 */
class Tools
{
    public function __construct(
        protected PolicyFactory $policyFactory,
        protected ProfileFactory $profileFactory,
        protected TargetFactory $targetFactory,
        protected ReportFactory $reportFactory,
        protected Resources $resources,
        protected McpPolicyStore $policyStore,
        protected ResultFormatter $formatter,
        protected ResourceLoader $resourceLoader,
        protected EventDispatcher $eventDispatcher,
        protected ExecutionLock $lock,
        protected AuditResponseCache $responseCache,
        protected ExpressionReference $expressionReference,
        protected AuditReference $auditReference,
        protected LoggerInterface $logger,
    ) {
    }

    /**
     * Tool definitions for tools/list.
     */
    public function definitions(): array
    {
        $string = fn (string $description) => ['type' => 'string', 'description' => $description];
        $target = $string('A Drutiny target reference, e.g. "@drush.alias", "ddev:project" or "none:none". Defaults to the drush target type when no type prefix is given.');
        $uri = $string('Optional URI to use with the target, e.g. for a multisite install.');
        $policyDefinition = [
            'type' => 'object',
            'description' => 'A policy definition. See the ' . Resources::POLICY_SCHEMA . ' resource for the schema.',
            'additionalProperties' => true,
        ];
        $reporting = [
            'reporting_period_start' => $string('Start of the reporting period. Absolute or relative (e.g. "-24 hours"). Defaults to 24 hours before the current hour.'),
            'reporting_period_end' => $string('End of the reporting period. Absolute or relative. Defaults to "now".'),
            'reporting_timezone' => $string('Timezone for the reporting period, e.g. "Australia/Sydney". Defaults to the system timezone.'),
        ];

        $tools = [
            'policySearch' => [
                'Search policies by keyword (matches title, name or tag). Returns links to policy:// resources.',
                ['keyword' => $string('Keyword to search for.')],
                ['keyword'],
                true,
            ],
            'policyInfo' => [
                'Get a policy definition and the profiles that include it.',
                ['policy_name' => $string('The policy name, e.g. "Drupal:SecurityUpdates".')],
                ['policy_name'],
                true,
            ],
            'policyCreate' => [
                'Create a new policy in the mcp policy source. Only policies created this way can be updated or deleted.',
                ['policy' => $policyDefinition],
                ['policy'],
                false,
            ],
            'policyUpdate' => [
                'Update a policy created with policyCreate (the mcp policy source). Provided fields replace existing ones; null removes a field. Policies cannot be renamed.',
                [
                    'policy_name' => $string('The name of the mcp policy to update.'),
                    'changes' => ['description' => 'Policy fields to change. See the ' . Resources::POLICY_SCHEMA . ' resource for the schema.'] + $policyDefinition,
                ],
                ['policy_name', 'changes'],
                false,
            ],
            'policyDelete' => [
                'Delete a policy created with policyCreate (the mcp policy source).',
                ['policy_name' => $string('The name of the mcp policy to delete.')],
                ['policy_name'],
                false,
                true,
            ],
            'policyAudit' => [
                'Audit a single policy against a target.',
                [
                    'policy_name' => $string('The policy name.'),
                    'target' => $target,
                    'uri' => $uri,
                    'parameters' => [
                        'type' => 'object',
                        'additionalProperties' => true,
                        'description' => 'Optional parameter overrides, merged into the policy parameters. '
                            . 'Keyed parameters such as variables are merged too, so you only need to give the keys you change.',
                    ],
                ] + $reporting,
                ['policy_name', 'target'],
                true,
            ],
            'profileList' => [
                'List all available profiles with their title, description, source and number of policies. Use profileInfo for the policies in a profile.',
                [],
                [],
                true,
            ],
            'profileInfo' => [
                'Get a profile definition and the policies it includes.',
                ['profile_name' => $string('The profile name.')],
                ['profile_name'],
                true,
            ],
            'profileRun' => [
                'Run a profile of policies against a target. May take several minutes for large profiles.',
                [
                    'profile_name' => $string('The profile name.'),
                    'target' => $target,
                    'uri' => $uri,
                ] + $reporting,
                ['profile_name', 'target'],
                true,
            ],
            'targetTest' => [
                'Test that a target reference is valid and the target can be loaded.',
                ['target' => $target, 'uri' => $uri],
                ['target'],
                true,
            ],
            'targetInfo' => [
                'Get the properties (metadata) of a target.',
                ['target' => $target, 'uri' => $uri],
                ['target'],
                true,
            ],
            'runtimePolicyAudit' => [
                'Audit an ad-hoc policy definition against a target without saving it. '
                    . 'Use to develop and test policies before creating them. Use auditInfo for the parameters of the audit class '
                    . 'and expressionReference for the functions available in expressions.',
                [
                    'audit_uri' => $string('The audit class resource URI, e.g. "audit://Drutiny/Audit/AbstractAnalysis". Sets the policy class.'),
                    'policy_definition' => $policyDefinition + [
                        'description' => 'A policy definition (see ' . Resources::POLICY_SCHEMA . '). '
                            . 'name, title, description and uuid are optional.',
                    ],
                    'target' => $target,
                    'uri' => $uri,
                ] + $reporting,
                ['audit_uri', 'policy_definition', 'target'],
                true,
            ],
            'getAuditResponseTokens' => [
                'Get the raw tokens (audit data) of an audit result by its response_id. '
                    . 'Audit results omit tokens to stay small; use this when the rendered message is not enough. '
                    . 'Tokens are kept for ' . $this->responseCache->getTtl() . ' seconds after the audit.',
                [
                    'response_id' => $string('The response_id from an audit result.'),
                    'tokens' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'Optional token names to return (see token_keys in the audit result). Defaults to all tokens.',
                    ],
                ],
                ['response_id'],
                true,
            ],
            'auditList' => [
                'List the audit classes policies can use, with a description of each. Use auditInfo for the parameters an audit class accepts and the tokens it sets.',
                ['keyword' => $string('Optional keyword to filter by (matches class name, group or description), e.g. "module" or "http".')],
                [],
                true,
            ],
            'auditInfo' => [
                'Get the documentation of an audit class: what it does, the parameters it accepts, '
                    . 'the tokens it sets for expressions and messages, and the policies that use it. '
                    . 'The same as the audit:// resource.',
                ['audit_class' => $string('The audit class name, e.g. "Drutiny\\Audit\\Drupal\\ModuleAnalysis".')],
                ['audit_class'],
                true,
            ],
            'expressionReference' => [
                'List the functions, filters, tests and variables available in policy expressions (expression, failIf, variables, depends) and messages.',
                [],
                [],
                true,
            ],
        ];

        $definitions = [];
        foreach ($tools as $name => $tool) {
            [$description, $properties, $required, $readOnly] = $tool;
            $definitions[] = [
                'name' => $name,
                'description' => $description,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => $properties ?: new \stdClass(),
                    'required' => $required,
                ],
                'annotations' => [
                    'readOnlyHint' => $readOnly,
                    'destructiveHint' => $tool[4] ?? false,
                    'openWorldHint' => isset($properties['target']),
                ],
            ];
        }
        return $definitions;
    }

    /**
     * Call a tool.
     *
     * @return array{data: mixed, links?: array, isError?: bool} Structured
     *   tool output and any resources the output refers to.
     */
    public function call(string $name, array $arguments, ?ClientGateway $gateway = null): array
    {
        return $this->lock->run($name, fn () => $this->dispatch($name, $arguments, $gateway));
    }

    private function dispatch(string $name, array $arguments, ?ClientGateway $gateway): array
    {
        return match ($name) {
            'policySearch' => $this->policySearch($this->string($arguments, 'keyword')),
            'policyInfo' => ['data' => $this->policyInfo($this->string($arguments, 'policy_name'))],
            'policyCreate' => $this->policyCreate($this->object($arguments, 'policy')),
            'policyUpdate' => $this->policyUpdate($this->string($arguments, 'policy_name'), $this->object($arguments, 'changes')),
            'policyDelete' => $this->policyDelete($this->string($arguments, 'policy_name')),
            'policyAudit' => ['data' => $this->policyAudit($arguments)],
            'profileList' => $this->profileList(),
            'profileInfo' => ['data' => $this->profileInfo($this->string($arguments, 'profile_name'))],
            'profileRun' => ['data' => $this->profileRun($arguments, $gateway)],
            'targetTest' => $this->targetTest($arguments),
            'targetInfo' => ['data' => Json::extract($this->loadTarget($arguments))],
            'runtimePolicyAudit' => ['data' => $this->runtimePolicyAudit($arguments)],
            'getAuditResponseTokens' => ['data' => $this->getAuditResponseTokens($arguments)],
            'expressionReference' => ['data' => $this->expressionReference->build()],
            'auditList' => $this->auditList($arguments['keyword'] ?? null),
            'auditInfo' => ['data' => $this->auditInfo($this->string($arguments, 'audit_class'))],
            default => throw new InvalidArgumentException("Unknown tool: $name"),
        };
    }

    private function auditList(?string $keyword): array
    {
        $audits = $this->auditReference->summary();
        if ($keyword !== null && $keyword !== '') {
            $audits = array_values(array_filter($audits, fn ($audit) => stripos(implode(' ', $audit), $keyword) !== false));
        }
        $audits = array_map(fn ($audit) => $audit + ['uri' => Resources::auditUri($audit['class'])], $audits);
        $links = array_map(fn ($audit) => [
            'uri' => $audit['uri'],
            'name' => $audit['class'],
            'description' => $audit['description'] ?? '',
            'mimeType' => Resources::MIME_TYPE,
        ], $audits);
        return ['data' => ['count' => count($audits), 'audits' => $audits], 'links' => $links];
    }

    private function auditInfo(string $class): array
    {
        $class = ltrim($class, '\\');
        return $this->resources->auditInfo($class)
            ?? throw new InvalidArgumentException("$class is not an available audit class. Use auditList to find one.");
    }

    private function policySearch(string $keyword): array
    {
        $results = [];
        foreach ($this->policyFactory->getPolicyListByKeyword(strtolower($keyword)) as $item) {
            $results[] = [
                'name' => $item['name'],
                'title' => $item['title'] ?? $item['name'],
                'source' => $item['source'],
                'uri' => Resources::policyUri($item),
            ];
        }
        usort($results, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        $links = array_map(fn ($r) => [
            'uri' => $r['uri'],
            'name' => $r['name'],
            'title' => $r['title'],
            'mimeType' => Resources::MIME_TYPE,
        ], $results);

        return ['data' => ['count' => count($results), 'policies' => $results], 'links' => $links];
    }

    private function policyInfo(string $name): array
    {
        $policy = $this->policyFactory->loadPolicyByName($name);
        $info = $this->formatter->policy($policy, $this->policyFactory->getPolicyList()[$name] ?? null);
        $info['profiles'] = [];
        foreach ($this->profileFactory->getProfileList() as $item) {
            try {
                $profile = $this->profileFactory->loadProfileByName($item['name']);
            } catch (Throwable $e) {
                $this->logger->warning($e->getMessage());
                continue;
            }
            if (isset($profile->policies[$name])) {
                $info['profiles'][] = ['name' => $profile->name, 'uri' => Resources::profileUri($item)];
            }
        }
        return $info;
    }

    private function policyCreate(array $definition): array
    {
        [$policy, $filepath] = $this->policyStore->create($definition);
        $this->resourceLoader->syncPolicies();
        return $this->policyWritten($policy, $filepath, 'created');
    }

    private function policyUpdate(string $name, array $changes): array
    {
        [$policy, $filepath] = $this->policyStore->update($name, $changes);
        $this->resourceLoader->syncPolicies();
        return $this->policyWritten($policy, $filepath, 'updated');
    }

    private function policyWritten(Policy $policy, string $filepath, string $action): array
    {
        $info = ['status' => $action, 'filepath' => $filepath] + $this->formatter->policy($policy);
        return ['data' => $info, 'links' => [[
            'uri' => $info['uri'],
            'name' => $policy->name,
            'title' => $policy->title,
            'mimeType' => Resources::MIME_TYPE,
        ]]];
    }

    private function policyDelete(string $name): array
    {
        $filepath = $this->policyStore->delete($name);
        $this->resourceLoader->syncPolicies();
        return ['data' => ['status' => 'deleted', 'policy' => $name, 'filepath' => $filepath]];
    }

    private function policyAudit(array $arguments): array
    {
        $name = $this->string($arguments, 'policy_name');
        // Load early so an unknown policy errors before the target loads.
        $policy = $this->policyFactory->loadPolicyByName($name);
        $definition = ['name' => $name];
        if (isset($arguments['parameters'])) {
            // Profiles replace a policy's parameters; a single audit merges them so
            // overriding failIf doesn't drop the variables it relies on.
            $parameters = $policy->parameters->all();
            foreach ($this->object($arguments, 'parameters') as $key => $value) {
                $existing = $parameters[$key] ?? null;
                $keyed = fn ($v) => is_array($v) && $v !== [] && !array_is_list($v);
                $parameters[$key] = $keyed($existing) && $keyed($value) ? array_replace($existing, $value) : $value;
            }
            $definition['parameters'] = $parameters;
        }
        return $this->audit($this->wrapperProfile($name, [$name => $definition]), $arguments);
    }

    private function runtimePolicyAudit(array $arguments): array
    {
        $audit_uri = $this->string($arguments, 'audit_uri');
        if (!str_starts_with($audit_uri, 'audit://')) {
            throw new InvalidArgumentException('audit_uri must be an audit:// resource URI.');
        }
        $class = Resources::auditClassFromUri($audit_uri);
        $info = $this->resources->auditInfo($class) ?? throw new InvalidArgumentException("Audit class '$class' is not available.");

        $definition = $this->object($arguments, 'policy_definition');
        $definition['class'] = $info['class'];
        $definition['name'] ??= 'Runtime:Policy';
        $definition['title'] ??= $definition['name'];
        $definition['description'] ??= 'Runtime policy audited through the Drutiny MCP server.';
        $definition['uuid'] ??= 'mcp-runtime-' . md5(json_encode($definition));
        $definition['source'] = 'mcp:runtime';
        unset($definition['uri']);

        try {
            $policy = new Policy(...$definition);
        } catch (Throwable $e) {
            throw new InvalidArgumentException('Invalid policy definition: ' . $e->getMessage() . '. See ' . Resources::POLICY_SCHEMA . '.', 0, $e);
        }

        // Passing the policy in the definition avoids loading it from the PolicyFactory.
        return $this->audit($this->wrapperProfile($policy->name, [PolicyDefinition::fromPolicy($policy)]), $arguments);
    }

    private function getAuditResponseTokens(array $arguments): array
    {
        $id = $this->string($arguments, 'response_id');
        $cached = $this->responseCache->get($id)
            ?? throw new InvalidArgumentException("No audit response '$id'. Responses expire after " . $this->responseCache->getTtl() . ' seconds; run the audit again.');

        $tokens = $cached['tokens'];
        if (isset($arguments['tokens'])) {
            if (!is_array($arguments['tokens']) || !array_is_list($arguments['tokens'])) {
                throw new InvalidArgumentException("Argument 'tokens' must be a list of token names.");
            }
            $missing = array_diff($arguments['tokens'], array_keys($tokens));
            if ($missing) {
                throw new InvalidArgumentException('Unknown tokens: ' . implode(', ', $missing) . '. Available: ' . implode(', ', array_keys($tokens)) . '.');
            }
            $tokens = array_intersect_key($tokens, array_flip($arguments['tokens']));
        }
        return ['response_id' => $id, 'policy' => $cached['policy'], 'tokens' => $tokens];
    }

    private function profileList(): array
    {
        $profiles = [];
        foreach ($this->profileFactory->getProfileList() as $item) {
            $profiles[] = array_filter([
                'name' => $item['name'],
                'title' => $item['title'] ?? $item['name'],
                'description' => isset($item['description']) ? trim($item['description']) : null,
                'source' => $item['source'],
                'policy_count' => count($item['policies'] ?? []),
                'uri' => Resources::profileUri($item),
            ], fn ($v) => $v !== null && $v !== '');
        }
        usort($profiles, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        $links = array_map(fn ($p) => [
            'uri' => $p['uri'],
            'name' => $p['name'],
            'title' => $p['title'],
            'mimeType' => Resources::MIME_TYPE,
        ], $profiles);

        return ['data' => ['count' => count($profiles), 'profiles' => $profiles], 'links' => $links];
    }

    private function profileInfo(string $name): array
    {
        $item = $this->profileFactory->getProfileList()[$name] ?? null;
        $profile = $this->profileFactory->loadProfileByName($name);
        return $this->resources->profileInfo($profile, $item ?? ['uuid' => $profile->uuid, 'name' => $name]);
    }

    private function profileRun(array $arguments, ?ClientGateway $gateway): array
    {
        $profile = $this->profileFactory->loadProfileByName($this->string($arguments, 'profile_name'));
        if ($gateway === null) {
            return $this->audit($profile, $arguments);
        }

        $total = count($profile->policies) + count($profile->dependencies);
        $completed = 0;
        $listener = function (AuditResponse $response) use ($gateway, $total, &$completed) {
            // Error responses may be dispatched twice; progress must keep increasing.
            if ($completed >= $total) {
                return;
            }
            $gateway->progress(++$completed, $total, 'Audited ' . $response->policy->title);
        };
        $this->eventDispatcher->addListener('policy.audit.response', $listener);
        try {
            return $this->audit($profile, $arguments);
        } finally {
            $this->eventDispatcher->removeListener('policy.audit.response', $listener);
        }
    }

    private function targetTest(array $arguments): array
    {
        $reference = $this->string($arguments, 'target');
        try {
            $target = $this->loadTarget($arguments);
        } catch (Throwable $e) {
            return ['isError' => true, 'data' => [
                'valid' => false,
                'target' => $reference,
                'error' => $e->getMessage(),
                'error_type' => $e::class,
            ]];
        }
        return ['data' => [
            'valid' => true,
            'target' => $target->getTargetName(),
            'id' => $target->getId(),
            'uri' => $target->getUri(),
            'type' => $target::class,
        ]];
    }

    private function wrapperProfile(string $name, array $policies): Profile
    {
        return $this->profileFactory->create([
            'title' => 'Policy audit: ' . $name,
            'name' => '_policy_audit',
            'uuid' => '_policy_audit',
            'source' => 'mcp',
            'description' => 'Wrapper profile for MCP policy audits',
            'policies' => $policies,
        ]);
    }

    private function audit(Profile $profile, array $arguments): array
    {
        $target = $this->loadTarget($arguments);

        $timezone = new DateTimeZone($this->optionalString($arguments, 'reporting_timezone') ?? date_default_timezone_get());
        $profile->setReportingPeriod(
            new DateTime($this->optionalString($arguments, 'reporting_period_start') ?? date('Y-m-d H:00:00', strtotime('-24 hours')), $timezone),
            new DateTime($this->optionalString($arguments, 'reporting_period_end') ?? 'now', $timezone),
        );

        return $this->formatter->report($this->reportFactory->create($profile, $target));
    }

    private function loadTarget(array $arguments): TargetInterface
    {
        return $this->targetFactory->create($this->string($arguments, 'target'), $this->optionalString($arguments, 'uri'));
    }

    private function string(array $arguments, string $key): string
    {
        if (!isset($arguments[$key]) || !is_string($arguments[$key]) || $arguments[$key] === '') {
            throw new InvalidArgumentException("Argument '$key' is required and must be a string.");
        }
        return $arguments[$key];
    }

    private function optionalString(array $arguments, string $key): ?string
    {
        return isset($arguments[$key]) && $arguments[$key] !== '' ? $this->string($arguments, $key) : null;
    }

    private function object(array $arguments, string $key): array
    {
        if (!isset($arguments[$key]) || !is_array($arguments[$key]) || (!empty($arguments[$key]) && array_is_list($arguments[$key]))) {
            throw new InvalidArgumentException("Argument '$key' is required and must be an object.");
        }
        return $arguments[$key];
    }
}
