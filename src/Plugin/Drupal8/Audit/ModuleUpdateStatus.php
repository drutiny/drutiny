<?php

namespace Drutiny\Plugin\Drupal8\Audit  ;

use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Annotation\Token;
use Drutiny\Driver\DrushFormatException;
use Drutiny\Attribute\AuditDoc;

/**
 * Look for modules with available updates.
 * @Token(
 *  name = "updates",
 *  type = "array",
 *  description = "Description of module updates available."
 * )
 */
#[AuditDoc(
    description: 'Runs `drush pm:security` to look for modules with security updates. Fails if there are any.',
    group: 'Drupal 8 and later',
    tokens: ['updates'],
)]
class ModuleUpdateStatus extends Audit
{

  /**
   * @inheritdoc
   */
    public function audit(Sandbox $sandbox)
    {
        try {
            $output = $this->target->getService('drush')->pmSecurity('--format=json')->run(fn ($output) => json_decode($output, true));
        } catch (DrushFormatException $e) {
            if (!$output = json_decode($e->getOutput(), true)) {
                throw $e;
            }
        }

        $sandbox->setParameter('updates', array_values($output));

        if (empty($output)) {
            return true;
        }

      // Just normal updates available.
        return false;
    }
}
