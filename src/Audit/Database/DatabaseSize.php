<?php

namespace Drutiny\Audit\Database;

use Drutiny\Attribute\Parameter;
use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;
use Drutiny\AuditResponse\AuditResponse;
use Drutiny\Attribute\AuditDoc;

/**
 *  Large databases can negatively impact your production site, and slow down things like database dumps.
 * @Token(
 *  name = "db",
 *  description = "The name of the database",
 *  type = "string"
 * )
 * @Token(
 *  name = "size",
 *  description = "The size of the database",
 *  type = "integer"
 * )
 */
#[AuditDoc(
    description: 'Checks the size of the Drupal database.',
    group: 'Drupal',
    tokens: ['db', 'size'],
)]
class DatabaseSize extends Audit
{

    public function configure():void
    {
         $this->addParameter(
             'max_size',
             Parameter::OPTIONAL,
             'Fail the audit if the database size is greater than this value',
         );
        $this->addParameter(
            'warning_size',
            Parameter::OPTIONAL,
            'Issue a warning if the database size is greater than this value',
        );
    }


  /**
   * {@inheritdoc}
   */
    public function audit(Sandbox $sandbox)
    {
        $stat = $this->target->getService('drush')->status(['format' => 'json'])->run(fn ($output) => json_decode($output, true));

        $name = $stat['db-name'];
        $sql = "SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 1) 'DB Size in MB'
            FROM information_schema.tables
            WHERE table_schema='{$name}'
            GROUP BY table_schema;";

        $resultLines = $this->target->getService('drush')->sqlq($sql)->run(fn ($output) => explode(PHP_EOL, $output));
        $resultLines = array_filter($resultLines, function ($line) {
            return $line !== 'DB Size in MB';
        });
        $size = (float) reset($resultLines);

        $this->set('db', $name);
        $this->set('size', $size);

        if ($this->getParameter('max_size') < $size) {
            return false;
        }

        if ($this->getParameter('warning_size') < $size) {
            return Audit::WARNING;
        }

        return true;
    }
}
