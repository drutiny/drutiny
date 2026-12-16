<?php

namespace DrutinyTests;

use Drutiny\Mcp\AuditResponseCache;
use Drutiny\Mcp\ExecutionLock;
use Drutiny\Mcp\ResourceLoader;
use Drutiny\Mcp\Resources;
use Drutiny\Mcp\ServerFactory;
use Drutiny\Mcp\Tools;
use Drutiny\PolicyFactory;
use Mcp\Server\Capability\Registry;
use Mcp\Server\Transport\StdioTransport;
use RuntimeException;

class McpServerTest extends KernelTestCase
{
    /**
     * Run requests through the MCP server over stdio and return responses by ID.
     */
    private function exchange(string $protocolVersion, array ...$requests): array
    {
        $input = fopen('php://temp', 'r+');
        $messages = [
            ['method' => 'initialize', 'params' => ['protocolVersion' => $protocolVersion, 'capabilities' => [], 'clientInfo' => ['name' => 'phpunit', 'version' => '1']]],
            ['method' => 'notifications/initialized'],
            ...$requests,
        ];
        $id = 0;
        foreach ($messages as $message) {
            if (!str_starts_with($message['method'], 'notifications/')) {
                $message['id'] = $id++;
            }
            fwrite($input, json_encode(['jsonrpc' => '2.0'] + $message) . "\n");
        }
        rewind($input);
        // The transport closes its streams when it finishes.
        $outputFile = tempnam($this->testTmpDir, 'mcp');
        $output = fopen($outputFile, 'w');

        $this->container->get(ServerFactory::class)->create()->run(new StdioTransport($input, $output));

        $responses = [];
        foreach (file($outputFile) as $line) {
            $response = json_decode($line, true);
            if (isset($response['id'])) {
                $responses[$response['id']] = $response;
            }
        }
        return $responses;
    }

