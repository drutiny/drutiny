<?php

namespace Drutiny\Pantheon;

use Drutiny\Attribute\AsTarget;
use Drutiny\Target\DrushTarget;
use Drutiny\Target\TargetInterface;
use Drutiny\Target\TargetSourceInterface;

/**
 * Pantheon Target.
 *
 * Resolves a Pantheon site.environment into a drush alias (@pantheon.<site>.<env>)
 * and defers to DrushTarget for the heavy lifting. Target discovery is performed
 * via the terminus CLI.
 */
#[AsTarget(name: 'pantheon')]
class PantheonTarget extends DrushTarget implements TargetInterface, TargetSourceInterface
{
    /**
     * {@inheritdoc}
     * Implements Target::parse().
     */
    public function parse(string $alias, ?string $uri = null): TargetInterface
    {
        $this['drush.alias'] = '@pantheon.' . $alias;

        parent::parse($this['drush.alias'], $uri);

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function getAvailableTargets(): array
    {
        $sites = $this->localCommand->run('terminus site:list --format=json', function ($output) {
            $sites = json_decode($output, true);
            foreach ($sites as &$site) {
                $site['envs'] = $this->localCommand->run(
                    sprintf('terminus env:list %s --format=json', $site['id']),
                    function ($envo) {
                        return json_decode($envo, true);
                    }
                );
            }
            return $sites;
        });

        $targets = [];
        foreach ($sites as $site) {
            foreach ($site['envs'] as $env) {
                $targets[] = [
                    'id' => $site['name'] . '.' . $env['id'],
                    'uri' => $env['domain'],
                    'name' => $site['name'] . ': ' . $env['id'],
                ];
            }
        }
        return $targets;
    }
}
