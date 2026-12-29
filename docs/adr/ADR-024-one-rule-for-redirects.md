# ADR-024: One Rule for Redirects, With and Without ext-curl

**Status:** Accepted  
**Date:** 2026-12-29 (records a decision of 8.2.0, 2026-12-28)  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow

---

## Context

`HttpSource` uses ext-curl when it is loaded, and the HTTP stream of PHP when it
is not. In 8.1.1 the two treated a redirect in different ways:

- To another scheme, host or port, ext-curl leaves out the `Authorization` and
  `Cookie` headers (libcurl 7.83.0 or later). The stream sent every header again.
- With `allowedHosts` no redirect is followed. With ext-curl the run failed; with
  the stream, the body of the redirect was read as records.
- The stream resolved some relative targets to a wrong URL.

One pipeline could give two results, depending on an optional extension.

## Decision

- Without ext-curl, `HttpSource` follows a redirect itself, by the rule of
  ext-curl: another scheme, host or port gets no `Authorization` and no `Cookie`
  header. Every other header goes along, and five redirects are the limit.
- With `allowedHosts`, a redirect fails with `SourceProtocolException` (5125).
- A relative target is resolved as ext-curl does.

## Alternatives Considered

### Wait for 9.0

KaririCode Specification 4.11.0 §32.3 does not allow a minor version to narrow
what it accepts, and makes no exception for security. Until 9.0, however, a
redirect could take credentials to another host, and the body of a redirect could
enter a pipeline as data. The first two points of the decision are therefore
exceptions of this package, and the README names them under *Compatibility*.

## Consequences

- A redirect has the same result with and without ext-curl.
- A run fails when the API redirects to another host that asks for the credentials,
  and at any redirect when `allowedHosts` is set. The application gives
  `HttpSource` the URL that the redirect leads to.

## References

- SPEC-001 §11 (sources)
- RFC 9110 §15.4 (redirection), RFC 3986 §5.2 (relative references)
