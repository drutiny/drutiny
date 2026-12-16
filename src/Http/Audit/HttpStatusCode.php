<?php

namespace Drutiny\Http\Audit;

use Drutiny\Attribute\Parameter;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Attribute\AuditDoc;

#[AuditDoc(
    description: 'Checks the response status code.',
    group: 'HTTP and HTML',
)]
class HttpStatusCode extends Http
{
    public function configure():void
    {
        $this->addParameter(
            'status_code',
            Parameter::OPTIONAL,
            'The desired value of the HTTP status code.'
        );
        $this->HttpTrait_configure();
    }

    public function audit(Sandbox $sandbox)
    {
        $status_code = $sandbox->getParameter('status_code', 200);
        $res = $this->getHttpResponse($sandbox);
        return $status_code == $res->getStatusCode();
    }
}
