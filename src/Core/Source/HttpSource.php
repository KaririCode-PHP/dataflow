<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Source;

use KaririCode\DataFlow\Configuration\HttpOptions;
use KaririCode\DataFlow\Configuration\HttpPagination;
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Exception\SourceConfigurationException;
use KaririCode\DataFlow\Exception\SourceProtocolException;
use KaririCode\DataFlow\Exception\SourceRuntimeException;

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
 * - Error messages carry the URL without query string or credentials:
 *   API keys passed as query parameters never reach logs or DLQ reasons.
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
 *    new HttpSource(
 *        urlTemplate: 'https://api.example.com/users?page={page}',
 *        recordExtractor: fn(array $body): array => $body['data'],
 *        nextPageExtractor: fn(array $body, int $page): ?int => $body['has_more'] ? $page + 1 : null,
 *        headers: ['Authorization' => 'Bearer ' . $token],
 *    )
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
            throw SourceConfigurationException::invalidConfiguration($this->name(), 'only http:// and https:// URLs are supported');
        }

        if (!$options->allows((string) parse_url($firstUrl, \PHP_URL_HOST))) {
            throw SourceConfigurationException::invalidConfiguration($this->name(), 'host is not in HttpOptions::$allowedHosts');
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
                throw SourceProtocolException::protocolError($this->name(), "pagination did not advance (page {$page} -> {$next})");
            }

            return $next === null ? null : [$next, null];
        }

        $cursor = $this->pagination->nextCursor === null ? null : ($this->pagination->nextCursor)($body);

        if ($cursor === null || $cursor === '') {
            return null;
        }

        if (isset($seen[$cursor])) {
            throw SourceProtocolException::protocolError($this->name(), 'pagination cursor repeated');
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
            throw SourceProtocolException::protocolError($this->name(), "invalid JSON body ({$e->getMessage()}) from " . $this->redact($url));
        }

        return is_array($decoded) ? $decoded : ['data' => $decoded];
    }

    private function fetchViaCurl(string $url): string
    {
        $handle = curl_init($url);

        if ($handle === false) {
            throw SourceRuntimeException::readFailed($this->name(), 'cURL initialisation failed for ' . $this->redact($url));
        }

        curl_setopt_array($handle, $this->curlOptions());
        $response = curl_exec($handle);
        $status   = (int) curl_getinfo($handle, \CURLINFO_HTTP_CODE);
        $error    = curl_error($handle);

        if (!is_string($response) || $error !== '') {
            throw SourceRuntimeException::readFailed($this->name(), "cURL error '{$error}' for " . $this->redact($url));
        }

        if ($status >= 300) {
            throw SourceProtocolException::protocolError($this->name(), "HTTP {$status} for " . $this->redact($url));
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

    private function fetchViaStream(string $url): string
    {
        $context = stream_context_create(['http' => [
            'timeout'         => $this->options->timeoutSeconds,
            'header'          => implode("\r\n", $this->headerLines()),
            'follow_location' => $this->options->restrictsHosts() ? 0 : 1,
            'max_redirects'   => self::MAX_REDIRECTS,
            'ignore_errors'   => false,
        ]]);
        $response = @file_get_contents($url, false, $context);

        if ($response === false) {
            throw SourceRuntimeException::readFailed($this->name(), 'request failed for ' . $this->redact($url));
        }

        return $response;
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

    private function redact(string $url): string
    {
        $parts = parse_url($url);

        if (!is_array($parts) || !isset($parts['host'])) {
            return '[unparseable url]';
        }

        return ($parts['scheme'] ?? 'http') . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . ($parts['path'] ?? '');
    }
}
