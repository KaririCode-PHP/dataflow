<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\DataFlow\Configuration\HttpOptions;
use KaririCode\DataFlow\Configuration\HttpPagination;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Core\Source\HttpSource;
use KaririCode\DataFlow\Exception\SourceProtocolException;
use KaririCode\DataFlow\Exception\SourceReadFailedException;
use KaririCode\DataFlow\Tests\Fixture\HttpServer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What HttpSource requests page after page, and what it makes of the answers, through both transports. */
#[CoversClass(HttpSource::class)]
#[PreserveGlobalState(false)]
#[RunTestsInSeparateProcesses]
final class HttpSourceTest extends TestCase
{
    private HttpServer $server;

    protected function setUp(): void
    {
        $this->server = HttpServer::start(__DIR__ . '/http_fixture_router.php');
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

    #[Test]
    public function itsNameIsTheHostOfTheUrl(): void
    {
        $source = new HttpSource('HTTPS://api.example.com/items?api_key=s3cr3t', static fn(array $body): array => $body);

        self::assertSame('http:api.example.com', $source->name());
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function cursorUrls(): iterable
    {
        yield 'first parameter' => ['/echo', ['/echo', '/echo?after=a%26b']];
        yield 'further parameter' => ['/echo?size=1', ['/echo?size=1', '/echo?size=1&after=a%26b']];
    }

    /** @param list<string> $requested */
    #[DataProvider('cursorUrls')]
    #[Test]
    public function theCursorBecomesAnEncodedQueryParameter(string $path, array $requested): void
    {
        $next    = static fn(array $body): ?string => str_contains($body[0]['uri'], 'after=') ? null : 'a&b';
        $records = $this->drain($path, HttpPagination::byCursor($next, cursorParam: 'after'));

        self::assertSame($requested, array_map(static fn(DataRecord $r): string => $r->payload()['uri'], $records));
        self::assertSame([0, 1], array_map(static fn(DataRecord $r): int => $r->index(), $records));
    }

    #[Test]
    public function noPageIsReadBeyondTheLimit(): void
    {
        $next = static fn(array $body, int $page): int => $page + 1;

        self::assertCount(2, $this->drain('/echo?page={page}', HttpPagination::byPage($next, maxPages: 2)));
    }

    #[Group('fail-closed')]
    #[Test]
    public function aPageThatFollowsItselfIsRefused(): void
    {
        $this->expectException(SourceProtocolException::class);
        $this->expectExceptionMessage('did not advance past page 1');
        $this->drain('/echo', HttpPagination::byPage(static fn(array $body, int $page): int => $page));
    }

    #[Test]
    public function scalarsAreWrapped(): void
    {
        $url     = "http://127.0.0.1:{$this->server->port}/scalar";
        $source  = new HttpSource($url, static fn(array $body): array => [$body['data']]);
        $records = iterator_to_array($source->cursor(), false);

        self::assertSame(['value' => 5], $records[0]->payload());
    }

    #[DataProvider('transports')]
    #[Test]
    public function jsonIsAskedForNextToTheHeadersOfTheCaller(bool $curl): void
    {
        $this->useTransport($curl);
        $records = $this->drain('/echo', options: new HttpOptions(headers: ['X-Tenant' => 't1']));

        self::assertSame(['accept' => 'application/json', 'x-tenant' => 't1'], $records[0]->payload()['headers']);
    }

    #[DataProvider('transports')]
    #[Group('fail-closed')]
    #[Test]
    public function aBodyWithTheStatus300IsRefused(bool $curl): void
    {
        $this->useTransport($curl);

        try {
            $this->drain('/multiple');
            self::fail('the body of a 300 must not be read as records');
        } catch (SourceProtocolException $e) {
            self::assertSame(300, $e->status);
        }
    }

    #[DataProvider('transports')]
    #[Test]
    public function aServerThatDoesNotAnswerIsAReadFailure(bool $curl): void
    {
        $this->useTransport($curl);
        $unused  = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($unused, false);
        fclose($unused);

        $this->expectException(SourceReadFailedException::class);
        iterator_to_array(new HttpSource("http://{$address}/", static fn(array $body): array => $body)->cursor());
    }

    #[DataProvider('transports')]
    #[Test]
    public function aSlowServerIsAReadFailureAfterTheTimeout(bool $curl): void
    {
        $this->useTransport($curl);

        $this->expectException(SourceReadFailedException::class);
        $this->drain('/slow', options: new HttpOptions(timeoutSeconds: 1));
    }

    private function useTransport(bool $curl): void
    {
        if ($curl && !extension_loaded('curl')) {
            self::markTestSkipped('needs ext-curl');
        }

        if (!$curl) {
            require_once __DIR__ . '/../../Fixture/without_curl.php';
        }
    }

    /** @return list<DataRecord> */
    private function drain(string $path, HttpPagination $pagination = new HttpPagination(), HttpOptions $options = new HttpOptions()): array
    {
        $source = new HttpSource("http://127.0.0.1:{$this->server->port}{$path}", static fn(array $body): array => $body, $pagination, $options);

        return iterator_to_array($source->cursor(), false);
    }
}
