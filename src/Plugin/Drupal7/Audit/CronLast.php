<?php

namespace Drutiny\Plugin\Drupal7\Audit;

use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Driver\DrushFormatException;
use Drutiny\Attribute\AuditDoc;

/**
 * Check a configuration is set correctly.
 */
#[AuditDoc(
    description: 'Check a configuration is set correctly.',
    group: 'Drupal 7',
    tokens: ['cron_last'],
)]
class CronLast extends Audit
{

  /**
   * @inheritDoc
   */
    public function audit(Sandbox $sandbox)
    {

        try {
            $vars = $this->target->getService('drush')->variableGet(['format' => 'json'])->run(fn ($output) => json_decode($output, true));

            if (!isset($vars['cron_last'])) {
                  return false;
            }

            $this->set('cron_last', date('l jS \of F Y h:i:s A', $vars['cron_last']));

            $time_diff = time() - $vars['cron_last'];
          // Fail if cron hasn't run in the last 24 hours.

            if ($time_diff > 86400) {
                return false;
            }
            return true;
        } catch (DrushFormatException $e) {
            return Audit::ERROR;
        }
    }
}
