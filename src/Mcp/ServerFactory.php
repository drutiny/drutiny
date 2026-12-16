<?php

namespace Drutiny\Mcp;

use Mcp\Schema\ServerCapabilities;
use Mcp\Schema\Tool;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Server;
use Mcp\Server\Subscription\InMemoryNotificationBus;
use Psr\Log\LoggerInterface;

/**
 * Builds the Drutiny MCP server with the MCP PHP SDK.
 */
class ServerFactory
{
    public function __construct(
        protected Tools $tools,
        protected ResourceLoader $resourceLoader,
        protected LoggerInterface $logger,
        protected string $name,
        protected string $version,
    ) {
    }

    public function create(): Server
    {
        $builder = Server::builder()
            ->setServerInfo($this->name, $this->version)
            ->setInstructions(implode(' ', [
                'Drutiny audits websites (typically Drupal) against policies grouped into profiles.',
                'Use policySearch to find policies and read policy:// resources for details.',
                'Use profileList to see the available profiles and profileRun to run one.',
                'Before auditing, use targetTest to check the target reference loads.',
                'Audit results omit raw tokens; fetch them with getAuditResponseTokens and the result\'s response_id if the message is not enough.',
                'To author a policy, read ' . Resources::POLICY_SCHEMA . ' and the audit:// resource of the audit class,',
                'use expressionReference for the functions available in expressions,',
                'iterate with runtimePolicyAudit, then save it with policyCreate.',
            ]))
            ->setLogger($this->logger)
            // Delivers resource list changes after policy CRUD to clients on protocol
            // revision 2026-07-28+ (subscriptions/listen). Older clients must re-list.
            ->setNotificationBus(new InMemoryNotificationBus())
            ->setCapabilities(new ServerCapabilities(
                tools: true,
                resources: true,
                resourcesListChanged: true,
                prompts: false,
            ))
            ->addLoader($this->resourceLoader);

        foreach ($this->tools->definitions() as $definition) {
            $builder->addTool(
                handler: [new ToolHandler($this->tools, $definition['name'], $this->logger), '__invoke'],
                name: $definition['name'],
                description: $definition['description'],
                annotations: ToolAnnotations::fromArray($definition['annotations']),
                inputSchema: $definition['inputSchema'],
            );
        }

        return $builder->build();
    }
}
