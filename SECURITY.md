# Security Policy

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
- **Logged URLs.** Error messages carry the URL without its query string or
  credentials, so an API key passed as a query parameter does not reach logs
  or dead-letter reasons.
- **XML source.** `XmlSource` parses with network access disabled
  (`LIBXML_NONET`) and turns a malformed document into `SourceException`
  (DF_5121) instead of a truncated stream.
- **CSV sink.** Formula escaping (`escapeFormulas: true`) prefixes cells that
  start with `=`, `+`, `-` or `@`, against CSV injection when a spreadsheet
  opens the file. It is off by default: turn it on for files people open.
- **Files.** Sinks and the checkpoint write the paths you give them; the
  checkpoint writes a temporary file and renames it, so a crash never
  leaves it half written. Do not take paths from user input.

ASVS 5.0 level 2 is declared in `composer.json`; the requirements above map
to V1 (encoding and injection), V5 (file handling) and V12/V13 (outbound
requests). Quality status: the CI gates of each release.
