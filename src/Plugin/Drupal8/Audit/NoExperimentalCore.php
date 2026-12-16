<?php

namespace Drutiny\Plugin\Drupal8\Audit;

use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;

/**
 * Generic module is disabled check.
 */
class NoExperimentalCore extends Audit
{

  /**
   *
   */
    public function audit(Sandbox $sandbox)
    {

        $info = $this->target->getService('drush')->pmList(['format' => 'json', 'status' => 'Enabled', 'core' => true])->run(fn ($output) => json_decode($output, true));

        $info = array_filter($info, function ($package) {
            return strpos(strtolower($package['package']), 'experimental') !== false;
        });

        if (empty($info)) {
            return true;
        }

        foreach ($info as &$module) {
            $module['name'] = $module['name'] ?? $module['display_name'];
        }

        $this->set('modules', array_values($info));
        return false;
    }
}
