<?php

declare(strict_types=1);

namespace CoiSA\Proxy\Test\Unit\Regression;

use CoiSA\Proxy\Http\Client\ProxyClient;
use CoiSA\Proxy\Http\Message\ProxyUriFactory;
use CoiSA\Proxy\Http\Server\Middleware\ProxyMiddleware;
use CoiSA\Proxy\Http\Server\RequestHandler\ProxyRequestHandler;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\ServerRequestFactory;
use Laminas\Diactoros\StreamFactory;
use Laminas\Diactoros\UriFactory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ProxyCompositionTest extends TestCase
{
    public function testCompleteAndStandaloneMappingsApplyThePrefixOnceAndKeepTheTarget(): void
    {
        $targets = [
            'https://example.invalid/api',
            'https://example.invalid',
            'https://example.invalid/',
            'https://example.invalid/api/',
        ];
        $requests = new ServerRequestFactory();
        foreach ($targets as $target) {
            foreach (['composed', 'client', 'handler', 'middleware'] as $mode) {
                $uriFactory = new ProxyUriFactory($target, new UriFactory());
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
                $request = $requests->createServerRequest('GET', 'https://outside.invalid/items?q=synthetic');
                $client = new ProxyClient($uriFactory, $recorder, new StreamFactory());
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
        $factory = new ProxyUriFactory('https://example.invalid/api', new UriFactory());
        self::assertSame('/api/apiary/items', $factory->createUri('https://example.invalid/apiary/items')->getPath());
    }
}
