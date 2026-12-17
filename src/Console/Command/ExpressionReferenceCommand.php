<?php

namespace Drutiny\Console\Command;

use Drutiny\Mcp\ExpressionReference;
use Drutiny\Twig\HelperType;
use Drutiny\Twig\ReferenceMarkdown;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Helper\TableSeparator;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Drutiny\Console\Style\DrutinyStyle;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lists the expression functions and Twig helpers available to policies.
 */
#[AsCommand(name: 'expression:reference', description: 'Display available functions, filters and tests for use in expressions')]
class ExpressionReferenceCommand extends DrutinyBaseCommand
{
    public function __construct(
        protected ExpressionReference $reference,
        protected ReferenceMarkdown $markdown,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Output format: table, json or markdown.', 'table')
            ->addOption(
                'origin',
                null,
                InputOption::VALUE_REQUIRED,
                'Only include definitions from files in this directory (excluding its vendor directory), '
                    . 'e.g. "." for an extension\'s own definitions.'
            )
            ->addOption(
                'update',
                null,
                InputOption::VALUE_REQUIRED,
                'Update the generated regions of this Markdown file instead of printing the reference. '
                    . 'Regions: ' . implode(', ', ReferenceMarkdown::REGIONS) . '.'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $reference = $this->reference->build($input->getOption('origin'));

        if ($file = $input->getOption('update')) {
            if (!is_file($file)) {
                throw new InvalidArgumentException("$file does not exist.");
            }
            $markdown = file_get_contents($file);
            $regions = array_filter(
                $this->markdown->render($reference),
                fn ($name) => str_contains($markdown, "<!-- BEGIN GENERATED: $name -->"),
                ARRAY_FILTER_USE_KEY
            );
            file_put_contents($file, $this->markdown->update($markdown, $regions));
            $output->writeln(sprintf('Updated %s: %s.', $file, implode(', ', array_keys($regions)) ?: 'no regions found'));
            return 0;
        }

        match ($input->getOption('format')) {
            'json' => $output->writeln(json_encode($reference, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            'markdown' => $output->writeln(implode("\n\n", $this->markdown->render($reference))),
            'table' => $this->table(new DrutinyStyle($input, $output), $reference),
            default => throw new InvalidArgumentException('Unknown format: ' . $input->getOption('format')),
        };
        return 0;
    }

    protected function table(SymfonyStyle $io, array $reference): void
    {
        $io->title('Expression reference');

        $rows = [];
        $namespace = null;
        foreach ($reference['expression_functions'] as $function) {
            $current = strtok($function['signature'], '.');
            if ($namespace !== null && $current !== $namespace) {
                $rows[] = new TableSeparator();
            }
            $namespace = $current;
            $rows[] = [$function['signature'], $function['return'], $function['description']];
        }
        $io->section('Expression functions');
        $io->table(['Function/Flag', 'Return type', 'Description'], $rows);

        foreach (HelperType::cases() as $type) {
            $helpers = $reference['drutiny_' . $type->value];
            if (empty($helpers)) {
                continue;
            }
            $io->section('Twig ' . $type->value);
            $io->table(['Usage', 'Description'], array_map(
                fn ($h) => [$h['signature'], $h['description'] . (isset($h['deprecated']) ? ' Deprecated: ' . $h['deprecated'] : '')],
                $helpers
            ));
        }

        if (isset($reference['twig_builtins'])) {
            $io->writeln('Twig also provides: ' . implode(', ', $reference['twig_builtins']['filters']) . ' filters; '
                . implode(', ', $reference['twig_builtins']['functions']) . ' functions; and '
                . implode(', ', $reference['twig_builtins']['tests']) . ' tests. See ' . $reference['twig_builtins']['documentation']);
        }
    }
}
