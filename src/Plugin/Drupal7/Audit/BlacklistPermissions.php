<?php

namespace Drutiny\Plugin\Drupal7\Audit;

use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Annotation\Param;
use Drutiny\Attribute\AuditDoc;

/**
 * BlackList Permissions
 * @Param(
 *  name = "permissions",
 *  description = "An array of permissions to ensure are not available to non-administrator roles",
 *  type = "array"
 * )
 */
#[AuditDoc(
    description: 'BlackList Permissions.',
    group: 'Drupal 7',
    knownIssue: 'calls Drush commands that the `drush` service doesn\'t support, so it currently errors.',
)]
class BlacklistPermissions extends Audit
{

  /**
   *
   */
    public function audit(Sandbox $sandbox)
    {
        $perms = $sandbox->getParameter('permissions');

        if (empty($perms)) {
            return true;
        }

        $where = [];
        foreach ($perms as $perm) {
            $where[] = 'rp.permission = \'' . $perm . '\'';
        }

      // We don't care about the 'administrator' role having access.
        $variable = $this->target->getService('drush')->variableGet('user_admin_role', ['format' => 'json'])->run(fn ($output) => json_decode($output, true));
        $user_admin_role = $variable['user_admin_role'];

        try {
            $output = $this->target->getService('drush')
                ->sqlQuery(
                    'SELECT r.rid, r.name, rp.permission FROM role r '
                    . 'INNER JOIN role_permission rp ON rp.rid = r.rid '
                    . 'WHERE r.rid != ' . $user_admin_role . ' AND (' . implode(' OR ', $where) . ');'
                )
                ->run(fn ($output) => explode(PHP_EOL, $output));
            $output = array_filter($output);
        } catch (\Exception $e) {
            $this->logger->info(get_class($e) . ': ' . $e->getMessage());
            return false;
        }

        if (empty($output)) {
            return true;
        }

        $black_roles = [];
        foreach ($output as $line) {
            list($rid, $role, $permission) = explode("\t", $line);
            $black_roles[$role][] = $permission;
        }

        $roles = [];

        foreach ($black_roles as $role => $perms) {
            $roles[] = [
            'role' => $role,
            'perms' => $perms,
            ];
        }

        $sandbox->setParameter('roles', $roles);

        return false;
    }
}
