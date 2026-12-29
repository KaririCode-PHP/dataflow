# Security Policy

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

Email [security@kariricode.org](mailto:security@kariricode.org) to report privately.

Report a vulnerability privately through
[GitHub security advisories](https://github.com/KaririCode-PHP/dataflow/security/advisories/new),
not in a public issue. Include the affected version, a description and, if
possible, a reproduction.

**Supported versions:** the latest release of the current major version.

Security-relevant behaviour:

- **HTTP source.** `HttpSource` accepts only `http://` and `https://` URLs,
  redirects included (at most 5), so the stream-wrapper fallback never
  reads `file://`. Hosts are open unless you set
  `HttpOptions::$allowedHosts`: with it, any other host is refused and
  redirects are not followed (fail closed). Without it, a URL built from
  user input can reach internal addresses (SSRF): set the list, and build
  URL templates from configuration, never from request data.
- **HTTP redirects.** Without `allowedHosts`, a redirect to another scheme,
  host or port gets no `Authorization` and no `Cookie` header. Every other
  header you set goes along, so a key in a header such as `X-Api-Key` can
  reach another host: set `allowedHosts` when you send one. With ext-curl the
  rule is libcurl's own, which compares the port and the scheme since 7.83.0.
- **HTTP time and size.** With ext-curl, `timeoutSeconds` limits the whole
  request, redirects included. Without it, the limit is for each read, so a
  server that sends slowly can hold a run for longer. The size of a response is
  not limited, and each one is held in memory: call only servers you trust.
- **Logged URLs.** Since 8.0.0 an error message names the source and the
  rule it broke, never the URL, so an API key passed in a URL does not reach
  logs or dead-letter reasons; an HTTP status is typed data on the failure
  (`SourceProtocolException::$status`).
- **Messages.** No message repeats a value of a record, a dependency's text
  or what a validator reported (E-047); they are typed data on the failure
  or its previous exception. Dead-letter reasons keep them for triage, and
  `LoggingBridge` writes them only with `exposeExceptionMessages: true`.
- **XML source.** `XmlSource` parses with network access disabled
  (`LIBXML_NONET`) and turns a malformed document into `SourceException`
  (DF_5121) instead of a truncated stream.
- **CSV and JSON sources.** A line that does not parse becomes a dead letter
  and never a record. Duplicate CSV headers, or a JSON document whose root is
  not an array, stop the run.
- **CSV sink.** Formula escaping (`escapeFormulas: true`) puts a `'` before a
  cell that is not a number and starts with `=`, `+`, `-`, `@`, a tab, a
  carriage return or a null byte, against CSV injection when a spreadsheet
  opens the file. It is off by default: turn it on for files people open. It
  does not change the header row, so do not take field names from user input.
- **XML sink.** A field name never becomes markup: an invalid element name is
  written as the `key` attribute of an `item`, and an invalid attribute name
  refuses the record. So does a name or a value with a character that XML 1.0
  excludes, or that is not UTF-8: one record cannot make the document unreadable.
- **Files.** Sinks and the checkpoint write the paths you give them; the
  checkpoint writes a temporary file and renames it, so a crash never
  leaves it half written. Characters of its name other than letters, digits,
  `_` and `-` become `_`, so the name cannot leave the directory, and a
  checkpoint that another name saved is not used. The checkpoint holds the
  position, a hash of the path of the output and, for CSV without a header row,
  the field names; no values. A row that does not fit on the disk fails the run.
  Do not take paths from user input.

ASVS 5.0 level 2 is declared in `composer.json`; the requirements above map
to V1 (encoding and injection), V5 (file handling) and V12/V13 (outbound
requests). Quality status: the CI gates of each release. The tests that attack
these controls and expect a refusal run with `kcode test --group=fail-closed`.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Supply chain

- Runtime dependencies: `kariricode/contract` (the interfaces of the retry policy,
  the rate limiter, the circuit breaker and the container, and the result types of
  the validator, the sanitizer, the transformer and the processor pipeline),
  `kariricode/exception` (the bases of the exceptions), `psr/event-dispatcher`,
  `psr/log` and `psr/simple-cache` (the interfaces of the dispatcher, the logger and
  the cache that you pass in), and the PHP extension json (`JsonSource`,
  `JsonSink`, `HttpSource`, nested values in a file and the checkpoint). The extensions
  curl, dom, xmlreader and xmlwriter are optional: only `HttpSource`, `XmlSource`
  and `XmlSink` use them.
- `composer.lock` and `devkit.lock` are committed. `composer security` audits
  the runtime and the toolchain, scans the tree for secrets and runs the
  fail-closed tests. CI runs it on `main` and on every pull request.
- `composer sbom` writes a CycloneDX 1.5 document from both locks; CI keeps it
  as a build artifact, and since 8.2.0 the GitHub release has it as an asset.
- CI checks the SHA-256 of KaririCode DevKit before it runs, pins every action
  by its full commit SHA and runs the dependency review on pull requests.
- Each release is a signed tag (Specification 4.11.1 §32.2).
