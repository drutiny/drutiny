<?php

namespace Drutiny\Console\Style;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Terminal;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * SymfonyStyle that wraps blocks at the terminal width.
 *
 * SymfonyStyle caps its line length at SymfonyStyle::MAX_LINE_LENGTH (120)
 * which hard-wraps messages even when the terminal is much wider.
 */
class DrutinyStyle extends SymfonyStyle
{
    public function __construct(
        private InputInterface $input,
        OutputInterface $output,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
        parent::__construct($input, $output, $dispatcher);

        $width = (new Terminal())->getWidth() ?: self::MAX_LINE_LENGTH;
        // lineLength is private to SymfonyStyle and has no setter.
        (new \ReflectionProperty(SymfonyStyle::class, 'lineLength'))
            ->setValue($this, $width - (int) (\DIRECTORY_SEPARATOR === '\\'));
    }

    public function getErrorStyle(): self
    {
        return new self($this->input, $this->getErrorOutput(), $this->dispatcher);
    }
}
