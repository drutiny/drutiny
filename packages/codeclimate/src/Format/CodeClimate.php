<?php

namespace Drutiny\CodeClimate\Format;

use Drutiny\Assessment;
use Drutiny\Attribute\AsFormat;
use Drutiny\Report\FilesystemFormatInterface;
use Drutiny\Report\Format\FilesystemFormat;
use Drutiny\Report\RenderedReport;
use Drutiny\Report\Report;
use Drutiny\Report\Twig\Helper;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Twig\Environment;

/**
 * Format Drutiny report results in the Code Climate Engine Specification.
 *
 * @see https://github.com/codeclimate/platform/blob/master/spec/analyzers/SPEC.md
 */
#[AsFormat(
    name: 'codeclimate',
    extension: 'json'
)]
class CodeClimate extends FilesystemFormat implements FilesystemFormatInterface
{
    // Map Drutiny severity to Code Climate Engine Spec severity.
    protected array $severityMap = [
        'none' => 'info',
        'low' => 'minor',
        'normal' => 'minor',
        'high' => 'major',
        'critical' => 'critical',
    ];

    // List of supported categories.
    protected array $categories = [
        'Bug Risk',
        'Clarity',
        'Compatibility',
        'Complexity',
        'Duplication',
        'Performance',
        'Security',
        'Style',
    ];

    public function __construct(
        protected Environment $twig,
        OutputInterface $output,
        LoggerInterface $logger
    ) {
        parent::__construct($output, $logger);
    }

    /**
     * {@inheritdoc}
     */
    protected function configure()
    {
        // Code Climate supports markdown for content rendering.
        $this->twig->addGlobal('ext', 'md');
    }

    /**
     * {@inheritdoc}
     */
    public function render(Report $report):iterable
    {
        $assessment = new Assessment($report);
        $issues = [];

        foreach ($report->results as $response) {
            $policy = $response->policy;
            $tokens = $response->getTokens();

            // Policy tags are Tag value objects; reduce them to their names.
            $tags = array_map(fn ($tag) => is_object($tag) ? $tag->name : $tag, $policy->tags ?? []);

            // Following spec format. @see https://github.com/codeclimate/platform/blob/master/spec/analyzers/SPEC.md#data-types
            $issues[] = [
                "type" => "issue",
                "check_name" => $policy->title,
                "description" => $policy->description,
                "content" => ["body" => Helper::renderAuditReponse($this->twig, $response, $assessment)],
                "categories" => array_values(array_intersect($this->categories, $tags)),
                // Allow a policy or audit to define a location. Otherwise use the
                // target URI as this field is mandatory.
                "location" => $tokens['location'] ?? $report->uri,
                "severity" => in_array($response->getType(), ['notice', 'data']) ? 'info' : ($this->severityMap[$response->getSeverity()] ?? 'info'),
                "fingerprint" => hash('sha256', json_encode($response->export())),
            ];
        }

        $this->buffer->write(json_encode($issues));

        yield new RenderedReport(
            'codeclimate-' . ($this->namespace ?? $report->getName()),
            $this->buffer
        );
    }
}
