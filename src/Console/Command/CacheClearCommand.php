<?php

namespace Drutiny\Console\Command;

use Drutiny\CacheFactory;
use Drutiny\Settings;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'cache:clear', description: 'Clear the Drutiny cache')]
class CacheClearCommand extends Command
{
    public function __construct(
        private CacheFactory $cacheFactory,
        private Settings $settings,
    ) {
        parent::__construct();
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this
        ->addOption(
            'cid',
            null,
            InputOption::VALUE_OPTIONAL,
            'The cache ID to purge from cache.'
        )
        ->addOption(
            'twig-only',
            't',
            InputOption::VALUE_NONE,
            'Purge the '
        )
        ->addOption(
            'include-source-cache',
            's',
            InputOption::VALUE_NONE,
            'Clear policy and profile source caches also.'
        )
        ;
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $registry = $this->settings->get('cache.registry');
        $registry = $input->getOption('include-source-cache') ? array_merge($registry, $this->settings->get('source.cache.registry')) : $registry;
        $registry = $input->getOption('twig-only') ? [] : $registry;

        global $kernel;

        // Rebuild kernel caches which are not stored in cache registry.
        register_shutdown_function(function () use ($kernel) {
            $kernel->refresh();
        });

        $status = static::SUCCESS;

        $dir = $this->settings->get('twig.cache');
        if (!file_exists($dir)) {
            $io->comment('Cache is already cleared: ' . $dir);
        } else {
            if (!is_writable($dir)) {
                $io->error(sprintf('Cannot clear cache: %s is not writable.', $dir));
                $status = static::FAILURE;
            }
            exec(sprintf('rm -rf %s', $dir), $output, $status);
            $io->success('Cache is cleared: ' . $dir);
        }

        if ($input->getOption('twig-only')) {
            return $status;
        }

        $this->cacheFactory->clearAll();

        foreach ($this->cacheFactory->caches as $cid) {
            $io->success($cid . ' is cleared.');
        }

        return $status;
    }
}
