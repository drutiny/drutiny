<?php

namespace Drutiny\Mcp;

use Drutiny\AuditResponse\AuditResponse;
use Drutiny\Helper\Json;
use Drutiny\Policy;
use Drutiny\Policy\Compatibility\PolicyCompatibilityException;
use Drutiny\Report\Report;
use Psr\Log\LoggerInterface;
use Throwable;
use Twig\Environment;

/**
 * Converts Drutiny objects into JSON friendly arrays for MCP clients.
 */
class ResultFormatter
{
    public function __construct(
        protected Environment $twig,
        protected LoggerInterface $logger,
    ) {
    }

    public function policy(Policy $policy, ?array $listItem = null): array
    {
        $info = [
            'uri' => Resources::policyUri($listItem ?? ['uuid' => $policy->uuid, 'name' => $policy->name]),
            'audit_uri' => Resources::auditUri($policy->class),
            'policy' => $policy->export(),
        ];
        try {
            $policy->isCompatible();
        } catch (PolicyCompatibilityException $e) {
            $info['compatibility_warning'] = $e->getMessage();
        }
        return $info;
    }

    public function report(Report $report): array
    {
        $results = [];
        $totals = [];
        foreach ($report->results as $response) {
            if ($response->state->isIrrelevant()) {
                continue;
            }
            $results[] = $this->response($response);
            $totals[$response->getType()] = ($totals[$response->getType()] ?? 0) + 1;
        }

        return [
            'profile' => $report->profile->name,
            'title' => $report->profile->title,
            'target' => $report->target->getTargetName(),
            'uri' => $report->uri,
            'type' => $report->type->value,
            'successful' => $report->successful,
            'severity' => $report->severity->value,
            'reporting_period' => [
                'start' => $report->reportingPeriodStart->format('c'),
                'end' => $report->reportingPeriodEnd->format('c'),
            ],
            'totals' => $totals,
            'results' => $results,
        ];
    }

    public function response(AuditResponse $response): array
    {
        $policy = $response->policy;
        $state = $response->state;
        $tokens = $response->tokens;
        unset($tokens['chart']);

        $result = [
            'policy' => $policy->name,
            'title' => $policy->title,
            'outcome' => $response->getType(),
            'state_description' => $state->getDescription(),
            'severity' => $policy->severity->value,
        ];

        if ($state->hasError() || $state->isNotApplicable()) {
            $result['exception'] = $response->getExceptionMessage();
            $result['exception_type'] = $tokens['exception_type'] ?? null;
        } elseif ($state->isFailure()) {
            $result['message'] = $this->render($policy->failure, $tokens);
            $result['remediation'] = $this->render($policy->remediation, $tokens);
        } else {
            $result['message'] = $this->render($policy->success, $tokens);
        }

        if ($state->hasWarning()) {
            $result['warning'] = $this->render($policy->warning ?? '', $tokens);
        }

        $result['tokens'] = Json::extract($tokens);
        return array_filter($result, fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Render a policy messaging field against audit response tokens.
     */
    private function render(string $template, array $tokens): string
    {
        if (trim($template) === '') {
            return '';
        }
        try {
            return trim($this->twig->createTemplate($template)->render($tokens));
        } catch (Throwable $e) {
            $this->logger->warning('Failed to render policy messaging: ' . $e->getMessage());
            return $template;
        }
    }
}
