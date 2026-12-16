<?php

namespace Drutiny\Mcp;

use Mcp\Schema\Content\ResourceLink;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Enum\ProtocolVersion;
use Mcp\Schema\Enum\StructuredContent;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\RequestContext;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Throwable;

/**
 * Adapts a Drutiny tool to an MCP tool call.
 */
// Created per tool by ServerFactory, not by the container.
#[Exclude]
class ToolHandler
{
    private const JSON_FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION;

    public function __construct(
        protected Tools $tools,
        protected string $name,
        protected LoggerInterface $logger,
    ) {
    }

    public function __invoke(RequestContext $context): CallToolResult
    {
        $request = $context->getRequest();
        // Nested JSON objects arrive as stdClass; Drutiny expects arrays.
        $arguments = json_decode(json_encode($request instanceof CallToolRequest ? $request->arguments : []), true) ?: [];

        try {
            $output = $this->tools->call($this->name, $arguments, $context->getClientGateway());
        } catch (Throwable $e) {
            // Returned as a tool error so the client can see why the call failed.
            $this->logger->warning("MCP tool {$this->name} failed: " . $e->getMessage());
            return CallToolResult::error([new TextContent($e->getMessage())]);
        }

        $data = $output['data'];
        $content = [new TextContent(json_encode($data, self::JSON_FLAGS))];
        $structured = StructuredContent::Absent;

        // Resource links and structured content were introduced in 2025-06-18.
        if ($context->getProtocolVersion()->isAtLeast(ProtocolVersion::V2025_06_18)) {
            foreach ($output['links'] ?? [] as $link) {
                $content[] = new ResourceLink(
                    uri: $link['uri'],
                    name: $link['name'],
                    title: $link['title'] ?? null,
                    mimeType: $link['mimeType'] ?? null,
                );
            }
            if (is_array($data) && !array_is_list($data)) {
                $structured = $data;
            }
        }

        return new CallToolResult($content, $output['isError'] ?? false, $structured);
    }
}
