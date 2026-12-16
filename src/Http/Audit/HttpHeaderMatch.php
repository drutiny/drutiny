<?php

namespace Drutiny\Http\Audit;

use Drutiny\Attribute\Parameter;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Attribute\AuditDoc;

/**
 *
 */
#[AuditDoc(
    description: 'Checks a response header has a value.',
    group: 'HTTP and HTML',
)]
class HttpHeaderMatch extends Http
{
    public function configure():void
    {
        $this->addParameter(
            'header',
            Parameter::REQUIRED,
            'The HTTP header to check the value of.'
        );
        $this->addParameter(
            'header_value',
            Parameter::REQUIRED,
            'The value to check against.'
        );
        $this->HttpTrait_configure();
    }

    public function audit(Sandbox $sandbox)
    {
        $value = $this->getParameter('header_value');
        $res = $this->getHttpResponse($sandbox);
        $header = $this->getParameter('header');

        if (!$res->hasHeader($header)) {
            return false;
        }
        $headers = $res->getHeader($header);
        return $value == $headers[0];
    }
}
