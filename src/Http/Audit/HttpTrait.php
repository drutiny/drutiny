<?php

namespace Drutiny\Http\Audit;

use Drutiny\Attribute\Parameter;
use Drutiny\Audit\Exception\ServiceNotInjectedException;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Http\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Psr\Http\Message\RequestInterface;

trait HttpTrait
{
    protected ?Client $httpClientFactory = null;

    public function setHttpClientFactory(Client $httpClientFactory): void
    {
        $this->httpClientFactory = $httpClientFactory;
    }

    protected function getHttpClientFactory(): Client
    {
        return $this->httpClientFactory ?? throw ServiceNotInjectedException::create($this, 'http.client', 'setHttpClientFactory');
    }

    public function configure():void
    {
        $this->addParameter(
            'use_cache',
            Parameter::OPTIONAL,
            'Indicator if Guzzle client should use cache middleware.'
        );
        $this->addParameter(
            'options',
            Parameter::OPTIONAL,
            'An options array passed to the Guzzle client request method.'
        );
        $this->addParameter(
            'force_ssl',
            Parameter::OPTIONAL,
            'Whether to force SSL',
            true
        );
        $this->addParameter(
            'method',
            Parameter::OPTIONAL,
            'Which method to use.',
            'GET'
        );
    }

    protected function getHttpResponse(Sandbox $sandbox)
    {

      // This allows policies to specify urls that still contain a domain.
        $url = $this->target->getUri();

        if (strpos($url, 'http') === false) {
            $url = 'https://' . $url;
        }

        if ($this->getParameter('force_ssl', false)) {
            $url = strtr($url, [
            'http://' => 'https://',
            ]);
        }

        $this->set('url', $url);

        $method = $this->getParameter('method', 'GET');

        $this->logger->info(__CLASS__ . ': ' . $method . ' ' . $url);
        $options = $this->getParameter('options', []);

        $handler = HandlerStack::create();

        $client = $this->getHttpClientFactory()->create([
          'cache' => $this->getParameter('use_cache', true),
          'handler' => $handler,
        ]);

        $handler->unshift(Middleware::mapRequest(function (RequestInterface $request) use ($sandbox) {
            $this->set('req_headers', $request->getHeaders());
            return $request;
        }));

        return $client->request($method, $url, $options);
    }
}
