<?php

namespace DrutinyTests;

use Drutiny\AuditFactory;
use Drutiny\AuditResponse\AuditResponse;
use Drutiny\AuditResponse\State;
use Drutiny\PolicyFactory;
use Drutiny\Target\TargetFactory;

class AuditResponseTest extends KernelTestCase
{

    protected $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->target = $this->container->get(TargetFactory::class)->create('none:none');
    }

    public function testAuditExecute()
    {
        $policy = $this->container->get(PolicyFactory::class)->loadPolicyByName('Test:Pass');
        $audit = $this->container->get(AuditFactory::class)->get($policy, $this->target);
        $response = $audit->execute($policy);
        $this->assertInstanceOf(AuditResponse::class, $response, "Audit::execute returns AuditResponse object.");
        $this->assertInstanceOf(State::class, $response->state, "State is enum object");
        $this->assertTrue($response->state->isSuccessful(), "AuditReponse state indicates audit was successful.");
        $this->assertIsArray($response->tokens, "Can access tokens array.");
    }

    public function testSerializable()
    {
        $policy = $this->container->get(PolicyFactory::class)->loadPolicyByName('Test:Pass');
        $audit = $this->container->get(AuditFactory::class)->get($policy, $this->target);
        $response = $audit->execute($policy);

        $serial = serialize($response);
        $this->assertIsString($serial, "AuditResponse can be serialized");
        $this->assertInstanceOf(AuditResponse::class, unserialize($serial), "AuditResponse can be unserialized.");
    }

    public function testUnserializingRestoresTheWholePolicyWithoutTheContainer(): void
    {
        // A profile can override policy parameters and severity, so looking the
        // policy up by name after unserializing would lose these values.
        $policy = $this->container->get(PolicyFactory::class)->loadPolicyByName('Test:Pass')
            ->with(parameters: ['override' => 'value'], severity: 'critical');
        $serial = serialize(new AuditResponse($policy, State::SUCCESS, ['token' => 'kept']));

        global $kernel;
        $currentKernel = $kernel;
        $kernel = null;
        try {
            $response = unserialize($serial);
        } finally {
            $kernel = $currentKernel;
        }

        $this->assertEquals($policy->export(), $response->policy->export());
        $this->assertSame('value', $response->policy->parameters->get('override'));
        $this->assertSame('kept', $response->tokens['token']);
        $this->assertTrue($response->state->isSuccessful());
    }
}
