<?php

namespace Drutiny\Cloudflare\Audit;

use Drutiny\Attribute\Parameter;
use Drutiny\Attribute\UseService;
use Drutiny\Cloudflare\Client;
use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;
use Symfony\Component\Yaml\Yaml;
use Drutiny\Audit\AbstractAnalysis;
use Drutiny\Attribute\AuditDoc;

/**
 * @Token(
 *  name = "settings",
 *  type = "array",
 *  description = "A keyed list of settings for a rule.",
 * )
 */
#[UseService(id: 'cloudflare.api', method: 'setCloudflareApi')]
#[AuditDoc(
    description: 'Lists the members of the Cloudflare account that owns the zone.',
    group: 'Cloudflare',
    details: 'Requires the `cloudflare:api` plugin. Run `drutiny plugin:setup cloudflare:api` to set your API credentials.',
    tokens: ['accounts', 'host', 'zone'],
)]
class AccountMembersAnalysis extends AbstractAnalysis
{
    use ApiEnabledAuditTrait;

    public function configure():void
    {
        $this->addParameter(
            'zone',
            Parameter::OPTIONAL,
            'The apex domain registered with Cloudflare.',
            NULL
        );

    }

    public function gather(Sandbox $sandbox)
    {
        $uri = $this->target['uri'];
        $host = strpos($uri, 'http') === 0 ? parse_url($uri, PHP_URL_HOST) : $uri;
        $this->set('host', $host);

        $zone  = $this->zoneInfo($this->getParameter('zone', $host));
        $this->set('zone', $zone['name']);

        $accounts = [];
        $page = 1;

        do {
            $response = $this->api()->request(
                'GET', "accounts/{$zone['account']['id']}/members", ['query' => [
                'per_page' => 50,
                'page' => $page
                ]]
            );
            $page++;
            $accounts += $response['result'];
        }
        while (!empty($response['result']));

        if ($pattern = $this->getParameter('exclude')) {
            $accounts = array_filter(
                $accounts, function ($account) use ($pattern) {
                    return strpos($account['user']['email'], $pattern) === false;
                }
            );
        }

        $this->set('accounts', array_values($accounts));
    }
}

?>
