<?php

namespace Drutiny\Audit;

use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Attribute\AuditDoc;

/**
 * An audit that always succeeds.
 *
 * This can be used by policies that utilise dependencies as their means of
 * auditing. As dependencies run first, this audit won't pass until all of
 * its dependencies pass first.
 */
#[AuditDoc(
    description: 'Always passes with a warning. For testing.',
    group: 'Testing',
)]
class AlwaysWarn extends Audit
{
    public function configure():void
    {
          $this->setDeprecated();
    }
    
    public function audit(Sandbox $sandbox)
    {
        return Audit::WARNING;
    }
}
