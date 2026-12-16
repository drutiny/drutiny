<?php

namespace Drutiny\Plugin\Drupal7\Audit;

use Drutiny\Audit;
use Drutiny\Policy\Dependency;
use Drutiny\Sandbox\Sandbox;
use Symfony\Component\Yaml\Yaml;
use Symfony\Component\Process\Process;
use Drutiny\Attribute\AuditDoc;

/**
 * Duplicate modules.
 */
#[Dependency('Drupal.isVersion7', Dependency::ON_FAIL_OMIT)]
#[AuditDoc(
    description: 'Duplicate modules.',
    group: 'Drupal 7',
    tokens: ['modules'],
)]
class DuplicateModules extends Audit
{

  /**
   * @inheritdoc
   */
    public function audit(Sandbox $sandbox)
    {
        $config = $this->target->getService('drush')->status(['format' => 'json'])->run(fn ($output) => json_decode($output, true));
        $docroot = $config['root'];

        $command = <<<CMD
find $docroot -name '*.module' -type f |\
grep -Ev 'drupal_system_listing_(in)?compatible_test' |\
grep -oe '[^/]*\.module' | grep -Ev '^\.module' | cut -d'.' -f1 | sort |\
uniq -c | sort -nr | awk '{print $2": "$1}'
CMD;

        $output = $this->target->execute(Process::fromShellCommandline($command));
        $duplicateModules = array_filter(Yaml::parse($output), function ($count) {
            return $count > 1;
        });

        $modules = [];
        foreach ($duplicateModules as $module => $count) {
            $modules[] = [
            'module' => $module,
            'count' => $count,
            ];
        }

        $this->set('modules', $modules);
        return count($modules) === 0;
    }
}
