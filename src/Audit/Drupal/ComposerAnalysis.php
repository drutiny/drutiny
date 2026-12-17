<?php

namespace Drutiny\Audit\Drupal;

use Drutiny\Attribute\DataProvider;
use Drutiny\Audit\AbstractAnalysis;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;
use Drutiny\Attribute\AuditDoc;

/**
 * Adds the contents of composer.lock to the dataBag.
 */
#[AuditDoc(
    description: 'Reads the site\'s `composer.lock` file into tokens.',
    group: 'Drupal',
    tokens: ['has_composer_lock'],
)]
class ComposerAnalysis extends AbstractAnalysis
{


    #[DataProvider]
    public function gather()
    {

        try {
            $command = Process::fromShellCommandline('cat $DRUSH_ROOT/../composer.lock || cat $DRUSH_ROOT/composer.lock || echo "[]"');
            $composer_info = $this->target->execute($command, function ($output) {
                return json_decode($output, true);
            });
        } catch (ProcessFailedException $e) {
            $composer_info = [];
        }

        $this->set('has_composer_lock', is_array($composer_info) && !empty($composer_info));

        if (!is_array($composer_info)) {
            return;
        }

        foreach ($composer_info as $key => $value) {
            $this->set($key, $value);
        }
    }
}
