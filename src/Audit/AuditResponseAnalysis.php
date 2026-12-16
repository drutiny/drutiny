<?php

namespace Drutiny\Audit;

use Drutiny\Attribute\DataProvider;
use Drutiny\Attribute\Parameter;
use Drutiny\Attribute\Type;
use Drutiny\AuditFactory;
use Drutiny\PolicyFactory;
use Drutiny\Attribute\AuditDoc;

#[Parameter('policy', 'The name of the policy to evaluate', Parameter::REQUIRED, type: Type::STRING)]
#[AuditDoc(
    description: 'Audits the target against another policy and exposes its `AuditResponse` as the `response` token. Used by the `Policy.*` expression functions.',
    group: 'Analysis and utilities',
    tokens: ['response'],
)]
class AuditResponseAnalysis extends AbstractAnalysis
{

    #[DataProvider]
    protected function gather(PolicyFactory $policyFactory, AuditFactory $auditFactory)
    {
        $name = $this->getParameter('policy');
        $policy = $policyFactory->loadPolicyByName($name);
        $audit = $auditFactory->get($policy, $this->target);
        $audit->setReportingPeriod($this->reportingPeriodStart, $this->reportingPeriodEnd);
        $response = $audit->execute($policy);
        $this->set('response', $response);
    }
}
