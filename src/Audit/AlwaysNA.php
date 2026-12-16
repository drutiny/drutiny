<?php

namespace Drutiny\Audit;

use Drutiny\Audit;
use Drutiny\Audit\AuditValidationException;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Attribute\AuditDoc;

/**
 * An audit that always not applicable.
 */
#[AuditDoc(
    description: 'Always not applicable. For testing.',
    group: 'Testing',
)]
class AlwaysNA extends Audit
{

    public function audit(Sandbox $sandbox)
    {
        throw new AuditValidationException("This policy is not applicable.");
    }
}
