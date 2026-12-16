<?php

namespace Drutiny\Audit\Drupal;

use Drutiny\Audit\AbstractAnalysis;
use Drutiny\Attribute\AuditDoc;

#[AuditDoc(
    description: 'Reads the PHP environment variables on the target.',
    group: 'Drupal',
    tokens: ['environment_variables'],
)]
class PhpEnvironmentVariableAnalysis extends AbstractAnalysis
{
  /**
   * @inheritdoc
   */
    public function gather()
    {

        $env_vars = $this->target->getService('drush')->runtime(function () {
            return getenv();
        });

        $this->set('environment_variables', $env_vars);
    }
}
