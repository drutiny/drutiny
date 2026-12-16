<?php

namespace Drutiny\AuditResponse;

use DateTime;
use Drutiny\Policy;
use Drutiny\Attribute\ArrayType;
use Drutiny\Entity\ExportableInterface;
use Drutiny\Policy\PolicyType;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

/**
 * Class AuditResponse.
 *
 * @package Drutiny\AuditResponse
 */
#[Autoconfigure(autowire: false)  ]
class AuditResponse implements ExportableInterface
{
    #[ArrayType('keyed')]
    public readonly array $tokens;
    public function __construct(
        public readonly Policy $policy,
        public readonly State $state,
        array $tokens = [],
        public readonly ?int $timestamp = null,
        public readonly ?int $timing = null
    ) {
      // Ensure the state passed matches a compatible state with the policy type.
        if ($state != $state->withPolicyType($policy->type)) {
            throw new AuditResponseException("Cannot accept state {$state->name} for policy of type 'data': {$policy->name}");
        }

        $tokens['chart'] = $policy->chart;
        $this->tokens = $tokens;
    }

    /**
     * Get the exception message if present.
     */
    public function getExceptionMessage():string
    {
        return isset($this->tokens['exception']) ? $this->tokens['exception'] : '';
    }

    /**
     * Get the type of response based on policy type and audit response.
     */
    public function getType():string
    {
        $type = str_replace('_', '-', strtolower($this->state->name));
        return match ($type) {
            'warning-fail' => 'failure',
            default => $type
        };
    }

    public function getSeverity():string
    {
        return $this->policy->severity->value;
    }

    public function getSeverityCode():int
    {
        return $this->policy->severity->getWeight();
    }

    /**
     * {@inheritdoc}
     */
    public function export():array
    {
        return [
        'policy' => $this->policy->name,
        'status' => $this->state->isSuccessful(),
        'is_notice' => $this->state->isNotice(),
        'has_warning' => $this->state->hasWarning(),
        'has_error' => $this->state->hasError(),
        'is_not_applicable' => $this->state->isNotApplicable(),
        'type' => $this->getType(),
        'severity' => $this->getSeverity(),
        'severity_code' => $this->getSeverityCode(),
        'exception' => $this->getExceptionMessage(),
        'tokens' => $this->tokens,
        'state' => $this->state,
        ];
    }
}