    private function toolCall(string $name, array $arguments): array
    {
        return ['method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]];
    }

    private static function data(array $response): mixed
    {
        $text = $response['result']['content'][0]['text'];
        return json_decode($text, true) ?? $text;
    }

    public function testToolsAndResources(): void
    {
        $responses = $this->exchange(
            '2025-06-18',
            ['method' => 'tools/list'],
            $this->toolCall('policySearch', ['keyword' => 'always pass']),
            ['method' => 'resources/read', 'params' => ['uri' => 'policy://Test:Pass']],
            ['method' => 'resources/read', 'params' => ['uri' => 'audit://Drutiny/Audit/AbstractAnalysis']],
            ['method' => 'resources/read', 'params' => ['uri' => 'meta://policy_schema']],
            ['method' => 'resources/read', 'params' => ['uri' => 'policy://bogus']],
            $this->toolCall('policyInfo', []),
            $this->toolCall('policyInfo', ['policy_name' => 'Test:Missing']),
        );

        $this->assertContains('runtimePolicyAudit', array_column($responses[1]['result']['tools'], 'name'));

        $links = array_filter($responses[2]['result']['content'], fn ($c) => $c['type'] == 'resource_link' && $c['name'] == 'Test:Pass');
        $this->assertCount(1, $links);
        $this->assertSame(self::data($responses[2]), $responses[2]['result']['structuredContent']);

        $policy = json_decode($responses[3]['result']['contents'][0]['text'], true);
        $this->assertSame('Test:Pass', $policy['policy']['name']);
        $this->assertSame(reset($links)['uri'], $policy['uri']);

        $audit = json_decode($responses[4]['result']['contents'][0]['text'], true);
        $this->assertContains('expression', array_column($audit['parameters'], 'name'));
        $this->assertSame('Analysis and utilities', $audit['group']);

        $schema = json_decode($responses[5]['result']['contents'][0]['text'], true);
        $this->assertContains('name', $schema['required']);
        $this->assertSame(['audit', 'data'], $schema['properties']['type']['enum']);

        $this->assertSame(-32002, $responses[6]['error']['code']);
        // The SDK validates arguments against the tool input schema.
        $this->assertSame(-32602, $responses[7]['error']['code']);
        $this->assertTrue($responses[8]['result']['isError']);
        $this->assertSame('Test:Missing does not exist.', self::data($responses[8]));
    }

    public function testOlderProtocolsGetTextContentOnly(): void
    {
        $response = $this->exchange('2024-11-05', $this->toolCall('policySearch', ['keyword' => 'always pass']))[1];
        $this->assertSame(['text'], array_column($response['result']['content'], 'type'));
        $this->assertArrayNotHasKey('structuredContent', $response['result']);
    }

    public function testAudits(): void
    {
        $responses = $this->exchange(
            '2025-06-18',
            $this->toolCall('policyAudit', ['policy_name' => 'Test:Fail', 'target' => 'none:none']),
            $this->toolCall('runtimePolicyAudit', [
                'audit_uri' => 'audit://Drutiny/Audit/AbstractAnalysis',
                'target' => 'none:none',
                'policy_definition' => [
                    'parameters' => ['expression' => '1 == 1', 'variables' => ['answer' => '40 + 2']],
                    'success' => 'Answer is {{ answer }}',
                ],
            ]),
            $this->toolCall('runtimePolicyAudit', [
                'audit_uri' => 'audit://Drutiny/Audit/AbstractAnalysis',
                'target' => 'none:none',
                'policy_definition' => ['severity' => 'bogus'],
            ]),
            $this->toolCall('profileRun', ['profile_name' => 'test', 'target' => 'none:none']),
            $this->toolCall('targetTest', ['target' => 'bogus:target']),
            $this->toolCall('policyAudit', ['policy_name' => 'Test:NA', 'target' => 'none:none']),
        );

        $result = self::data($responses[1])['results'][0];
        $this->assertSame('failure', $result['outcome']);
        $this->assertArrayHasKey('remediation', $result);

        $result = self::data($responses[2])['results'][0];
        $this->assertSame('success', $result['outcome']);
        $this->assertSame('Answer is 42', $result['message']);

        $this->assertTrue($responses[3]['result']['isError']);
        $this->assertStringContainsString('Invalid policy definition', self::data($responses[3]));

        $this->assertSame(1, self::data($responses[4])['totals']['failure']);

        $this->assertTrue($responses[5]['result']['isError']);
        $this->assertFalse(self::data($responses[5])['valid']);

        $this->assertSame('The expression returned not applicable: NOT_APPLICABLE', self::data($responses[6])['results'][0]['reason']);
    }

    public function testLocalPolicyLifecycle(): void
    {
        $filename = $this->container->getParameter('policy.library.mcp') . '/Mcp-Lifecycle.policy.yml';
        $this->assertFileDoesNotExist($filename);
        $definition = [
            'name' => 'Mcp:Lifecycle',
            'title' => 'MCP lifecycle',
            'description' => 'Created by phpunit.',
            'parameters' => ['expression' => 'false'],
        ];

        try {
            $responses = $this->exchange(
                '2025-06-18',
                $this->toolCall('policyCreate', ['policy' => $definition]),
                $this->toolCall('policyCreate', ['policy' => $definition]),
                $this->toolCall('policyUpdate', ['policy_name' => 'Mcp:Lifecycle', 'changes' => ['parameters' => [
                    'expression' => 'answer == 42',
                    'variables' => ['answer' => '40 + 2', 'other' => '1'],
                ]]]),
                $this->toolCall('policyAudit', ['policy_name' => 'Mcp:Lifecycle', 'target' => 'none:none']),
                $this->toolCall('policyUpdate', ['policy_name' => 'Mcp:Lifecycle', 'changes' => ['bogus' => 1]]),
                // Overrides merge into the policy parameters, including variables.
                $this->toolCall('policyAudit', ['policy_name' => 'Mcp:Lifecycle', 'target' => 'none:none', 'parameters' => ['failIf' => 'other != 1']]),
                $this->toolCall('policyAudit', ['policy_name' => 'Mcp:Lifecycle', 'target' => 'none:none', 'parameters' => ['variables' => ['answer' => '41']]]),
                $this->toolCall('policyUpdate', ['policy_name' => 'Mcp:Lifecycle', 'changes' => ['name' => 'Mcp:Renamed']]),
                $this->toolCall('policyDelete', ['policy_name' => 'Mcp:Lifecycle']),
                $this->toolCall('policySearch', ['keyword' => 'mcp:lifecycle']),
                // localfs policies can't be changed through the MCP server.
                $this->toolCall('policyDelete', ['policy_name' => 'Test:Pass']),
            );
        } finally {
            @unlink($filename);
        }

        $this->assertFalse($responses[1]['result']['isError'], json_encode(self::data($responses[1])));
        $this->assertSame('mcp', self::data($responses[1])['source']);
        $this->assertSame(realpath($filename) ?: $filename, self::data($responses[1])['location']);
        $this->assertArrayNotHasKey('uri', self::data($responses[1])['policy']);
        $this->assertTrue($responses[2]['result']['isError']);
        $this->assertFalse($responses[3]['result']['isError'], json_encode(self::data($responses[3])));
        $this->assertTrue(self::data($responses[4])['successful']);
        $this->assertTrue($responses[5]['result']['isError']);
        $this->assertSame('success', self::data($responses[6])['results'][0]['outcome'], json_encode(self::data($responses[6])));
        $result = self::data($responses[7])['results'][0];
        $this->assertSame('failure', $result['outcome'], json_encode($result));
        $this->assertTrue($responses[8]['result']['isError']);
        $this->assertFalse($responses[9]['result']['isError']);
        $this->assertSame(0, self::data($responses[10])['count']);
        $this->assertFileDoesNotExist($filename);
        $this->assertTrue($responses[11]['result']['isError']);
        $this->assertStringContainsString("provided by the 'localfs' source", self::data($responses[11]));
        $this->assertArrayHasKey('Test:Pass', $this->container->get(PolicyFactory::class)->getPolicyList());
    }

    public function testPolicyResourcesFollowLocalPolicyChanges(): void
    {
        $registry = new Registry();
        $this->container->get(ResourceLoader::class)->load($registry);
        $tools = $this->container->get(Tools::class);
        $filename = $this->container->getParameter('policy.library.mcp') . '/Mcp-Registry.policy.yml';

        try {
            $created = $tools->call('policyCreate', ['policy' => [
                'name' => 'Mcp:Registry',
                'title' => 'MCP registry',
                'description' => 'Created by phpunit.',
            ]]);
            $uri = $created['data']['uri'];
            $this->assertTrue($registry->hasResource($uri));

            $tools->call('policyDelete', ['policy_name' => 'Mcp:Registry']);
            $this->assertFalse($registry->hasResource($uri));
            $pass = $this->container->get(PolicyFactory::class)->getPolicyList()['Test:Pass'];
            $this->assertTrue($registry->hasResource(Resources::policyUri($pass)));
        } finally {
            @unlink($filename);
        }
    }

    public function testAuditTokensAreFetchedSeparately(): void
    {
        $runtime = fn (string $expression) => $this->toolCall('runtimePolicyAudit', [
            'audit_uri' => 'audit://Drutiny/Audit/AbstractAnalysis',
            'target' => 'none:none',
            'policy_definition' => ['parameters' => ['expression' => $expression, 'variables' => ['answer' => '40 + 2']]],
        ]);
        $responses = $this->exchange('2025-06-18', $runtime('answer == 42'), $runtime('no_such_function(1)'));

        $result = self::data($responses[1])['results'][0];
        $this->assertArrayNotHasKey('tokens', $result);
        $this->assertContains('answer', $result['token_keys']);

        $error = self::data($responses[2])['results'][0];
        $this->assertSame('error', $error['outcome']);
        $this->assertStringContainsString('expressionReference', $error['hint']);
        $this->assertNotContains('trace', $error['token_keys']);

        $responses = $this->exchange(
            '2025-06-18',
            $this->toolCall('getAuditResponseTokens', ['response_id' => $result['response_id'], 'tokens' => ['answer']]),
            $this->toolCall('getAuditResponseTokens', ['response_id' => $result['response_id'], 'tokens' => ['bogus']]),
            $this->toolCall('getAuditResponseTokens', ['response_id' => 'expired']),
        );
        $this->assertSame(['answer' => 42], self::data($responses[1])['tokens']);
        $this->assertTrue($responses[2]['result']['isError']);
        $this->assertStringContainsString('Unknown tokens: bogus', self::data($responses[2]));
        $this->assertTrue($responses[3]['result']['isError']);

        $cache = new AuditResponseCache(0);
        $this->assertNull($cache->get($cache->set('Test:Pass', [])));
    }

    public function testProfileList(): void
    {
        $response = $this->exchange(
            '2025-06-18',
            ['method' => 'tools/call', 'params' => ['name' => 'profileList', 'arguments' => new \stdClass()]],
        )[1];
        $profiles = array_column(self::data($response)['profiles'], null, 'name');
        $this->assertSame(['empty', 'test'], array_keys($profiles));
        $this->assertSame(6, $profiles['test']['policy_count']);
        $this->assertArrayNotHasKey('policies', $profiles['test']);
        $links = array_column(array_filter($response['result']['content'], fn ($c) => $c['type'] == 'resource_link'), 'uri');
        $this->assertContains($profiles['test']['uri'], $links);
    }

    public function testAuditReference(): void
    {
        $responses = $this->exchange(
            '2025-06-18',
            $this->toolCall('auditList', ['keyword' => 'pm:list']),
            $this->toolCall('auditInfo', ['audit_class' => 'Drutiny\\Audit\\Drupal\\ModuleAnalysis']),
            ['method' => 'resources/read', 'params' => ['uri' => 'audit://Drutiny/Audit/Drupal/ModuleAnalysis']],
            $this->toolCall('auditInfo', ['audit_class' => 'Drutiny\\Audit\\Bogus']),
            $this->toolCall('auditInfo', ['audit_class' => 'Drutiny\\Audit\\AlwaysPass']),
        );

        $list = self::data($responses[1]);
        $this->assertSame(['Drutiny\\Audit\\Drupal\\ModuleAnalysis'], array_column($list['audits'], 'class'));
        $this->assertSame('audit://Drutiny/Audit/Drupal/ModuleAnalysis', $list['audits'][0]['uri']);

        $info = self::data($responses[2]);
        $this->assertSame('Drupal', $info['group']);
        $this->assertSame([['name' => 'modules']], $info['tokens']);
        $this->assertSame('Drupal.isBootstrapped', $info['dependencies'][0]['expression']);
        $this->assertSame($info, json_decode($responses[3]['result']['contents'][0]['text'], true));

        $this->assertTrue($responses[4]['result']['isError']);

        // Deprecated with setDeprecated() in configure().
        $this->assertTrue(self::data($responses[5])['deprecated']);
    }

    public function testExpressionReference(): void
    {
        $responses = $this->exchange(
            '2025-06-18',
            ['method' => 'tools/call', 'params' => ['name' => 'expressionReference', 'arguments' => new \stdClass()]],
            ['method' => 'resources/read', 'params' => ['uri' => Resources::EXPRESSION_REFERENCE]],
        );
        $reference = self::data($responses[1]);
        $this->assertContains('Drupal.moduleIsEnabled(module)', array_column($reference['expression_functions'], 'signature'));
        $this->assertContains('semver_satisfies', array_column($reference['drutiny_functions'], 'name'));
        $this->assertContains('upper', $reference['twig_builtins']['filters']);
        $this->assertNotContains('semver', $reference['twig_builtins']['filters']);
        $this->assertSame($reference, json_decode($responses[2]['result']['contents'][0]['text'], true));
    }

    public function testExecutionLockRejectsOverlappingOperations(): void
    {
        $lock = new ExecutionLock();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Drutiny is busy with profileRun');
        $lock->run('profileRun', fn () => $lock->run('targetTest', fn () => null));
    }
}
