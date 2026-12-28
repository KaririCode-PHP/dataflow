<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\DataFlow\Configuration\HttpOptions;
use KaririCode\DataFlow\Core\Source\HttpSource;
use KaririCode\DataFlow\Exception\SourceException;
use KaririCode\DataFlow\Exception\SourceProtocolException;
use KaririCode\DataFlow\Tests\Fixture\HttpServer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What HttpSource sends and accepts across a redirect, through ext-curl and
 * through the http stream wrapper that replaces it.
 */
#[CoversClass(HttpSource::class)]
#[Group('security')]
#[PreserveGlobalState(false)]
#[RunTestsInSeparateProcesses]
final class HttpRedirectTest extends TestCase
{
    private const array CALLER_HEADERS = ['authorization' => 'Bearer s3cr3t', 'COOKIE' => 'session=s3cr3t', 'X-Api-Key' => 'k'];

    private HttpServer $server;

    protected function setUp(): void
    {
        $this->server = HttpServer::start(__DIR__ . '/redirect_fixture_router.php');
    }

    protected function tearDown(): void
    {
        $this->server->stop();
    }

    /** @return iterable<string, array{bool}> */
    public static function transports(): iterable
    {
        yield 'ext-curl' => [true];
        yield 'stream wrapper' => [false];
    }

    #[DataProvider('transports')]
    #[Group('fail-closed')]
    #[Test]
    public function credentialsStayWithTheHostTheyWereWrittenFor(bool $curl): void
    {
        $received = $this->follow($curl, 'http://localhost:{port}/other');

        self::assertSame(['x-api-key' => 'k'], $received['headers'], 'Authorization and Cookie must not reach another host');
        self::assertSame('/other', $received['uri']);
    }

    #[DataProvider('transports')]
    #[Group('fail-closed')]
    #[Test]
    public function credentialsStayWithThePortTheyWereWrittenFor(bool $curl): void
    {
        $other = HttpServer::start(__DIR__ . '/redirect_fixture_router.php');

        try {
            self::assertSame(['x-api-key' => 'k'], $this->follow($curl, "http://127.0.0.1:{$other->port}/other")['headers']);
        } finally {
            $other->stop();
        }
    }

    #[DataProvider('transports')]
    #[Test]
    public function aHeaderThatOnlyEndsLikeACredentialStillGoesAlong(bool $curl): void
    {
        $received = $this->follow($curl, 'http://localhost:{port}/other', new HttpOptions(headers: ['X-Cookie' => 'c']));

        self::assertSame(['x-cookie' => 'c'], $received['headers']);
    }

    #[DataProvider('transports')]
    #[Test]
    public function theNameOfAHostIsComparedWithoutItsCase(bool $curl): void
    {
        $target   = rawurlencode("HTTP://LOCALHOST:{$this->server->port}/v2");
        $received = $this->read($curl, "/dir/go?to={$target}", new HttpOptions(headers: self::CALLER_HEADERS), 'localhost');

        self::assertSame('Bearer s3cr3t', $received['headers']['authorization'] ?? null);
    }

    #[DataProvider('transports')]
    #[Test]
    public function credentialsFollowARedirectOnTheSameHost(bool $curl): void
    {
        $received = $this->follow($curl, 'http://127.0.0.1:{port}/v2?page=1');

        self::assertSame('/v2?page=1', $received['uri']);
        self::assertEquals(['authorization' => 'Bearer s3cr3t', 'cookie' => 'session=s3cr3t', 'x-api-key' => 'k'], $received['headers']);
    }

    /** @return iterable<string, array{bool, string, string}> */
    public static function relativeTargets(): iterable
    {
        foreach (self::transports() as $name => [$curl]) {
            yield "{$name}: absolute path" => [$curl, '/v2/items', '/v2/items'];
            yield "{$name}: sibling" => [$curl, 'items', '/dir/items'];
            yield "{$name}: same host without a scheme" => [$curl, '//127.0.0.1:{port}/items', '/items'];
            yield "{$name}: fragment" => [$curl, '/items#top', '/items'];
        }
    }

    #[DataProvider('relativeTargets')]
    #[Test]
    public function aRelativeTargetIsResolvedAgainstTheRequestedUrl(bool $curl, string $location, string $uri): void
    {
        self::assertSame($uri, $this->follow($curl, $location)['uri']);
    }

    #[DataProvider('transports')]
    #[Group('fail-closed')]
    #[Test]
    public function aRedirectOutOfHttpIsRefused(bool $curl): void
    {
        $this->expectException(SourceException::class);
        $this->follow($curl, 'file://' . __FILE__);
    }

    #[DataProvider('transports')]
    #[Test]
    public function fiveRedirectsAreFollowed(bool $curl): void
    {
        self::assertSame('/hops?left=0', $this->read($curl, '/hops?left=5', new HttpOptions())['uri']);
    }

    #[DataProvider('transports')]
    #[Group('fail-closed')]
    #[Test]
    public function aSixthRedirectIsRefused(bool $curl): void
    {
        $this->expectException(SourceException::class);
        $this->read($curl, '/hops?left=6', new HttpOptions());
    }

    #[DataProvider('transports')]
    #[Group('fail-closed')]
    #[Test]
    public function anAllowListRefusesEveryRedirect(bool $curl): void
    {
        try {
            $this->follow($curl, '/v2', new HttpOptions(allowedHosts: ['127.0.0.1']));
            self::fail('the body of a redirect must not be read as records');
        } catch (SourceProtocolException $e) {
            self::assertSame(302, $e->status);
        }
    }

    #[DataProvider('transports')]
    #[Group('fail-closed')]
    #[Test]
    public function aRedirectWithoutATargetIsRefused(bool $curl): void
    {
        $this->expectException(SourceProtocolException::class);
        $this->read($curl, '/dir/go', new HttpOptions());
    }

    #[DataProvider('transports')]
    #[Group('fail-closed')]
    #[Test]
    public function aTargetWithANullByteIsRefusedAsAFailureOfTheSource(bool $curl): void
    {
        $this->server->stop();
        $this->server = HttpServer::answering("HTTP/1.1 302 Found\r\nLocation: /ec\0ho\r\nContent-Length: 2\r\nConnection: close\r\n\r\n[]");

        $this->expectException(SourceException::class);
        $this->read($curl, '/', new HttpOptions());
    }

    /** @return array{uri: string, headers: array<string, string>} */
    private function follow(bool $curl, string $location, ?HttpOptions $options = null): array
    {
        $target = rawurlencode(str_replace('{port}', (string) $this->server->port, $location));

        return $this->read($curl, "/dir/go?to={$target}", $options ?? new HttpOptions(headers: self::CALLER_HEADERS));
    }

    /** @return array{uri: string, headers: array<string, string>} */
    private function read(bool $curl, string $path, HttpOptions $options, string $host = '127.0.0.1'): array
    {
        if ($curl && !extension_loaded('curl')) {
            self::markTestSkipped('needs ext-curl');
        }

        if (!$curl) {
            require_once __DIR__ . '/../../Fixture/without_curl.php';
        }

        $source  = new HttpSource("http://{$host}:{$this->server->port}{$path}", static fn(array $body): array => $body, options: $options);
        $records = iterator_to_array($source->cursor(), false);

        return $records[0]->payload();
    }
}
