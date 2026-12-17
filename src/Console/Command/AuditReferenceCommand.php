<?php

namespace Drutiny\Console\Command;

use Drutiny\Helper\AuditReferenceMarkdown;
use Drutiny\Helper\GeneratedMarkdown;
use Drutiny\Mcp\AuditReference;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Filesystem\Path;

/**
 * Generates reference documentation for audit classes.
 */
#[AsCommand(name: 'audit:reference', description: 'Generate reference documentation for audit classes and their parameters')]
class AuditReferenceCommand extends DrutinyBaseCommand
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
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Output format: markdown or json.', 'markdown')
            ->addOption(
                'origin',
                null,
                InputOption::VALUE_REQUIRED,
                'Only include audit classes from files in this directory (excluding its vendor and tests directories), '
                    . 'e.g. "." for an extension\'s own classes.'
            )
            ->addOption(
                'update',
                null,
                InputOption::VALUE_REQUIRED,
                'Update the generated regions of this Markdown file instead of printing the reference. '
                    . 'Regions: ' . implode(', ', AuditReferenceMarkdown::REGIONS) . '.'
            )
            ->addOption(
                'pages',
                null,
                InputOption::VALUE_REQUIRED,
                'Write a page for each group of audit classes to this directory. '
                    . 'The audit-index region of the --update file links to them.'
            )
            ->addOption(
                'nav',
                null,
                InputOption::VALUE_REQUIRED,
                'Update the "# BEGIN GENERATED: ' . AuditReferenceMarkdown::NAV_REGION . '" region '
                    . 'of this mkdocs.yml with the --pages pages.'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $reference = $this->reference->build($input->getOption('origin'));
        $file = $input->getOption('update');
        $pages = $input->getOption('pages');
        $nav = $input->getOption('nav');

        if ($nav && !$pages) {
            throw new InvalidArgumentException('--nav requires --pages.');
        }

        if ($pages) {
            $pages = Path::canonicalize($pages);
            $command = AuditReferenceMarkdown::COMMAND . ' --pages';
            $rendered = $this->markdown->renderPages($reference);
            $deleted = GeneratedMarkdown::writePages($pages, $rendered, $command);
            $output->writeln(sprintf('Wrote %d pages to %s.', count($rendered), $pages));
            foreach ($deleted as $stale) {
                $output->writeln("Deleted $stale.");
            }
        }

        if ($nav) {
            $docsDir = $this->docsDir($nav);
            if (!Path::isBasePath($docsDir, Path::makeAbsolute($pages, getcwd()))) {
                throw new InvalidArgumentException("--pages must be inside the docs directory of $nav ($docsDir).");
            }
            $path = Path::makeRelative(Path::makeAbsolute($pages, getcwd()), $docsDir) . '/';
            GeneratedMarkdown::updateYamlRegion($nav, AuditReferenceMarkdown::NAV_REGION, $this->markdown->nav($reference, $path));
            $output->writeln("Updated the navigation in $nav.");
        }

        if ($file) {
            $pagesPath = $pages ? Path::makeRelative(Path::makeAbsolute($pages, getcwd()), Path::getDirectory(Path::makeAbsolute($file, getcwd()))) . '/' : null;
            $regions = GeneratedMarkdown::updateFile($file, $this->markdown->render($reference, $pagesPath), AuditReferenceMarkdown::COMMAND . ' --update');
            $output->writeln(sprintf('Updated %s: %s.', $file, implode(', ', $regions) ?: 'no regions found'));
        }

        if ($file || $pages) {
            return 0;
        }

        match ($input->getOption('format')) {
            'json' => $output->writeln(json_encode($reference, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            'markdown' => $output->writeln(implode("\n\n", $this->markdown->render($reference))),
            default => throw new InvalidArgumentException('Unknown format: ' . $input->getOption('format')),
        };
        return 0;
    }

    /**
     * The docs directory of an mkdocs.yml file.
     */
    protected function docsDir(string $mkdocs): string
    {
        if (!is_file($mkdocs)) {
            throw new InvalidArgumentException("$mkdocs does not exist.");
        }
        $docsDir = preg_match('/^docs_dir:\s*[\'"]?([^\'"\s#]+)/m', file_get_contents($mkdocs), $matches) ? $matches[1] : 'docs';
        return Path::makeAbsolute($docsDir, Path::getDirectory(Path::makeAbsolute($mkdocs, getcwd())));
    }
}
