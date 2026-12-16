<?php

namespace Drutiny\Cloudflare\Audit;

use Drutiny\Attribute\UseService;
use Drutiny\Audit;

#[UseService(id: 'cloudflare.api', method: 'setCloudflareApi')]
abstract class ApiEnabledAudit extends Audit {
  use ApiEnabledAuditTrait;
}

 ?>
