<?php

declare(strict_types=1);

use CoiSA\Proxy\Container\ServiceProvider\ProxyServiceProvider;
use CoiSA\Proxy\Http\Message\ProxyUriFactory;
use CoiSA\Proxy\Http\Server\Middleware\ProxyMiddleware;
use CoiSA\Proxy\Http\Server\RequestHandler\ProxyRequestHandler;
use CoiSA\Proxy\Test\Functional\Container\ContainerFactory;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$container = ContainerFactory::createServiceProviderContainer();
foreach ((new ProxyServiceProvider())->getFactories() as $id => $factory) {
    $service = $factory($container);
    assert($id === 'config' ? is_array($service) : $service instanceof $id);
}
assert($container->get('config')[ProxyUriFactory::class] === ContainerFactory::DEFAULT_PROXY_URI);
assert((string) $container->get(ProxyUriFactory::class)->getTargetUri() === ContainerFactory::DEFAULT_PROXY_URI);

$factory = $container->get(ProxyUriFactory::class);
$factory->setTargetUri('https://proxy.example.invalid/api/');
$mapped = $factory->createUri('https://client.example.invalid/items?q=1');
assert((string) $mapped === 'https://proxy.example.invalid/api/items?q=1');
assert((string) $factory->createUri((string) $mapped) === (string) $mapped);

$container = ContainerFactory::createContainer();
$request = new ServerRequest('GET', 'https://client.example.invalid/items');
$handler = $container->get(ProxyRequestHandler::class);
$middleware = $container->get(ProxyMiddleware::class);
$response = $handler->handle($request);
assert($response instanceof ResponseInterface);
assert($response->getBody()->getContents() === 'fixture');
assert($middleware->process($request, $handler) instanceof ResponseInterface);

echo "PHP 7.1 compatibility checks passed.\n";
