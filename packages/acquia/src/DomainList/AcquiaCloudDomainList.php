<?php

namespace Drutiny\Acquia\DomainList;

use Drutiny\DomainList\AbstractDomainList;
use Drutiny\Target\TargetInterface;
use Symfony\Component\Console\Input\InputOption;

class AcquiaCloudDomainList extends AbstractDomainList {

  /**
   * {@inheritdoc}
   */
  public function configure(): void  {
      $this->addOption('multisite', 'Set to true to load domains as a multisite config.');
  }

  /**
   * {@inheritdoc}
   */
  public function getInputOptions(): array
  {
      $options = [];
      foreach ($this->getOptionsDefinitions() ?? [] as $name => $description) {
          $options[] = new InputOption(name: $name, description: $description, mode: InputOption::VALUE_OPTIONAL);
      }
      return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function getDomains(TargetInterface $target, array $options = []):array
  {
    // Do not allow wildcards as they don't work with Drush.
    return array_filter($target->getProperty('acquia.cloud.environment.domains'), function ($domain) {
      return strpos($domain, '*') === FALSE;
    });
  }
}

 ?>
