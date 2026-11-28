# ADR-015: Run Context, Trace Correlation and Telemetry Redaction

**Status:** Accepted  
**Date:** 2026-10-01  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow 5.0

---

## Context

ARFA P5 asks for four signals (logs, metrics, traces, profiles) correlated
by trace identifiers, with PII redacted (Spec V4.3; OWASP Top 10:2025
A09). In 4.2.0 nothing tied the signals of one run together, and
`LoggingBridge` logged exception messages verbatim, which can carry data
from user code (a customer's e-mail in a validation error, for instance).

## Decision

- Each run gets a `RunContext`: a W3C `TraceId` (128 random bits from
  `random_bytes()`, never all zeros), the definition and the start time.
  `withTraceId()` propagates an upstream id instead.
- The trace id is on `PipelineResult`, every event and every observer
  call. Decorating stages implement `RunAware` and receive the context
  before the first record.
- `LoggingBridge` adds `trace_id`, `pipeline`, `stage`, `index` and
  `elapsed_us`. By default it logs the error class, code and kind, never
  the message, and reduces dead-letter reasons to their `[DF_51xx]` code;
  `exposeExceptionMessages: true` opts in.
- `StageExecuted` is span-shaped (stage, record, outcome, duration) so an
  observability adapter can turn it into spans.
- Profiles are out of scope for a library: they come from a process-level
  profiler, which can join the logs through the trace id.

## Alternatives Considered

### Generate span ids per stage call
Rejected without a tracer contract: the ids would have no consumer, and
deriving them per record costs time on every call.

### Depend on the OpenTelemetry SDK
Rejected: a third-party runtime dependency, against Spec V4.3's
zero-dependency rule for components.

## Consequences

- Breaking: observer methods and event constructors take a `RunContext`.
- Metrics stay keyed by stage name; putting a trace id on a metric would
  explode label cardinality. Linking metrics to traces (exemplars)
  depends on the meter's API.
- Redaction is the default, so debugging a failure may need the opt-in
  flag or the dead-letter queue, which keeps full reasons as data.

## References

- W3C Trace Context, trace-id
- OWASP Top 10:2025 A09 Security Logging and Alerting Failures
- KaririCode Specification V4.3.3 §3 (P5), E-047
