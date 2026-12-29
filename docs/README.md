# DataFlow documentation index

Start with the [README tutorial](../README.md#usage). The task-oriented guides below expand on it.

## How-to guides

- [Process data](how-to/process-data.md)
- [Sources and sinks](how-to/sources-and-sinks.md)
- [Stages and schemas](how-to/stages-and-schema.md)
- [Execution and recovery](how-to/execution-and-recovery.md)
- [Ecosystem integrations](how-to/ecosystem-integrations.md)
- [Custom components](how-to/custom-components.md)
- [Upgrade DataFlow](how-to/upgrade.md)

## Reference and design records

- [Error codes and exception families](reference/errors.md)
- [Exception 3 compatibility](quality/EXCEPTION-3-COMPATIBILITY.md): historical: the checks with `kariricode/exception` 2.x and 3.x, before 8.2.0 required 3.x

| Document | Content |
|----------|---------|
| [SPEC-001](spec/SPEC-001-dataflow.md) | Component specification of the 8.x releases: contracts, settings, execution model, failure routing and retries, schema, stages, sources, sinks, resilience, observability, error model, measured gates and performance, file inventory |
| [QD-V4111-COMPLIANCE](quality/QD-V4111-COMPLIANCE.md) | Gate results of 8.2.1 against Specification 4.11.1 |
| [QD-V4110-COMPLIANCE](quality/QD-V4110-COMPLIANCE.md) | Gate results of 8.2.0 against Specification 4.11.0 |
| [QD-V480-COMPLIANCE](quality/QD-V480-COMPLIANCE.md) | Measured gate results against Specification 4.8.1 |
| [QD-V460-COMPLIANCE](quality/QD-V460-COMPLIANCE.md) | Measured gate results against Specification 4.6.0, for version 7.0.0 |
| [QD-V433-COMPLIANCE](quality/QD-V433-COMPLIANCE.md) | KaririCode Spec V4.3.3 compliance: every gate measured, every judgment call |
| [ADR-001](adr/ADR-001-immutable-record.md) | Immutable DataRecord as the pipeline unit |
| [ADR-002](adr/ADR-002-generator-streaming.md) | Generator-backed streaming (O(1) memory) |
| [ADR-003](adr/ADR-003-stage-outcome-model.md) | StageOutcome flow control (Stop semantics amended in 4.2) |
| [ADR-004](adr/ADR-004-dead-letter-queue.md) | Bounded per-run dead-letter queue |
| [ADR-005](adr/ADR-005-duck-typed-bridges.md) | Ecosystem bridges via duck typing (narrowed by ADR-014) |
| [ADR-006](adr/ADR-006-schema-validation.md) | Schema validation and coercion |
| [ADR-007](adr/ADR-007-branch-and-groupby.md) | BranchSink and GroupByStage |
| [ADR-008](adr/ADR-008-ecosystem-bridge-pattern.md) | Bridge pattern and taxonomy |
| [ADR-009](adr/ADR-009-buffering-stage.md) | BufferingStage finalize-after-exhaustion contract |
| [ADR-010](adr/ADR-010-error-handling-and-dead-letter-routing.md) | Uniform failure routing, dead-letter sinks, poison records |
| [ADR-011](adr/ADR-011-run-lifecycle-state-checkpoints-observers.md) | Stateful stages, checkpoints, observers |
| [ADR-012](adr/ADR-012-arfa-conformance-and-error-codes.md) | Integer error codes 5100-5199 (level naming superseded by ADR-013) |
| [ADR-013](adr/ADR-013-spec-v433-migration.md) | Migration to KaririCode Spec V4.3.3 |
| [ADR-014](adr/ADR-014-resilience-through-contract-ports.md) | Resilience through kariricode/contract ports |
| [ADR-015](adr/ADR-015-run-context-and-telemetry-redaction.md) | Run context, trace correlation and telemetry redaction |
| [ADR-016](adr/ADR-016-supply-chain-and-path-repository.md) | Supply chain: committed lock, SBOM, pinned CI, contract path repository (superseded by ADR-020) |
| [ADR-017](adr/ADR-017-mapping-and-normalization-bridges.md) | Mapping and normalization bridges: hydrate, map, extract |
| [ADR-018](adr/ADR-018-contract-exception-families.md) | kariricode/contract exception families |
| [ADR-019](adr/ADR-019-ecosystem-retry-psr-and-state-guards.md) | Ecosystem retry policy, PSR collaborators, state-guard family |
| [ADR-020](adr/ADR-020-toolchain-through-kcode.md) | Quality gates through KaririCode Devkit, lock from Packagist |
| [ADR-021](adr/ADR-021-exceptions-on-the-family-bases.md) | Failures on the kariricode/exception bases, codes in DfCode, areas as interfaces |
| [ADR-022](adr/ADR-022-one-class-per-failure.md) | One final class per failure, one named constructor per rule, typed data instead of text (Specification 4.8.1) |
| [ADR-023](adr/ADR-023-resumed-runs-keep-their-output.md) | A resumed run keeps the output of the earlier run |
| [ADR-024](adr/ADR-024-one-rule-for-redirects.md) | One rule for redirects, with and without ext-curl |
| [COMPETITIVE_ANALYSIS](COMPETITIVE_ANALYSIS.md) | Market comparison (pt-BR; written for V4.0, revision notes at the end) |

Quality gates: `composer check` (cs-check, phpstan, psalm, complexity, the
four suites, mutation) and `composer security`, through KaririCode Devkit
(ADR-020).
Benchmark: `php bench/run.php`.
