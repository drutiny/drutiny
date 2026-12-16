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
    description: 'Lists the zone\'s firewall IP access rules.',
    group: 'Cloudflare',
    details: 'Requires the `cloudflare:api` plugin. Run `drutiny plugin:setup cloudflare:api` to set your API credentials.',
    tokens: ['host', 'rules', 'zone'],
)]
class FirewallAccessRulesAnalysis extends AbstractAnalysis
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

        $response = $this->api()->request('GET', "zones/{$zone['id']}/firewall/access_rules/rules");

        $this->set('rules', $response['result']);
    }
}

?>
