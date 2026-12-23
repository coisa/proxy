<?php

declare(strict_types=1);
namespace CoiSA\Proxy\Test\Unit\Regression;

use CoiSA\Proxy\Http\Client\ProxyClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\Stream;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

final class ProxyResponseBodyTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/src/Http/Client/ProxyClient.php';
    }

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
        $factory = new Psr17Factory();
        $client = new ProxyClient($factory, $transport, $factory);
        $result = $client->sendRequest(new Request('GET', 'https://example.invalid/items'));
        self::assertSame(1, $transport->calls);
        return $result;
    }
    public function testPreservesBytesStreamIdentityAndReadPosition(): void
    {
        foreach ([['hello', 0], ['', 0], ["\x00\xffsynthetic\x00", 0], ['hello', 2]] as list($bytes, $position)) {
            $stream = Stream::create($bytes);
            $stream->seek($position);
            $response = new Response(206, ['X-Synthetic' => 'one'], $stream);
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
        $response = new Response(200, [], $stream);
        $result = $this->proxy($response);
        self::assertSame($stream, $result->getBody());
        self::assertSame('synthetic', $result->getBody()->getContents());
    }
}
