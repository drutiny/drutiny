<?php

namespace Drutiny\Console\Command;

use Drutiny\Helper\AuditReferenceMarkdown;
use Drutiny\Mcp\AuditReference;
use Drutiny\Report\Format\Markdown;
use Drutiny\Report\Format\TerminalMarkdownRenderer;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Shows the documentation of an audit class: what it does, the parameters
 * it accepts and the tokens it sets.
 */
#[AsCommand(name: 'audit:info', description: 'Show the documentation, parameters and tokens of an audit class.')]
class AuditInfoCommand extends Command
{
    public function __construct(
        protected AuditReference $reference,
        protected AuditReferenceMarkdown $markdown,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('audit', InputArgument::REQUIRED, 'The name of the audit class to display info about.')
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Output format: text, markdown or json.', 'text');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $class = ltrim($input->getArgument('audit'), '\\');
        $audit = $this->reference->describe($class)
            ?? throw new InvalidArgumentException("$class is not an available audit class. Run audit:list to see the audit classes available.");

        $format = $input->getOption('format');
        if ($format === 'json') {
            $output->writeln(json_encode($audit, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            return 0;
        }

        $markdown = $this->markdown->renderAudit($audit, 1, true);
        match ($format) {
            'markdown' => $output->writeln($markdown, OutputInterface::OUTPUT_RAW),
            'text' => $output->writeln(TerminalMarkdownRenderer::render(OutputFormatter::escape(Markdown::formatTables($markdown)))),
            default => throw new InvalidArgumentException("Unknown format: $format"),
        };
        return 0;
    }
}
