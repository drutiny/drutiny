<?php

namespace Drutiny\Console\Command;

use Drutiny\LanguageManager;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputInterface;

/**
 * Adds a --language option to policy and profile commands.
 *
 * Using classes must inject LanguageManager $languageManager through their
 * constructor and call initLanguage() at the start of execute().
 */
trait LanguageCommandTrait
{
    protected LanguageManager $languageManager;
    
    /**
     * @inheritdoc
     */
    protected function configureLanguage()
    {
        $this
        ->addOption(
            'language',
            '',
            InputOption::VALUE_OPTIONAL,
            'Define which language to use for policies and profiles.',
            $this->languageManager->getDefaultLanguage()
        );
    }

    protected function initLanguage(InputInterface $input)
    {
      // Set global language used by policy/profile sources.
        $this->languageManager->setLanguage($input->getOption('language'));
    }
}
