<?php

namespace Drutiny\Plugin\Drupal8\Audit;

use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Attribute\AuditDoc;

/**
 * Check a configuration is set correctly.
 */
#[AuditDoc(
    description: 'Check a configuration is set correctly.',
    group: 'Drupal 8 and later',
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
            $last = $this->target->getService('drush')->stateGet('system.cron_last', ['format' => 'json'])->run(fn ($output) => json_decode($output, true));
            $last = is_array($last) ? $last['system.cron_last'] : $last;
        } catch (DrushFormatException $e) {
            return false;
        }

        if (empty($last)) {
            return false;
        }

        $this->set('cron_last', date('l jS \of F Y h:i:s A', $last));

        $time_diff = time() - $last;
        // Fail if cron hasn't run in the last 24 hours.
        if ($time_diff > 86400) {
            return false;
        }
        return true;
    }
}
