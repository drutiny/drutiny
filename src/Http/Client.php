<?php

namespace Drutiny\Http;

use Drutiny\Settings;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\MessageFormatter;
use Kevinrob\GuzzleCache\CacheMiddleware;
use Kevinrob\GuzzleCache\Storage\Psr6CacheStorage;
use Kevinrob\GuzzleCache\Strategy\PrivateCacheStrategy;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;

class Client
{
    public function __construct(
        protected Settings $settings,
        protected FilesystemAdapter $cache,
        protected ContainerInterface $container,
        protected LoggerInterface $logger,
    ) {
    }

    /**
     * Factory method to create a new guzzle client instance.
     */
    public function create(array $config = []):ClientInterface
    {
        if (!isset($config['handler'])) {
            $config['handler'] = HandlerStack::create();
        }

        foreach ($this->settings->get('http.middleware.registry') as $id) {
            $service = $this->container->get($id);
            $config['handler']->push(Middleware::mapRequest(function (RequestInterface $request) use ($service) {
                return $service->handle($request);
            }), $id);
        }

        $message_format = "{code} {phrase} {uri} {error}\n\n{res_headers}\n\n{res_body}";
        //"\n\nHTTP Request\n\n{req_headers}\n\n{req_body}";
        $formatter = new MessageFormatter($message_format);
        $config['handler']->push(Middleware::log($this->logger, $formatter));

        $config['handler']->unshift(cache_middleware($this->cache), 'cache');

        return new GuzzleClient($config);
    }
}

function cache_middleware($cache)
{
    static $middleware;
    if ($middleware) {
        return $middleware;
    }
    $storage = new Psr6CacheStorage($cache);
    $middleware = new CacheMiddleware(new PrivateCacheStrategy($storage));
    return $middleware;
}
