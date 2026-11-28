# QD-V433: DataFlow 6.0.0 — KaririCode Specification V4.3.3 compliance

**Status:** Measured  
**Date:** 2026-10-02  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Declared:** ARFA 1.3 L1 Structural · OWASP ASVS 5.0 L2 · Spec 4.3.3 (`composer.json` → `extra.kariricode`)

Every number below was produced by running the tool named next to it; none
is estimated. Where the Specification could not be met as written, the
reason and the decision are stated.

## 1. Environment

| Item | Value |
|------|-------|
| PHP (analysis, tests, benchmark) | 8.4.23 CLI, static build, OPcache/JIT off |
| PHP (mutation testing, second test run) | 8.4.26 CLI with pcov, system libxml |
| Hardware | 1 vCPU |
| Tools | PHPStan 2.2.16 · Psalm 6.19.1 · PHP-CS-Fixer 3.95.27 · PHPMD 2.15.0 · cognitive-complexity 1.2.0 · PHPUnit 11.5.56 · Infection 0.35.5 |
| `kariricode/contract` | 2.11.0 fixture: Packagist 2.8.6 plus the interfaces added in 2.9.0, 2.10.0 and 2.11.0, rebuilt from their published signatures (ADR-014, ADR-016) |

## 2. Quality gate (§29.1)

| Gate | Threshold | Measured | Verdict |
|------|-----------|----------|---------|
| `composer phpstan` | level max, 0 errors | 0 errors | pass |
| `composer cs-check` | PER Coding Style | 0 of 165 files to fix | pass |
| `composer complexity` | cyclomatic ≤ 10, parameters ≤ 4, cognitive ≤ 15 | 0 violations (worst: cyclomatic 9, cognitive 12) | pass |
| nesting ≤ 3 (conformance suite) | tokenizer check | 0 violations after one fix (`XmlSource`) | pass |
| `composer test` | green | 368 tests on PHP 8.4.23 and 8.4.26 | pass |
| `composer test-conformance` | green | 26 tests | pass |
| `composer psalm` | errorLevel 1, 0 errors | 0 errors; 97.98 % of types inferred | pass |
| `composer security` | validate, audit, fail-closed suite | `composer.json` valid (strict); no advisories in the lock; 10 tests in group `security` | pass |
| `composer infection` | MSI ≥ 80 % | 88.18 % (2022 mutants) | pass |

The complexity tools were checked for false silence: with thresholds
lowered to 4 they report 163 (PHPMD) and 33 (cognitive) findings.

## 3. Conformance rules (§29.2)

| Rule | Enforced by |
|------|-------------|
| `declare(strict_types=1)`, one symbol per file, PSR-4 | `ArfaConformanceTest` |
| Final concrete classes; readonly value objects, events, attributes; pure enums | `ArfaConformanceTest` |
| No `*Interface`, `*Manager`, `*Helper`, `*Util`; no serialization methods | `ArfaConformanceTest` |
| No zero-argument `getX()` or `setX()` (§18, E-042) | `SpecV43ConformanceTest` (reflection) |
| No hooks on readonly state (§11, E-040) | `SpecV43ConformanceTest` (reflection) |
| Docblock criteria (§17): C1 role, C2 preconditions and thread-safety, C3 side effects, C4 example; C5 references where they exist | `SpecV43ConformanceTest` checks C1–C4 (111 of 111 types) |
| No Level 2 claims (P3) in an L1 component | `SpecV43ConformanceTest` |
| Every state guard has a `canX()` query | `SpecV43ConformanceTest` |
| Inheritance ≤ 2 levels; no static state | `SpecV43ConformanceTest` (reflection) |
| Nesting ≤ 3 | `SpecV43ConformanceTest` (tokenizer) |
| Named exception factories only; codes in 5100-5199; `[DF_51xx]` prefix | `ArfaConformanceTest` |
| Every factory declares an `ErrorKind` | `SpecV43Test` |
| Every exception implements exactly the contract family of its kind (ADR-018, ADR-019) | `SpecV43ConformanceTest` (all 26 factories invoked) |
| Every `#[CoversClass]` target exists (a stale one only fails under coverage) | `SpecV43ConformanceTest` |
| Composer metadata and runtime dependencies | `ArfaConformanceTest` |

## 4. Error model (§8)

Expected outcomes are values (`StageResult`, `SchemaResult`, dead letters).
Failures carry an `ErrorKind`; state guards fail fast and each has a
`canX()` query (SPEC-001 §16). Security paths fail closed: a failing rate
limiter admits nothing, an allowlisted `HttpSource` refuses redirects and
unlisted hosts, and `XmlSource` never expands external entities.

## 5. Security controls (ASVS 5.0, level 2 declared)

| Control | Test |
|---------|------|
| SSRF: host allowlist, refused before any request | `SpecV43Test::testHttpSourceRefusesHostsOutsideTheAllowlist` |
| SSRF: no redirect followed under an allowlist | `SourcesAndSinksTest::testHttpSourceOverRealCurlPaginatesGuardsAndRedacts` |
| HTTP header injection (CR/LF) refused | `SettingsContractTest::testLineBreaksAreRefusedInHeaderNamesAndValues` |
| XXE: external entities never expanded | `SpecV43Test::testXmlSourceNeverExpandsExternalEntities` |
| Only http/https URLs; URLs redacted in errors | `SourcesAndSinksTest` |
| CSV formula injection neutralised (opt-in; an ASVS level-3 item) | `SpecV43Test::testCsvSinkNeutralisesFormulasOnlyWhenAsked` |
| Telemetry redaction (A09:2025, E-047) | `SpecV43Test`, `DecoratorContractTest` |
| No secrets committed; bounded, stable dependency constraints | `SpecV43ConformanceTest` (group `security`) |

