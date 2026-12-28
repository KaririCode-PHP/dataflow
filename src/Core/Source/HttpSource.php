<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Source;

use KaririCode\DataFlow\Exception\SourceReadFailedException;
use KaririCode\DataFlow\Configuration\HttpOptions;
use KaririCode\DataFlow\Configuration\HttpPagination;
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Exception\SourceConfigurationException;
use KaririCode\DataFlow\Exception\SourceProtocolException;

/**
 * Paginated JSON REST source (page-number or cursor pagination).
 *
 * PAGINATION
 * ----------
 * - Page-based: '{page}' in the URL template; $nextPage($body, $page)
 *   returns the next page number or null.
 * - Cursor-based: $nextCursor($body) returns the next cursor or null; it is
 *   appended as the $cursorParam query parameter.
 * - Neither: a single request.
 * The run stops when the extractor yields no records, the paginator
 * returns null, or $maxPages is reached. A paginator that does not advance
 * (same or lower page, repeated cursor) aborts the run instead of looping
 * forever.
 *
 * SECURITY
 * --------
 * - Only http:// and https:// URLs are accepted, including redirects
 *   (at most 5), so the fallback stream wrapper can never read file://.
 *   With an allow-list in HttpOptions, redirects are not followed.
 * - A redirect to another scheme, host or port gets no Authorization and no
 *   Cookie header; the other headers of HttpOptions go along.
 * - Error messages name the host and never the URL: API keys passed as
 *   query parameters never reach logs or dead-letter reasons.
 *
 * Uses ext-curl when available, the http stream wrapper otherwise. Items
 * that are not arrays are wrapped as ['value' => $item].
 *
 * Preconditions: an http(s) URL whose host HttpOptions allows (DF_5123); JSON
 * responses.
 *
 * Thread-safety: no state between runs; every cursor issues its own requests;
 * one run at a time per instance.
 *
 * Side effects: iterating sends one HTTP GET per page to the configured
 * host.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * // illustrative: calls an HTTP server that answers paginated JSON
 * use KaririCode\DataFlow\Configuration\HttpOptions;
 * use KaririCode\DataFlow\Configuration\HttpPagination;
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\HttpSource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $source = new HttpSource(
 *     urlTemplate: 'https://api.example.com/users?page={page}',
 *     recordExtractor: static fn(array $body): array => $body['data'],
 *     pagination: HttpPagination::byPage(
 *         static fn(array $body, int $page): ?int => $body['has_more'] ? $page + 1 : null,
 *         maxPages: 50,
 *     ),
 *     options: new HttpOptions(allowedHosts: ['api.example.com']),
 * );
 * $sink = new ArraySink();
 * DataFlow::pipeline()->from($source)->into($sink)->run();
 * ```
 *
 * References: RFC 9110, HTTP Semantics.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110
 * @since 4.1.0
 *
 * @api
 */
final class HttpSource implements Source
{
    private const int MAX_REDIRECTS = 5;

    private readonly \Closure $recordExtractor;

    /** @param callable(array<array-key, mixed>): mixed $recordExtractor */
    public function __construct(
        private readonly string $urlTemplate,
        callable $recordExtractor,
        private readonly HttpPagination $pagination = new HttpPagination(),
        private readonly HttpOptions $options = new HttpOptions(),
    ) {
        $this->recordExtractor = $recordExtractor(...);
        $firstUrl              = str_replace('{page}', '1', $urlTemplate);
        $scheme                = strtolower((string) parse_url($firstUrl, \PHP_URL_SCHEME));

        if (!in_array($scheme, ['http', 'https'], strict: true)) {
            throw SourceConfigurationException::schemeUnsupported($this->name());
        }

        if (!$options->allows((string) parse_url($firstUrl, \PHP_URL_HOST))) {
            throw SourceConfigurationException::hostNotAllowed($this->name());
        }
    }

    #[\Override]
    public function open(): void {}

    #[\Override]
    public function cursor(): DataCursor
    {
        return new DataCursor($this->generate());
    }

    #[\Override]
    public function count(): ?int
    {
        return null; // Unknown without draining every page.
    }

