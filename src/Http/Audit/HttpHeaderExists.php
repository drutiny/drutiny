<?php

namespace Drutiny\Http\Audit;

use Drutiny\Attribute\Parameter;
use Drutiny\Sandbox\Sandbox;
use GuzzleHttp\Exception\RequestException;
use Psr\Http\Message\ResponseInterface;
use Drutiny\Attribute\AuditDoc;

/**
 *
 * @Token(
 *  name = "header_value",
 *  description = "The value to check against.",
 *  type = "string"
 * )
 * @Token(
 *  name = "request_error",
 *  description = "If the request failed, this token will contain the error message.",
 *  type = "string"
 * )
 */
#[AuditDoc(
    description: 'Checks a response header exists.',
    group: 'HTTP and HTML',
    tokens: ['header', 'header_value', 'request_error'],
)]
class HttpHeaderExists extends Http
{

    public function configure():void
    {
         $this->addParameter(
             'header',
             Parameter::OPTIONAL,
             'The HTTP header to check the value of.'
         );
        $this->HttpTrait_configure();
    }


  /**
   *
   */
    public function audit(Sandbox $sandbox)
    {
        try {
            $this->set('header', $this->getParameter('header'));
            $res = $this->getHttpResponse($sandbox);
            if ($has_header = $res->hasHeader($this->getParameter('header'))) {
                $headers = $res->getHeader($this->getParameter('header'));
                $this->set('header_value', $headers[0]);
            }
            return $has_header;
        } catch (RequestException $e) {
            $this->logger->error($e->getMessage());
            $this->set('request_error', $e->getMessage());
        }
        return false;
    }
}