## 6. Judgment calls

| Topic | Decision | Reason |
|-------|----------|--------|
| `Contract\Exception\*` | not implemented; `ErrorKind` carries the class | `kariricode/contract` does not publish it (ADR-013) |
| `kariricode/contract` 2.10.0 | required; path repository until tagged | the ecosystem's resilience ports live there (ADR-014) |
| Runtime dependencies | `kariricode/contract` and `psr/log`, `psr/event-dispatcher`, `psr/simple-cache` | all interface-only (checked by `ArfaConformanceTest`); logging, events and caching follow the PSRs, as kariricode/contract prescribes (ADR-019) |
| Psalm | three scoped exceptions in `psalm.xml` | payloads are `mixed` by contract; docblock-narrowed input is still validated; duck-typed paths only |
| PHPStan | one ignore rule, duck-typed paths only | ADR-005, narrowed by ADR-014 |
| PER-CS 3.1 | checked with `@PER-CS`, which implements 3.0 | the only flagged difference is allowed by 3.1 (Spec E-046) |
| Public methods ≤ 10 (soft) | `PipelineBuilder` 18, `PipelineRunnerProxy` 17 | one responsibility, the fluent configuration surface (ADR-013) |
| Codes 5111 and 5130 | one code, two kinds each | stable codes; the kind refines them |
| State guards | `Configuration` family | API misuse fails the same way every time; the async stack reads the contract this way and proposed it for 2.12; under the shared retry predicate a `Runtime` guard would be retried (ADR-019) |
| Bridge tests against real code | Symfony ObjectMapper and ObjectNormalizer as development dependencies | the kariricode mapper and normalizer are not installable yet; their 3.1 and 4.x shapes are covered by faithful doubles (ADR-017) |
| P5 profiles | out of scope | a process-level profiler's job; per-stage timings are correlated by trace id (ADR-015) |

## 7. Mutation testing

| Measure | 5.0.0 | 5.0.1 | 5.1.0 | 6.0.0 |
|---------|-------|-------|-------|-------|
| Mutants (100 % covered) | 1971 | 2001 | 2069 | 2022 |
| Killed / timed out / errored or syntax | 1729 / 12 / 3 | 1756 / 10 / 3 | 1804 / 12 / 1 | 1770 / 10 / 3 |
| Escaped | 227 | 232 | 252 | 239 |
| MSI | 88.48 % | 88.41 % | 87.82 % | **88.18 %** (gate: 80 %) |

New in 5.1.0: `MapperBridge` 32 of 42 mutants killed, `ObjectNormalizerBridge`
20 of 23, `DataFlowServiceProvider` 3 of 4, the exception leaves and areas
22 of 25. Changed in 6.0.0: `CachedSource` 63 of 63, `LoggingBridge` 63 of 65,
`EventDispatcherBridge` 11 of 15, `CircuitBreakerBridge` 6 of 7.

The first 6.0.0 run aborted before mutating: a `#[CoversClass]` on the
removed `RetryStrategy` only warns under coverage, and `failOnWarning` stops
the initial run. The conformance suite now checks every target.

New in 5.1.0: `MapperBridge` 32 of 42 mutants killed, `ObjectNormalizerBridge`
20 of 23, `DataFlowServiceProvider` 3 of 4, the exception leaves and areas
22 of 25.

The first 5.0 run measured 76.54 % and failed the gate; the tests added
then check documented behaviour, not implementation details. In 5.0.1 the
two corrected bridges, which had no test before, kill 21 of 28
(`ProcessorPipelineBridge`) and 8 of 10 (`NormalizerBridge`) mutants.
Surviving mutants include equivalent ones (`floor`/`ceil`/`round` all
detect integral floats; `usleep(0)` is a no-op). The weakest directories
remain Stage and Aggregation, both 4.x code.

## 8. Performance

See SPEC-001 §18 (measured with `php bench/run.php` after the gates, on an
otherwise idle machine).

## 9. Supply chain (§32)

| Requirement | State |
|-------------|-------|
| Committed `composer.lock` | yes; resolves `kariricode/contract` 2.11.0 from `../contract` until it is tagged (ADR-016) |
| SBOM per release | `composer sbom`: CycloneDX 1.5, 4 runtime and 120 development components |
| CI with pinned actions | `.github/workflows/ci.yml`; every action pinned by commit SHA; **not run yet** |
| Signed release tags | at publication (`git tag -s`) |

## 10. Open items

- First CI run on GitHub, with `KARIRICODE_CONTRACT_REF` set to the 2.11.0
  commit.
- A contract family for state guards: DataFlow maps them to `Runtime`
  (ADR-018); open question for kariricode/contract.
- Test the bridges against the kariricode components themselves once they
  are installable; today the Symfony implementations and faithful doubles
  of the kariricode 3.1 and 4.x shapes stand in.
- PSR-3/14/16 types on the logging, event and cache bridges (6.0.0).
- Tag `kariricode/contract` and drop the path repository (ADR-016).
- Copyright holder in `LICENSE`: personal name or the brand owner.
