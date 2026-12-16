<?php

namespace Drutiny\Plugin\Drupal8\Audit;

use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Driver\DrushFormatException;
use Drutiny\Attribute\AuditDoc;

/**
 *  Cron last run.
 */
#[AuditDoc(
    description: 'Cron last run.',
    group: 'Drupal 8 and later',
    tokens: ['enabled_paths', 'unused_modules', 'unused_modules_info'],
)]
class UnusedModules extends Audit
{

  /**
   *
   */
    public function audit(Sandbox $sandbox)
    {

        try {
            $list = $this->target->getService('drush')->pmList(['format' => 'json', 'no-core' => true])->run(fn ($output) => json_decode($output, true));
        } catch (DrushFormatException $e) {
            return false;
        }

        $root = $this->target->getProperty('drush.root');

        $filepaths = $this->target
        ->run('find  $DRUSH_ROOT/modules -name \*.info.yml', function ($output) use ($root) {
            $lines = array_map('trim', explode(PHP_EOL, $output));
            array_walk($lines, function (&$line) use ($root) {
                $line = str_replace($root.'/', '', $line);
            });
            return $lines;
        });

        foreach ($list as $name => &$info) {
            $filename = $name . '.info.yml';
            $modules = array_filter($filepaths, function ($path) use ($filename) {
                return strpos($path, $filename) !== false;
            });
            $info['filepath'] = reset($modules);

            if (empty($info['filepath'])) {
                unset($list[$name]);
                continue;
            }
            $info['name'] = $name;
        }

        $enabled_paths = array_filter(array_map(function ($info) {
            return $info['status'] == 'Enabled' ? dirname($info['filepath']) : false;
        }, $list));

        $unused = array_filter($list, function ($info) use ($enabled_paths) {
            if ($info['status'] == 'Enabled') {
                return false;
            }
            $enabled = array_filter($enabled_paths, function ($path) use ($info) {
                return strpos($info['filepath'], $path) !== false;
            });
            return !count($enabled);
        });

        $this->set('unused_modules', array_map(function ($info) {
            return $info['display_name'];
        }, $unused));

        $this->set('unused_modules_info', $unused);
        $this->set('enabled_paths', $enabled_paths);

        return !count($unused);
    }
}
