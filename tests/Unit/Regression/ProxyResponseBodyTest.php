<?php

declare(strict_types=1);

namespace CoiSA\Proxy\Test\Unit\Regression;

use CoiSA\Proxy\Http\Client\ProxyClient;
use Laminas\Diactoros\Request;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\StreamFactory;
use Laminas\Diactoros\UriFactory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

final class ProxyResponseBodyTest extends TestCase
{
    private function proxy(ResponseInterface $response): ResponseInterface
    {
        $transport = new class($response) implements ClientInterface {
            private $response;
            public $calls = 0;
            public function __construct(ResponseInterface $response)
            {
                $this->response = $response;
            }
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                ++$this->calls;
                return $this->response;
            }
        };
        $client = new ProxyClient(new UriFactory(), $transport, new StreamFactory());
        $result = $client->sendRequest(new Request('https://example.invalid/items', 'GET'));
        self::assertSame(1, $transport->calls);

        return $result;
    }

    public function testPreservesBytesStreamIdentityAndReadPosition(): void
    {
        $streams = new StreamFactory();
        foreach ([['hello', 0], ['', 0], ["\x00\xffsynthetic\x00", 0], ['hello', 2]] as list($bytes, $position)) {
            $stream = $streams->createStream($bytes);
            $stream->seek($position);
            $response = new Response($stream, 206, ['X-Synthetic' => 'one']);
            $result = $this->proxy($response);
            self::assertSame(substr($bytes, $position), $result->getBody()->getContents());
            self::assertSame($response, $result);
            self::assertSame($stream, $result->getBody());
            self::assertTrue($stream->isReadable());
        }
    }

    public function testDoesNotDetachAStreamThatCannotDetach(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->expects(self::never())->method('detach')->willReturn(null);
        $stream->method('getContents')->willReturn('synthetic');
        $response = new Response($stream);
        $result = $this->proxy($response);
        self::assertSame($stream, $result->getBody());
        self::assertSame('synthetic', $result->getBody()->getContents());
    }
}
