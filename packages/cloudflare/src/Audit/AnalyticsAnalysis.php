<?php

namespace Drutiny\Cloudflare\Audit;

use Drutiny\Attribute\UseService;
use Drutiny\Audit\AbstractAnalysis;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Attribute\AuditDoc;

/**
 * @Token(
 *  name = "invalid_actions",
 *  type = "array",
 *  description = "A keyed list of actions the page rule that don't match the values set in the settings parameter.",
 * )
 */
#[UseService(id: 'cloudflare.api', method: 'setCloudflareApi')]
#[AuditDoc(
    description: 'Fetches the zone\'s analytics dashboard for the reporting period. Each top-level key of the response is set as a token.',
    group: 'Cloudflare',
    details: 'Requires the `cloudflare:api` plugin. Run `drutiny plugin:setup cloudflare:api` to set your API credentials.',
    tokens: ['host', 'zone'],
)]
class AnalyticsAnalysis extends AbstractAnalysis
{
    use ApiEnabledAuditTrait;


    /**
     * {@inheritdoc}
     */
    public function gather(Sandbox $sandbox)
    {
        $uri = $this->target['uri'];
        $host = strpos($uri, 'http') === 0 ? parse_url($uri, PHP_URL_HOST) : $uri;
        $this->set('host', $host);

        $zone  = $this->zoneInfo($this->getParameter('zone', $host));
        $this->set('zone', $zone['name']);

        $response = $this->api()->request(
            "GET", "zones/{$zone['id']}/analytics/dashboard", ['query' => [
            'since' => $sandbox->reportingPeriodStart->format(\DateTime::RFC3339),
            'until' => $sandbox->reportingPeriodEnd->format(\DateTime::RFC3339),
            ]]
        );

        foreach ($response as $key => $value) {
            $this->set($key, $value);
        }
    }
}

?>
