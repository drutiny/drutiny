<?php

namespace Drutiny\Http\Audit;

use Drutiny\Sandbox\Sandbox;
use Drutiny\Annotation\Param;
use Drutiny\Annotation\Token;
use Drutiny\Attribute\AuditDoc;

/**
 *
 * @Param(
 *  name = "header",
 *  description = "The HTTP header to check the value of.",
 *  type = "string"
 * )
 * @Token(
 *  name = "header_value",
 *  description = "The value to check against.",
 *  type = "string"
 * )
 */
#[AuditDoc(
    description: 'Checks a response header doesn\'t exist.',
    group: 'HTTP and HTML',
)]
class HttpHeaderNotExists extends HttpHeaderExists
{

  /**
   *
   */
    public function audit(Sandbox $sandbox)
    {
        return !parent::audit($sandbox);
    }
}
