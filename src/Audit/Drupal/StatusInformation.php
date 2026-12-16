<?php

namespace Drutiny\Audit\Drupal;

use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Attribute\AuditDoc;

/**
 * Drush Status Information
 */
#[AuditDoc(
    description: 'Reports `drush status` information.',
    group: 'Drupal',
)]
class StatusInformation extends Audit
{
    /**
     * {@inheritdoc}
     */
    public function configure():void
    {
        $this->setDeprecated("Use AbstractAnalysis and evaluate drush target status information.");
    }

    /**
     * {@inheritdoc}
     */
    public function audit(Sandbox $sandbox)
    {
        $stat = $this->target->getService('drush')->status(['format' => 'json'])->run(fn ($output) => json_decode($output, true));
        $sandbox->setParameter('status', $stat);

        return Audit::NOTICE;
    }
}
