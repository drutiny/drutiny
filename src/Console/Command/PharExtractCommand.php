<?php

namespace Drutiny\Console\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Drutiny\Settings;
use Phar;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Self update command.
 */
#[AsCommand(name: 'phar-extract', description: 'Extract phar release file.', hidden: true)]
class PharExtractCommand extends DrutinyBaseCommand
{
    public function __construct(protected Settings $settings, protected LoggerInterface $logger)
    {
        parent::__construct();
    }

    /**
     * {@inheritdoc}
     */
    public function isEnabled(): bool
    {
        return !empty(Phar::running());
    }

    /**
     * {@inheritdoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $release_dir = $this->settings->get('drutiny_releases_dir');
        $version = $this->getApplication()->getVersion();
        $extraction_location = "$release_dir/$version";
        $fs = new Filesystem;
        $release_bin = $this->findReleaseBin($extraction_location);

        // Release previously extracted we can passthru to it.
        if ($fs->exists($release_bin)) {
            return $this->callExtracted($release_bin);
        }

        if ($fs->exists($extraction_location)) {
            $io->error("$version already exists at $extraction_location but doesn't have a known callable drutiny bin. Expecting $release_bin.");
            return 1;
        }

        $fs->mkdir($extraction_location);

        $phar = new Phar(Phar::running());
        $phar->extractTo($extraction_location);
        $io->success("$version extracted to $extraction_location.");

        $release_bin = $this->findReleaseBin($extraction_location);
        if (!$fs->exists($release_bin)) {
            $io->error("Cannot find drutiny bin in release. Expecting $release_bin.");
            return 2;
        }

        $bin = $this->settings->get('drutiny_release_bin');
        $bin_dir = dirname($bin);
        $fs->mkdir($bin_dir);

        if ($fs->exists($bin)) {
            unlink($bin);
        }
        if (symlink($release_bin, $bin)) {
            $io->success("$version is now accessible from $bin. ");
        }

        return $this->callExtracted($bin);
    }

    /**
     * Find the drutiny bin in a release.
     *
     * Tools built on Drutiny expose it via vendor/bin; a release of
     * drutiny/drutiny itself has it at bin/drutiny.
     */
    protected function findReleaseBin(string $extraction_location): string
    {
        foreach (['vendor/bin/drutiny', 'bin/drutiny'] as $path) {
            if (file_exists("$extraction_location/$path")) {
                return "$extraction_location/$path";
            }
        }
        return "$extraction_location/vendor/bin/drutiny";
    }

    protected function callExtracted($bin):int
    {
        $args = $_SERVER['argv'];
        $args[0] = $bin;
        $process = new Process($args);
        $process->setTty(Process::isTtySupported());
        $process->setPty(Process::isPtySupported());
        $process->setTimeout(null);
        $this->logger
            ->withName('phar-launcher')
            ->info(Phar::running() . ' calling ' . $process->getCommandLine());
        return $process->run(fn ($type, $buffer) => fwrite($type === Process::ERR ? STDERR : STDOUT, $buffer));
    }
}