    #[\Override]
    public function close(): void {}

    #[\Override]
    public function name(): string
    {
        $host = parse_url(str_replace('{page}', '1', $this->urlTemplate), \PHP_URL_HOST);

        return 'http:' . (is_string($host) ? $host : 'unknown');
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function generate(): \Generator
    {
        $index = 0;

        foreach ($this->pages() as $body) {
            $records = ($this->recordExtractor)($body);

            if (!is_array($records) || $records === []) {
                return;
            }

            foreach ($records as $item) {
                yield new ImmutableRecord($index++, is_array($item) ? $item : ['value' => $item]);
            }
        }
    }

    /** @return \Generator<int, array<array-key, mixed>> */
    private function pages(): \Generator
    {
        $position = [1, null];
        $seen     = [];

        for ($read = 1; ; ++$read) {
            $body = $this->fetch($this->buildUrl(...$position));

            yield $body;

            if ($this->pagination->reachedLimit($read)) {
                return;
            }

            $position = $this->nextPosition(body: $body, page: $position[0], seen: $seen);

            if ($position === null) {
                return;
            }
        }
    }

    /**
     * @param  array<array-key, mixed> $body
     * @param  array<string, true>     $seen
     * @return array{int, ?string}|null
     */
    private function nextPosition(array $body, int $page, array &$seen): ?array
    {
        if ($this->pagination->nextPage !== null) {
            $next = ($this->pagination->nextPage)($body, $page);

            if ($next !== null && $next <= $page) {
                throw SourceProtocolException::paginationStalled($this->name(), $page);
            }

            return $next === null ? null : [$next, null];
        }

        $cursor = $this->pagination->nextCursor === null ? null : ($this->pagination->nextCursor)($body);

        if ($cursor === null || $cursor === '') {
            return null;
        }

        if (isset($seen[$cursor])) {
            throw SourceProtocolException::cursorRepeated($this->name());
        }

        $seen[$cursor] = true;

        return [$page, $cursor];
    }

    private function buildUrl(int $page, ?string $cursor): string
    {
        $url = str_replace('{page}', (string) $page, $this->urlTemplate);

        if ($cursor === null) {
            return $url;
        }

        return $url . (str_contains($url, '?') ? '&' : '?')
            . rawurlencode($this->pagination->cursorParam) . '=' . rawurlencode($cursor);
    }

    /** @return array<array-key, mixed> */
    private function fetch(string $url): array
    {
        $raw = function_exists('curl_init') ? $this->fetchViaCurl($url) : $this->fetchViaStream($url);

        try {
            $decoded = json_decode($raw, associative: true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw SourceProtocolException::invalidJsonBody($this->name(), $e);
        }

        return is_array($decoded) ? $decoded : ['data' => $decoded];
    }

    private function fetchViaCurl(string $url): string
    {
        $handle = curl_init($url);

        if ($handle === false) {
            throw SourceReadFailedException::curlNotInitialised($this->name());
        }

        curl_setopt_array($handle, $this->curlOptions());
        $response = curl_exec($handle);
        $status   = (int) curl_getinfo($handle, \CURLINFO_HTTP_CODE);
        $error    = curl_error($handle);

        if (!is_string($response) || $error !== '') {
            throw SourceReadFailedException::curlFailed($this->name(), curl_errno($handle));
        }

        if ($status >= 300) {
            throw SourceProtocolException::statusNotOk($this->name(), $status);
        }

        return $response;
    }

    /** @return array<int, mixed> */
    private function curlOptions(): array
    {
        $follow  = !$this->options->restrictsHosts(); // allowlist: never follow redirects (fail closed)
        $options = [
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_TIMEOUT        => $this->options->timeoutSeconds,
            \CURLOPT_CONNECTTIMEOUT => min(10, $this->options->timeoutSeconds),
            \CURLOPT_FOLLOWLOCATION => $follow,
            \CURLOPT_MAXREDIRS      => self::MAX_REDIRECTS,
            \CURLOPT_HTTPHEADER     => $this->headerLines(),
        ];

        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $options[\CURLOPT_PROTOCOLS_STR]       = 'http,https';
            $options[\CURLOPT_REDIR_PROTOCOLS_STR] = 'http,https';
        } else {
            $options[\CURLOPT_PROTOCOLS]       = \CURLPROTO_HTTP | \CURLPROTO_HTTPS;
            $options[\CURLOPT_REDIR_PROTOCOLS] = \CURLPROTO_HTTP | \CURLPROTO_HTTPS;
        }

        return $options;
    }

    /**
     * The wrapper would repeat every header at each redirect, so it follows none and this
     * method does, as libcurl does for the other transport.
     */
    private function fetchViaStream(string $url): string
    {
        $headers   = $this->headerLines();
        $remaining = $this->options->restrictsHosts() ? 0 : self::MAX_REDIRECTS;

        while (true) {
            [$status, $location, $body] = $this->requestViaStream($url, $headers);

            if ($status < 300) {
                return $body;
            }

            $next = $location === null || $remaining-- === 0 ? null : self::redirectTarget($url, $location);

            if ($next === null) {
                throw SourceProtocolException::statusNotOk($this->name(), $status);
            }

            $headers = self::origin($next) === self::origin($url) ? $headers : self::withoutCredentials($headers);
            $url     = $next;
        }
    }

    /**
     * @param  list<string> $headers
     * @return array{int, ?string, string} status, Location and body
     */
    private function requestViaStream(string $url, array $headers): array
    {
        $context = stream_context_create(['http' => [
            'timeout'         => $this->options->timeoutSeconds,
            'header'          => implode("\r\n", $headers),
            'follow_location' => 0,
            'ignore_errors'   => false,
        ]]);
        $body = @file_get_contents($url, false, $context);

        if ($body === false) {
            throw SourceReadFailedException::requestFailed($this->name());
        }

        $head     = implode("\n", array_map(strval(...), http_get_last_response_headers() ?? []));
        $status   = preg_match('~.*^HTTP/\S+ (\d{3})~ms', $head, $match) === 1 ? (int) $match[1] : 0; // the last one: a 1xx can precede it
        $location = preg_match('~^Location:[ \t]*(\S+)~im', $head, $match) === 1 ? $match[1] : null;

        return [$status, $location, $body];
    }

    /**
     * The absolute URL of a Location header, or null when it leaves http and https or has a
     * control character. Dot segments (RFC 3986 §5.2.4) stay as they are: the server resolves them.
     */
    private static function redirectTarget(string $url, string $location): ?string
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $location) === 1) {
            return null;
        }

        $location = explode('#', $location, 2)[0];

        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $location) === 1) {
            return preg_match('~^https?://~i', $location) === 1 ? $location : null;
        }

        if (preg_match('~^(https?:)(//[^/?#]*)([^?#]*)~i', $url, $base) !== 1) {
            return null;
        }

        [, $scheme, $authority, $path] = $base;

        return match (true) {
            str_starts_with($location, '//') => $scheme . $location,
            str_starts_with($location, '/')  => $scheme . $authority . $location,
            str_starts_with($location, '?')  => $scheme . $authority . $path . $location,
            default                          => $scheme . $authority . (substr($path, 0, (int) strrpos($path, '/') + 1) ?: '/') . $location,
        };
    }

    /** Scheme, host and port: a header with a credential belongs to one origin. */
    private static function origin(string $url): string
    {
        $scheme = strtolower((string) parse_url($url, \PHP_URL_SCHEME));
        $port   = parse_url($url, \PHP_URL_PORT);

        return $scheme . '://' . strtolower((string) parse_url($url, \PHP_URL_HOST)) . ':'
            . (is_int($port) ? $port : ($scheme === 'https' ? 443 : 80));
    }

    /**
     * @param  list<string> $headers
     * @return list<string>
     */
    private static function withoutCredentials(array $headers): array
    {
        return array_values(array_filter($headers, static fn(string $line): bool => preg_match('/^\s*(authorization|cookie)\s*:/i', $line) !== 1));
    }

    /** @return list<string> */
    private function headerLines(): array
    {
        $lines = ['Accept: application/json'];

        foreach ($this->options->headers as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }

        return $lines;
    }
}
