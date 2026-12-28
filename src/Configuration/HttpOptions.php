<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Configuration;

use KaririCode\DataFlow\Exception\SourceConfigurationException;

/**
 * Transport options of HttpSource: timeout, headers and the SSRF host allowlist.
 *
 * With allowedHosts set, requests go only to those hosts and redirects are
 * not followed (fail closed): a 3xx surfaces as a protocol error instead of
 * reaching an unlisted host. Without it, a redirect to another host drops the
 * Authorization and Cookie headers and keeps the others, such as X-Api-Key.
 *
 * With ext-curl, timeoutSeconds limits the whole request, redirects included.
 * Without it, the limit is for each read, so a server that sends slowly can
 * take longer. The size of a response has no limit.
 *
 * Preconditions: timeoutSeconds >= 1; header names and values contain no
 * CR or LF (header injection); hosts are compared case-insensitively
 * (DF_5123).
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism); Spec V4.3 §8.3 (fail closed).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Configuration\HttpOptions;
 *
 * $options = new HttpOptions(
 *     timeoutSeconds: 10,
 *     headers: ['Authorization' => 'Bearer s3cr3t'],
 *     allowedHosts: ['API.example.com'],
 * );
 *
 * assert($options->allows('api.example.com'));
 * assert(!$options->allows('169.254.169.254'));
 * ```
 *
 * References: OWASP SSRF Prevention Cheat Sheet.
 *
 * @see https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html
 * @since 5.0.0
 *
 * @api
 */
final readonly class HttpOptions
{
    /** @var list<string> */
    public array $allowedHosts;

    /**
     * @param array<string, string> $headers
     * @param array<array-key, string> $allowedHosts
     */
    public function __construct(
        public int $timeoutSeconds = 30,
        public array $headers = [],
        array $allowedHosts = [],
    ) {
        if ($timeoutSeconds < 1) {
            throw SourceConfigurationException::timeoutBelowOne();
        }

        foreach ($headers as $name => $value) {
            if (preg_match('/[\r\n]/', $name . $value) === 1) {
                throw SourceConfigurationException::headerHasLineBreak();
            }
        }

        $this->allowedHosts = array_values(array_map(strtolower(...), $allowedHosts));
    }

    public function restrictsHosts(): bool
    {
        return $this->allowedHosts !== [];
    }

    public function allows(string $host): bool
    {
        return !$this->restrictsHosts() || in_array(strtolower($host), $this->allowedHosts, strict: true);
    }
}
