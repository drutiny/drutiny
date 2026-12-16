<?php

namespace Drutiny\Plugin\Drupal8\Audit;

use Drutiny\Attribute\Parameter;
use Drutiny\Audit;
use Drutiny\Helper\TextCleaner;
use Drutiny\Sandbox\Sandbox;

/**
 * Check a purge plugin exists.
 */
class PurgePluginExists extends Audit
{

    public function configure():void
    {
         $this->addParameter(
             'plugin',
             Parameter::OPTIONAL,
             'The plugins to check exists',
         );
    }

    /**
     * {@inheritDoc}
     */
    public function audit(Sandbox $sandbox)
    {
        $plugin_name = $this->getParameter('plugin');

        try {
            $config = $this->target->getService('drush')->configGet('purge.plugins', [
                'format' => 'json',
                'include-overridden' => true,
              ])->run(function ($output) {
                return TextCleaner::decodeDirtyJson($output);
              });
            $plugins = $config['purgers'];

            foreach ($plugins as $plugin) {
                if ($plugin['plugin_id'] == $plugin_name) {
                    return true;
                }
            }
        } catch (\Exception $e) {
            $this->set('exception', $e->getMessage());
        }

        return false;
    }
}
