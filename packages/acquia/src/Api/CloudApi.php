<?php

namespace Drutiny\Acquia\Api;

use AcquiaCloudApi\AcquiaCloudApi;
use Drutiny\Attribute\Plugin;
use Drutiny\Attribute\PluginField;
use Drutiny\Http\Client;
use Drutiny\Plugin as DrutinyPlugin;
use Drutiny\Plugin\FieldType;
use Drutiny\Plugin\PluginRequiredException;
use Psr\Log\LoggerInterface;

/**
 * Drutiny wrapper to Acquia Cloud API.
 *
 * The 'acquia:cloud' plugin schema is declared here (on the consumer) in the
 * 4.x attribute-based plugin API. The configured plugin is injected as $plugin.
 */
#[Plugin(name: 'acquia:cloud')]
#[PluginField(
    name: 'key_id',
    description: "Your Key ID to connect to the Acquia Cloud API v2 with. To generate an\nAPI access token, login to https://cloud.acquia.com, then visit\nhttps://cloud.acquia.com/a/profile/tokens, and click **Create Token**:",
    type: FieldType::CREDENTIAL
)]
#[PluginField(
    name: 'secret',
    description: 'Your API secret to connect to the Acquia Cloud API v2 with:',
    type: FieldType::CREDENTIAL
)]
class CloudApi
{
    protected AcquiaCloudApi $client;

    public function __construct(DrutinyPlugin $plugin, Client $client, LoggerInterface $logger)
    {
        try {
            [$key_id, $secret] = $this->resolveCredentials($plugin);
            $this->client = new AcquiaCloudApi($key_id, $secret);
        } catch (PluginRequiredException $e) {
            $logger->warning($e->getMessage());
        }
    }

    /**
     * Resolve Cloud API credentials from the plugin, falling back to the
     * ~/.acquia/cloud_api.conf file written by the Acquia Cloud CLI.
     *
     * (Previously this fallback lived in AcquiaCloudPlugin's constructor, which
     * is incompatible with the 4.x attribute-based plugin API.)
     */
    protected function resolveCredentials(DrutinyPlugin $plugin): array
    {
        if ($plugin->isInstalled()) {
            return [$plugin->key_id, $plugin->secret];
        }

        $cloud_api_conf = (getenv('HOME') ?: '') . '/.acquia/cloud_api.conf';
        if (is_readable($cloud_api_conf) && ($conf = json_decode(file_get_contents($cloud_api_conf), true))) {
            if (isset($conf['keys'])) {
                $key = key($conf['keys']);
                return [$key, $conf['keys'][$key]['secret']];
            }
            if (isset($conf['key'], $conf['secret'])) {
                return [$conf['key'], $conf['secret']];
            }
        }

        // Triggers the PluginRequiredException with the standard setup message.
        return [$plugin->key_id, $plugin->secret];
    }

    public function getClient(): AcquiaCloudApi
    {
        if (!isset($this->client)) {
            throw new PluginRequiredException('acquia:cloud');
        }
        return $this->client;
    }
}
