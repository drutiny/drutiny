<?php

namespace Drutiny\Plugin\Drupal8\Audit;

use Drutiny\Sandbox\Sandbox;
use Drutiny\Driver\DrushFormatException;
use Drutiny\Attribute\AuditDoc;

/**
 * Check a purge plugin exists.
 */
#[AuditDoc(
    description: 'Check a purge plugin exists.',
    group: 'Drupal 8 and later',
)]
class PurgePluginNotExists extends PurgePluginExists
{

  /**
   * @inheritDoc
   */
    public function audit(Sandbox $sandbox)
    {
        return !parent::audit($sandbox);
    }
}
