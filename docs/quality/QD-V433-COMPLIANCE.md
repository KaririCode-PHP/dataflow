# QD-V433-COMPLIANCE: kariricode/dataflow 6.0.0

- **Status: PASS** (automated gates)
- **Date:** 2026-11-27
- **Component:** kariricode/dataflow 6.0.0; kariricode/contract ^2.11 (2.12.1 locked, 2.11.0 lowest); kariricode/exception 2.0.2
- **Standards:** KaririCode Spec V4.3.3 §29 (gates) and §32 (supply chain); ARFA 1.3 level 1 (Structural); OWASP ASVS 5.0 level 2
- **Authors:** Walmir Silva <walmir.silva@kariricode.org>

Every automated gate of §29.1 passes, locally and in CI: run
[46095787612](https://github.com/KaririCode-PHP/dataflow/actions/runs/46095787612)
passed the gates on PHP 8.4 and the suites on PHP 8.5 with the lowest
dependencies, at `d3df261`. The status turns FAIL if a gate fails. PASS
covers the automated gates (G1, G4, G5, G6); G3 needs a second reviewer
(§8). No score is assigned (E-006).

Toolchain amended 2026-12-02: the complexity check, the secret scan and
the SBOM run from KaririCode Devkit 1.3.1 (`kcode complexity`,
`kcode secret:scan` with its self-test, `kcode sbom`), and CI pins kcode
1.3.1 by version and SHA-256. The copies in `tools/` are gone; the tool
versions pinned in `devkit.php` do not change.

## 1. Gates (Spec V4.3.3 §29.1)

Measured locally on 2026-11-27 (§2). CI reported the same tests and MSI
(2,032 mutants: 1,777 killed, 14 timed out, 1 syntax error, 240 escaped).

| Gate | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Tests | `composer test` | all pass | 398 tests: unit 177, integration 27, regression 164, conformance 30 | pass |
| Conformance | `composer test-conformance` | all pass | 30 tests (`ArfaConformanceTest`, `SpecV43ConformanceTest`, `CodeBlockRegistryTest` 3), 13,422 assertions | pass |
| PHPStan | `composer phpstan` | level max on `src` and `tools`; one ignore rule for the duck-typed bridges (ADR-005, ADR-014) | 0 errors | pass |
| Psalm | `composer psalm` | level 1 on `src`, no baseline | 0 errors; 98.24 % of types inferred | pass |
| Coding standard | `composer cs-check` | PER-CS (E-045) | 0 of 169 files to fix with `@PER-CS` | pass |
| Complexity | `composer complexity`, `composer phpstan` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4 per method of `src`; cognitive ≤ 15 per method of `src` and `tools` (§13) | 630 methods; empty baseline; 0 cognitive findings; soft budget: `PipelineBuilder` and `PipelineRunnerProxy` 18 public methods each (10, ADR-013), reported only | pass |
| Mutation | `composer mutation` | MSI ≥ 80 and covered-code MSI ≥ 80 | 2,032 mutants: 1,778 killed, 13 timed out, 1 syntax error, 240 escaped, 0 not covered; MSI 88.19 %, covered-code MSI 88.19 %; mutation code coverage 100 % | pass |
| Security | `composer security` | valid manifest, no advisory, no secret, fail-closed suite green | manifest valid; no advisories in the runtime lock or in `.kcode/composer.lock`; secret scan 0 findings (self-test 1 of 1); group `security` 10 tests | pass |

The suites also pass against the lowest versions the constraints allow
(`composer update --prefer-lowest`: kariricode/contract 2.11.0, psr/log
3.0.0, symfony/serializer 8.1.0), on PHP 8.4 locally; CI runs them on PHP
8.5.

Coverage with PCOV, suites `unit`, `integration` and `regression`, counted
for the classes each test names in `#[CoversClass]`: lines 83.83 %
(1659/1979), methods 69.76 % (413/592), classes 33.33 % (34/102).

`composer sbom` wrote a CycloneDX 1.5 document with 5 runtime components
(kariricode/contract 2.12.1, kariricode/exception 2.0.2,
psr/event-dispatcher 1.0.0, psr/log 3.0.2, psr/simple-cache 3.0.0) and 127
development components marked `excluded`.

PHPStan does not analyse `tests` and `bench`: at level max they report 327
findings, nearly all mixed values read from fixture arrays (ADR-020, §8).

## 2. Environment and Metadata

| Item | Value |
|---|---|
| Runtime | PHP 8.4.28 CLI, PCOV 1.0.12 |
| Toolchain | KaririCode Devkit 1.2.2 with the root configs (ADR-020): PHPUnit 11.5.56, PHPStan 2.3.7, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5, tomasvotruba/cognitive-complexity 1.2.0 |
| Lock | `composer.lock` with the runtime and the symfony/* test dependencies, resolved from Packagist with a clean Composer home; no path repository |
| `extra.kariricode` (gate G4, errata E-044) | `arfa` 1.3 level 1, `asvs` 5.0 level 2, `spec` 4.3.3, `error-code-range` DF 5100–5199 |
| Error codes | `DfCode`, 21 codes in 5100–5139, prefix DF; CODE-BLOCKS.md row claimed, released when 6.0.0 is tagged (ADR-021) |

## 3. Conformance Rules (§29.2)

| Rule | Enforced by |
|------|-------------|
| `declare(strict_types=1)`, one symbol per file, PSR-4 | `ArfaConformanceTest` |
| Final concrete classes; readonly value objects, events, attributes; pure enums except the code table `DfCode` | `ArfaConformanceTest` |
| No `*Interface`, `*Manager`, `*Helper`, `*Util`; no serialization methods | `ArfaConformanceTest` |
| No zero-argument `getX()` or `setX()` (§18, E-042) | `SpecV43ConformanceTest` (reflection) |
| No hooks on readonly state (§11, E-040) | `SpecV43ConformanceTest` (reflection) |
| Docblock criteria (§17): C1 role, C2 preconditions and thread-safety, C3 side effects, C4 example; C5 references where they exist | `SpecV43ConformanceTest` checks C1–C4 |
| No Level 2 claims (P3) in an L1 component | `SpecV43ConformanceTest` |
| Every state guard has a `canX()` query | `SpecV43ConformanceTest` |
| Inheritance ≤ 2 levels; no static state; nesting ≤ 3 | `SpecV43ConformanceTest` |
| Every failure final, on a kariricode/exception family base, in one area; no code constants; `[DF_51xx]` prefix and `DfCode` on every factory | `ArfaConformanceTest`, `SpecV43Test` |
| Every factory returns exactly the contract family of its kind (all 26) | `SpecV43ConformanceTest` |
| `DfCode` matches its CODE-BLOCKS.md row and the documented layout | `CodeBlockRegistryTest` |
| Toolchain pinned in `devkit.php`, no path repository, lock committed; runtime dependencies interface-only or built on the contract alone | `ArfaConformanceTest` |
| Every `#[CoversClass]` target exists | `SpecV43ConformanceTest` |

## 4. Error Model (§8)

Expected outcomes are values (`StageResult`, `SchemaResult`, dead letters).
Failures carry a `DfCode` and an `ErrorKind`; state guards fail fast and
each has a `canX()` query (SPEC-001 §16). Security paths fail closed: a
failing rate limiter admits nothing, an allowlisted `HttpSource` refuses
redirects and unlisted hosts, and `XmlSource` never expands external
entities.

## 5. Security Controls (ASVS 5.0, level 2 declared)

| Control | Test |
|---------|------|
| SSRF: host allowlist, refused before any request | `SpecV43Test::testHttpSourceRefusesHostsOutsideTheAllowlist` |
| SSRF: no redirect followed under an allowlist | `SourcesAndSinksTest::testHttpSourceOverRealCurlPaginatesGuardsAndRedacts` |
| HTTP header injection (CR/LF) refused | `SettingsContractTest::testLineBreaksAreRefusedInHeaderNamesAndValues` |
| XXE: external entities never expanded | `SpecV43Test::testXmlSourceNeverExpandsExternalEntities` |
| Only http/https URLs; URLs redacted in errors | `SourcesAndSinksTest` |
| CSV formula injection neutralised (opt-in; an ASVS level-3 item) | `SpecV43Test::testCsvSinkNeutralisesFormulasOnlyWhenAsked` |
| Telemetry redaction (A09:2025, E-047) | `SpecV43Test`, `DecoratorContractTest` |
| No secrets committed; bounded, stable dependency constraints | `SpecV43ConformanceTest` (group `security`), `kcode secret:scan` |

## 6. Judgment Calls

| Topic | Decision | Reason |
|-------|----------|--------|
| Runtime dependencies | kariricode/contract, kariricode/exception, `psr/log`, `psr/event-dispatcher`, `psr/simple-cache` | the PSR packages and the contract are interface-only; kariricode/exception builds on the contract alone (checked by `ArfaConformanceTest`) |
| Psalm | three scoped exceptions in `psalm.xml` | payloads are `mixed` by contract; docblock-narrowed input is still validated; duck-typed paths only |
| PHPStan | one ignore rule, duck-typed paths only | ADR-005, narrowed by ADR-014 |
| PER-CS 3.1 | checked with `@PER-CS`, which implements 3.0 | the only flagged difference is allowed by 3.1 (Spec E-046) |
| Public methods ≤ 10 (soft) | `PipelineBuilder`, `PipelineRunnerProxy` over the budget | one responsibility, the fluent configuration surface (ADR-013) |
| Codes 5111 and 5130 | one code, two families each | stable codes; the family and the kind refine them |
| State guards | `Configuration` family | API misuse fails the same way every time; under the shared retry predicate a `Runtime` guard would be retried (ADR-019) |
| Bridge tests against real code | Symfony ObjectMapper and ObjectNormalizer as development dependencies | the kariricode mapper and normalizer are not installable yet; their 3.1 and 4.x shapes are covered by faithful doubles (ADR-017) |
| P5 profiles | out of scope | a process-level profiler's job; per-stage timings are correlated by trace id (ADR-015) |

## 7. Mutation Testing

| Measure | 5.1.0 | 6.0.0 (2026-10-02) | 6.0.0 (2026-11-27) |
|---------|-------|-------|-------|
| Mutants (100 % covered) | 2069 | 2022 | 2032 |
| Killed / timed out / errored or syntax | 1804 / 12 / 1 | 1770 / 10 / 3 | 1778 / 13 / 1 |
| Escaped | 252 | 239 | 240 |
| MSI | 87.82 % | 88.18 % | **88.19 %** (gate: 80 %) |

The 2026-11-27 run measures the failures on the kariricode/exception bases
(ADR-021) with Infection 0.35.5 from the toolchain. Most escaped mutants
sit in `SortStage` and `ValidatorBridge` (16 each), `BatchPipeline` (15),
`GroupByStage`, `JsonSource` and `PipelineBuilder` (13 each). Surviving
mutants include equivalent ones (`floor`/`ceil`/`round` all detect integral
floats; `usleep(0)` is a no-op).

## 8. Open Items

| # | Item | Closes when |
|---|---|---|
| 1 | `tests` and `bench` outside PHPStan (327 findings at level max) | the tests are typed and both paths join the analysis |
| 2 | G3: independent review for P0 findings | a second reviewer signs off |
| 3 | Test the bridges against the kariricode components themselves once they are installable | the Symfony stand-ins and doubles are replaced |
| 4 | Copyright holder in `LICENSE`: personal name or the brand owner | decided by the maintainer |
