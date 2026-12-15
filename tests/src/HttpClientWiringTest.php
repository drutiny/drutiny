<?php

namespace DrutinyTests;

use Drutiny\DependencyInjection\RegistryLocatorPass;
use Drutiny\Http\Client;
use Drutiny\Http\MiddlewareInterface;
use Drutiny\Settings;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Psr\Http\Message\RequestInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

class TestRequestMiddleware implements MiddlewareInterface
{
    public function __construct(private string $value, private array &$calls)
    {
    }

    public function handle(RequestInterface $request): RequestInterface
    {
        $this->calls[] = $this->value;
        return $request->withAddedHeader('X-Test-Order', $this->value);
    }
}

class HttpClientWiringTest extends KernelTestCase
{
    public function testBothHttpServicesUseOrderedMiddlewareAndInjectedLogger(): void
    {
        $container = new ContainerBuilder();
        $container->register('first.middleware', TestRequestMiddleware::class)->setSynthetic(true)->setPublic(true)->addTag('http.middleware');
        $container->register('second.middleware', TestRequestMiddleware::class)->setSynthetic(true)->setPublic(true)->addTag('http.middleware');
        $container->register(Settings::class)->setSynthetic(true)->setPublic(true);
        $container->register(FilesystemAdapter::class)->setSynthetic(true)->setPublic(true);
        $container->register(LoggerInterface::class)->setSynthetic(true)->setPublic(true);
        $container->register(Client::class)->setAutowired(true)->setPublic(true);
        $container->register('http.client', Client::class)->setAutowired(true)->setPublic(true)->setShared(false);
        $container->addCompilerPass(new RegistryLocatorPass(
            'http.middleware',
            'http.middleware.registry',
            [Client::class, 'http.client']
        ));
        $container->compile();

        $settings = new Settings(new Container(new ParameterBag([
            'http.middleware.registry' => $container->getParameter('http.middleware.registry'),
        ])));
        $handler = new TestHandler();
        $logger = new Logger('http-test', [$handler]);
        $container->set(Settings::class, $settings);
        $container->set(FilesystemAdapter::class, $this->container->get(FilesystemAdapter::class));
        $container->set(LoggerInterface::class, $logger);

        $clients = [$container->get(Client::class), $container->get('http.client')];
        $this->assertFalse($container->initialized('first.middleware'));
        $this->assertFalse($container->initialized('second.middleware'));
        $calls = [];
        $container->set('first.middleware', new TestRequestMiddleware('first', $calls));
        $container->set('second.middleware', new TestRequestMiddleware('second', $calls));

        foreach ($clients as $client) {
            $mock = new MockHandler([new Response(200)]);
            $http = $client->create(['handler' => HandlerStack::create($mock)]);
            $this->assertSame(200, $http->request('POST', 'https://example.invalid/')->getStatusCode());
            $this->assertSame(['first', 'second'], $mock->getLastRequest()->getHeader('X-Test-Order'));
        }

        $this->assertSame(['first', 'second', 'first', 'second'], $calls);
        $this->assertTrue($handler->hasInfoRecords());
    }
}
