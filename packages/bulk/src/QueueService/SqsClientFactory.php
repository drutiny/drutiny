<?php

namespace Drutiny\Bulk\QueueService;

use Aws\Sqs\SqsClient;
use Drutiny\Settings;

/**
 * Builds a configured AWS SQS client for the bulk queue transport.
 *
 * Construction is kept out of the DI definition (SqsClient's constructor takes a
 * single config array, which the container cannot autowire) and driven from
 * drutiny settings instead. Any value under the `queue.sqs.client` setting is
 * passed straight through to the SDK; sensible defaults are applied for
 * `version` and, when available, `region`. Credentials fall back to the AWS
 * SDK's default provider chain (environment, shared config, instance profile)
 * when not supplied explicitly.
 */
class SqsClientFactory
{
    public function __construct(
        protected Settings $settings
    ) {
    }

    public function create(): SqsClient
    {
        $config = [];
        if ($this->settings->has('queue.sqs.client')) {
            $config = (array) $this->settings->get('queue.sqs.client');
        }

        $config += ['version' => 'latest'];

        if (!isset($config['region']) && $this->settings->has('queue.sqs.region')) {
            $config['region'] = $this->settings->get('queue.sqs.region');
        }

        return new SqsClient($config);
    }
}
