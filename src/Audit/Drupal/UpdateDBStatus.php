<?php

namespace Drutiny\Audit\Drupal;

use Drutiny\Attribute\DataProvider;
use Drutiny\Attribute\Version;
use Drutiny\Audit\AbstractAnalysis;
use Drutiny\Helper\TextCleaner;
use Drutiny\Attribute\AuditDoc;

/**
 * Ensure all module updates have been applied.
 */
#[Version('2.0')]
#[AuditDoc(
    description: 'Lists pending database updates.',
    group: 'Drupal',
    tokens: ['updates'],
)]
class UpdateDBStatus extends AbstractAnalysis
{
    #[DataProvider]
    public function getUpdateStatus()
    {
        $updates = $this->target->getService('drush')->updatedbStatus(['format' => 'json'])->run(function ($output) {
            return TextCleaner::decodeDirtyJson($output);
        });
        $this->set('updates', $updates);
    }
}
