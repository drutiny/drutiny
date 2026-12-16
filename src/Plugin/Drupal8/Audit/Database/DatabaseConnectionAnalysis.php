<?php

namespace Drutiny\Plugin\Drupal8\Audit\Database;

use Drutiny\Audit\AbstractAnalysis;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Attribute\AuditDoc;

/**
 * Provides all database connection information.
 */
#[AuditDoc(
    description: 'Provides all database connection information.',
    group: 'Drupal 8 and later',
    tokens: ['database_connections'],
)]
class DatabaseConnectionAnalysis extends AbstractAnalysis
{

    public function gather(Sandbox $sandbox)
    {
        $db_connections = $this->target->getService('drush')
        ->runtime(function () {
            $database_connections = \Drupal\Core\Database\Database::getAllConnectionInfo();
            $unset_username_pass = function (array &$connections, array $unwanted_keys) use (&$unset_username_pass) {
                foreach ($unwanted_keys as $unwanted_key) {
                    unset($connections[$unwanted_key]);
                }
                foreach ($connections as &$connection) {
                    if (is_array($connection)) {
                        $unset_username_pass($connection, $unwanted_keys);
                    }
                }
            };
            $unset_username_pass($database_connections, ['username', 'password']);
            return $database_connections;
        });
        $this->set('database_connections', $db_connections);
    }
}
