<?php

namespace Drutiny\Plugin\Drupal8\Audit;

use Drutiny\Attribute\Parameter;
use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;

/**
 * Generic module is disabled check.
 */
class ModuleDisabled extends Audit
{


    public function configure():void
    {
           $this->addParameter(
               'module',
               Parameter::OPTIONAL,
               'The module to check is enabled.',
           );
           $this->setDeprecated();
    }

  /**
   *
   */
    public function audit(Sandbox $sandbox)
    {

        $module = $this->getParameter('module');

        try {
            $info = $this->target->getService('drush')->pmList(['format' => 'json'])->run(fn ($output) => json_decode($output, true));
        } catch (\Exception $e) {
            return strpos($e->getProcess()->getOutput(), $module . ' was not found.') !== false;
        }

        if (!isset($info[$module])) {
            return true;
        }

        $status = strtolower($info[$module]['status']);

        return ($status != 'enabled');
    }
}
