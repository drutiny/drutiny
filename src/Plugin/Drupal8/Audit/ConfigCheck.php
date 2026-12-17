<?php

namespace Drutiny\Plugin\Drupal8\Audit;

use Drutiny\Attribute\Parameter;
use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Audit\AbstractComparison;
use Drutiny\Attribute\AuditDoc;

/**
 * Check a configuration is set correctly.
 */
#[AuditDoc(
    description: 'Check a configuration is set correctly.',
    group: 'Drupal 8 and later',
    tokens: ['reading'],
)]
class ConfigCheck extends AbstractComparison
{


    public function configure():void
    {
           $this->addParameter(
               'collection',
               Parameter::OPTIONAL,
               'The collection the config belongs to.',
           );
        $this->addParameter(
            'key',
            Parameter::OPTIONAL,
            'The key the config belongs to.',
        );
        $this->addParameter(
            'value',
            Parameter::OPTIONAL,
            'The value to compare against the retrived value.',
        );
        $this->addParameter(
            'comp_type',
            Parameter::OPTIONAL,
            'The type of comparison to conduct. Defaults to equals. See Drutiny\Audit\AbstractComparison',
        );
        $this->setDeprecated();
    }

  /**
   * @inheritDoc
   */
    public function audit(Sandbox $sandbox)
    {
        $collection = $this->getParameter('collection');
        $key = $this->getParameter('key');
        $value = $this->getParameter('value');

        $config = $this->target->getService('drush')
            ->configGet($collection, $key, ['format' => 'json', 'include-overridden' => true])
            ->run(fn ($output) => json_decode($output, true));
        $reading = $config[$collection . ':' . $key];

        $this->set('reading', $reading);

        return $this->compare($reading, $value, $sandbox);
    }
}
