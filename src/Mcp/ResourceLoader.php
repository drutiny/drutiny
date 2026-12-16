<?php

namespace Drutiny\Mcp;

use Mcp\Schema\ResourceDefinition;
use Mcp\Schema\ResourceTemplate;
use Mcp\Server\Capability\Registry\Loader\LoaderInterface;
use Mcp\Server\Capability\RegistryInterface;

/**
 * Registers Drutiny resources with the MCP server registry.
 *
 * The SDK runs loaders on the first request, so policy and profile lists are
 * only built once a client asks for them.
 */
class ResourceLoader implements LoaderInterface
{
    private ?RegistryInterface $registry = null;

    /**
     * @var string[] URIs of the registered policy resources.
     */
    private array $policyUris = [];

    public function __construct(protected Resources $resources)
    {
    }

    public function load(RegistryInterface $registry): void
    {
        $this->registry = $registry;
        $this->policyUris = [];

        foreach ($this->resources->list() as $resource) {
            $this->register($resource);
        }

        foreach ($this->resources->templates() as $template) {
            $registry->registerResourceTemplate(ResourceTemplate::fromArray($template), [$this->resources, 'read']);
        }
    }

    /**
     * Re-register policy resources after policies are created, updated or deleted.
     */
    public function syncPolicies(): void
    {
        // Not yet loaded: the first load will read the current policy list.
        if ($this->registry === null) {
            return;
        }
        foreach ($this->policyUris as $uri) {
            $this->registry->unregisterResource($uri);
        }
        $this->policyUris = [];
        foreach ($this->resources->listPolicies() as $resource) {
            $this->register($resource);
        }
    }

    private function register(array $resource): void
    {
        $this->registry->registerResource(ResourceDefinition::fromArray($resource), [$this->resources, 'read']);
        if (str_starts_with($resource['uri'], 'policy://')) {
            $this->policyUris[] = $resource['uri'];
        }
    }
}
