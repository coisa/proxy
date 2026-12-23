<?php

declare(strict_types=1);
namespace CoiSA\Proxy\Test\Unit\Regression;

use CoiSA\Proxy\Http\Client\ProxyClient;
use CoiSA\Proxy\Http\Message\ProxyUriFactory;
use CoiSA\Proxy\Http\Server\Middleware\ProxyMiddleware;
use CoiSA\Proxy\Http\Server\RequestHandler\ProxyRequestHandler;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ProxyCompositionTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        foreach ([
            'Http/Client/ProxyClient.php',
            'Http/Message/ProxyUriFactory.php',
            'Http/Server/Middleware/ProxyMiddleware.php',
            'Http/Server/RequestHandler/ProxyRequestHandler.php',
        ] as $file) {
            require_once dirname(__DIR__, 3) . '/src/' . $file;
        }
    }

    public function testCompleteAndStandaloneMappingsApplyThePrefixOnceAndKeepTheTarget(): void
    {
        $targets = [
            'https://example.invalid/api',
            'https://example.invalid',
            'https://example.invalid/',
            'https://example.invalid/api/',
        ];
        foreach ($targets as $target) {
            foreach (['composed', 'client', 'handler', 'middleware'] as $mode) {
                $factory = new Psr17Factory();
                $uriFactory = new ProxyUriFactory($target, $factory);
                $recorder = new class implements ClientInterface, RequestHandlerInterface {
                    public $seen = [];
                    public function sendRequest(RequestInterface $request): ResponseInterface
                    {
                        $this->seen[] = $request;
                        return new Response();
                    }
                    public function handle(ServerRequestInterface $request): ResponseInterface
                    {
                        return $this->sendRequest($request);
                    }
                };
                $request = new ServerRequest('GET', 'https://outside.invalid/items?q=synthetic');
                $client = new ProxyClient($uriFactory, $recorder, $factory);
                $handler = new ProxyRequestHandler($client);
                if ($mode === 'client') {
                    $client->sendRequest($request);
                } elseif ($mode === 'handler') {
                    $handler->handle($request);
                } else {
                    (new ProxyMiddleware($uriFactory))->process($request, $mode === 'composed' ? $handler : $recorder);
                }
                self::assertCount(1, $recorder->seen);
                $actual = $recorder->seen[0]->getUri();
                $expected = rtrim($target, '/') . '/items?q=synthetic';
                self::assertSame($expected, (string) $actual, $target . ' / ' . $mode);
                self::assertSame('example.invalid', $actual->getHost());
                self::assertSame((string) $actual, (string) $uriFactory->createUri((string) $actual));
            }
        }
        $factory = new ProxyUriFactory('https://example.invalid/api', new Psr17Factory());
        self::assertSame('/api/apiary/items', $factory->createUri('https://example.invalid/apiary/items')->getPath());
    }
}
