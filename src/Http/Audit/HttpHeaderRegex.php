<?php

namespace Drutiny\Http\Audit;

use Drutiny\Attribute\Parameter;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Attribute\AuditDoc;

/**
 *
 */
#[AuditDoc(
    description: 'Checks a response header matches a regular expression.',
    group: 'HTTP and HTML',
)]
class HttpHeaderRegex extends Http
{

    public function configure():void
    {
        $this->addParameter(
            'header',
            Parameter::OPTIONAL,
            'The HTTP header to check the value of.'
        );
        $this->addParameter(
            'regex',
            Parameter::OPTIONAL,
            'A regular expressions to validate the header value against.'
        );
        $this->HttpTrait_configure();
    }


  /**
   *
   */
    public function audit(Sandbox $sandbox)
    {
        $regex = $this->getParameter('regex');
        $regex = "/$regex/";
        $res = $this->getHttpResponse($sandbox);
        $header = $this->getParameter('header');

        if (!$res->hasHeader($header)) {
            return false;
        }
        $headers = $res->getHeader($header);
        return preg_match($regex, $headers[0]);
    }
}
