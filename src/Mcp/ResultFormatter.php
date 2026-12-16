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
        protected AuditResponseCache $cache,
        protected LoggerInterface $logger,
    ) {
    }

    public function policy(Policy $policy, ?array $listItem = null): array
    {
        $export = $policy->export();
        // Sources use uri for their own location (e.g. a file path), which
        // would be confused with the policy:// resource URI.
        $location = $export['uri'] ?? null;
        unset($export['uri']);
        $info = [
            'uri' => Resources::policyUri($listItem ?? ['uuid' => $policy->uuid, 'name' => $policy->name]),
            'audit_uri' => Resources::auditUri($policy->class),
            'source' => $policy->source,
            'location' => $location,
            'policy' => $export,
        ];
        $info = array_filter($info, fn ($v) => $v !== null && $v !== '');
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
        // Stack traces and source locations don't help MCP clients.
        unset($tokens['chart'], $tokens['trace'], $tokens['file'], $tokens['line']);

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
            if ($state->isNotApplicable() && $result['exception'] === '') {
                $result['reason'] = $tokens['not_applicable_reason'] ?? null;
            }
            if (str_starts_with($result['exception_type'] ?? '', 'Twig\\Error\\')) {
                $result['hint'] = 'Check the expression syntax. Use the expressionReference tool (or the '
                    . Resources::EXPRESSION_REFERENCE . ' resource) to list the available functions, filters and variables.';
            }
        } elseif ($state->isFailure()) {
            $result['message'] = $this->render($policy->failure, $tokens);
            $result['remediation'] = $this->render($policy->remediation, $tokens);
        } else {
            $result['message'] = $this->render($policy->success, $tokens);
        }

        if ($state->hasWarning()) {
            $result['warning'] = $this->render($policy->warning ?? '', $tokens);
        }

        // Tokens can be large, so they are cached and fetched on demand.
        $tokens = Json::extract($tokens);
        $result['response_id'] = $this->cache->set($policy->name, $tokens);
        $result['token_keys'] = array_keys($tokens);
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
