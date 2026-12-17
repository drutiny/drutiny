<?php

namespace Drutiny\Report\Store;

use Drutiny\Attribute\AsStore;
use Drutiny\Report\FilesystemFormatInterface;
use Drutiny\Report\FormatInterface;
use Drutiny\Report\RenderedReport;
use Drutiny\Report\Report;
use GuzzleHttp\Psr7\Uri;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Output\StreamOutput;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AsStore(name: 'fs')]
#[AutoconfigureTag('store')]
class FilesystemStore implements StoreInterface
{

    public function __construct(protected LoggerInterface $logger)
    {
    }

    /**
     * {@inheritdoc}
     */
    public function store(RenderedReport $render, FormatInterface $format, Report $report): Uri
    {
        $ext = 'raw';
        $directory = '';

        if ($format instanceof FilesystemFormatInterface) {
            $ext = $format->getExtension();
            $directory = $format->getWriteableDirectory();
        }

        if ($directory !== '' && !is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new \RuntimeException("Unable to create report directory: $directory");
        }

        $filepath = $directory . '/' . $render->name . '.' . $ext;

        $handle = @fopen($filepath, 'w');
        if ($handle === false) {
            throw new \RuntimeException("Unable to open $filepath for writing.");
        }

        $stream = new StreamOutput($handle);
        $stream->write((string) $render);
      
        $this->logger->info("Written $filepath.");

        if (str_starts_with($filepath, getcwd())) {
            $filepath = substr($filepath, strlen(getcwd()) + 1);
        }

        return new Uri($filepath);
    }
}
