<?php

namespace Drutiny\Audit\Drupal;

use Drutiny\Audit\AbstractAnalysis;
use Drutiny\Attribute\AuditDoc;

#[AuditDoc(
    description: 'Lists the PHP extensions loaded on the target.',
    group: 'Drupal',
    tokens: ['phpextensions'],
)]
class PhpExtensionAnalysis extends AbstractAnalysis
{
  /**
   * @inheritdoc
   */
    public function gather()
    {
        $phpext = $this->target->getService('drush')->runtime(function () {
            return get_loaded_extensions();
        });

        $this->set('phpextensions', $phpext);
    }
}
