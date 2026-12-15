<?php

namespace Drutiny\JUnit\Format;

use Drutiny\Attribute\AsFormat;
use Drutiny\Report\FilesystemFormatInterface;
use Drutiny\Report\Format\FilesystemFormat;
use Drutiny\Report\RenderedReport;
use Drutiny\Report\Report;
use Llaumgui\JunitXml\JunitXmlTestSuites;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Twig\Environment;

#[AsFormat(
    name: 'junit',
    extension: 'xml'
)]
class JUnit extends FilesystemFormat implements FilesystemFormatInterface
{
    protected JunitXmlTestSuites $testSuite;

    public function __construct(
        protected Environment $twig,
        OutputInterface $output,
        LoggerInterface $logger
    ) {
        parent::__construct($output, $logger);
    }

    protected function configure()
    {
        $this->testSuite = new JunitXmlTestSuites('Test results');
    }

    /**
     * {@inheritdoc}
     */
    public function render(Report $report):iterable
    {
        $suite = $this->testSuite->addTestSuite($report->profile->title);

        foreach ($report->results as $response) {
            $policy = $response->policy;

            $test = $suite->addTest($policy->title);
            $test->incAssertions();

            switch ($response->getType()) {
                case 'not-applicable':
                    $test->addSkipped($policy->title . ': Not applicable.');
                    break;

                case 'error':
                    $test->addError($policy->title . strtr(': exception', $response->getTokens()));
                    // fall through to record a failure as well.

                case 'failure':
                    $test->addFailure($this->twig->createTemplate($policy->failure)->render($response->getTokens()));
                    break;
            }

            $test->finish();
        }
        $suite->finish();

        $this->buffer->write($this->testSuite->getXml());

        yield new RenderedReport(
            ($this->namespace ?? $report->getName()),
            $this->buffer
        );
    }
}
