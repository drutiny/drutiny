<?php

namespace Drutiny\Audit;

use Drutiny\Attribute\DataProvider;
use Drutiny\Attribute\Parameter;
use Drutiny\Attribute\Type;
use Drutiny\Attribute\UseService;
use Drutiny\Audit\Exception\ServiceNotInjectedException;
use Psr\Container\ContainerInterface;

#[Parameter(
    name: 'services',
    description: 'A keyed list of service IDs to load into the policy runtime. Only services tagged "audit.runtime" can be loaded.',
    default: [],
    type: Type::HASH
)]
#[UseService(id: 'audit.runtime_services', method: 'setRuntimeServices')]
class RuntimeAnalysis extends AbstractAnalysis
{
    private ?ContainerInterface $runtimeServices = null;

    public function setRuntimeServices(ContainerInterface $runtimeServices): void
    {
        $this->runtimeServices = $runtimeServices;
    }

    #[DataProvider]
    protected function getRuntime(): void
    {
        $services = $this->runtimeServices ?? throw ServiceNotInjectedException::create($this, 'audit.runtime_services', 'setRuntimeServices');
        foreach ($this->getParameter('services') as $key => $id) {
            if (!$services->has($id)) {
                throw new AuditValidationException("Service '$id' cannot be loaded into the policy runtime. Tag the service with 'audit.runtime' to allow policies to load it.");
            }
            $this->set($key, $services->get($id));
        }
    }
}
