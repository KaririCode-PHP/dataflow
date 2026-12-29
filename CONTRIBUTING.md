# Contributing to KaririCode\DataFlow

## Setup

```bash
composer install     # the runtime, from composer.lock (Packagist only)
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # cs-check, phpstan, psalm, complexity, the four suites, mutation
composer security    # validate, audit of both locks, secret scan, groups security and fail-closed
```

[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`)
installs the tools and runs this repository's configs (ADR-020). Install once
the release that [ci.yml](.github/workflows/ci.yml) pins by version and
SHA-256. Mutation testing needs
pcov or Xdebug. `php bench/run.php [records]` reproduces the performance
table of SPEC-001 §18; run it on an otherwise idle machine.

## Quality gates (KaririCode Specification V4.11.0 §29.1)

| Script | Tool | Passes when |
|--------|------|-------------|
| `composer phpstan` | PHPStan, level max, with the cognitive-complexity rule, on `src` | 0 errors; cognitive ≤ 15 per method |
| `composer cs-check` | PHP-CS-Fixer `@PER-CS` | no file to fix |
| `composer complexity` | `kcode complexity` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4 per method (`tools/complexity-baseline.json` may only shrink, and is empty) |
| `composer test` | PHPUnit: unit, integration (with the regressions in `tests/Integration/Regression`), conformance | green |
| `composer test-conformance` | PHPUnit: conformance | green (includes nesting ≤ 3) |
| `composer psalm` | Psalm, errorLevel 1 | 0 errors |
| `composer security` | `composer validate --strict`, `composer audit` of both locks, secret scan, PHPUnit groups `security` and `fail-closed` (hostile input that must end in a refusal; alone: `kcode test --group=fail-closed`) | green, at least one test per group |
| `composer mutation` | Infection | MSI ≥ 80 % and covered MSI ≥ 80 % |
| `composer perf-cachegrind` | `kcode perf:cachegrind`, Valgrind | each lane of `devkit.php` within 1 % of `tools/quality/devkit-instructions.json` (§13.4); CI has no Valgrind, so run it where it is installed |
| `composer sbom` | `kcode sbom` | CycloneDX 1.5 SBOM of `composer.lock` in `sbom.cdx.json` |

Supply chain (§32): `composer.lock` is committed, CI pins every action by
commit SHA (`.github/workflows/ci.yml`), releases ship an SBOM and are
signed tags (`git tag -s`). The measured results of a release are in its
quality record, `docs/quality/QD-V4110-COMPLIANCE.md` for 8.2.0. The judgment calls
of 6.0.0 are in `docs/quality/QD-V433-COMPLIANCE.md`.

## Rules (ARFA 1.3 level 1, Core · KaririCode Specification V4.11.0)

- `declare(strict_types=1)`, one symbol per file, PSR-4, PER Coding Style 3.1.
- Concrete classes are `final`; value objects, events and attributes are
  `final readonly`; no property hooks on readonly state; enums are pure,
  except the code table `DfCode`.
- No `*Interface`, `*Manager`, `*Helper`, `*Util` names; no
  `toArray()/fromArray()/jsonSerialize()`; no zero-argument `getX()` or
  `setX()` methods; no static properties; inheritance at most two levels.
- Budgets: cyclomatic ≤ 10, cognitive ≤ 15, nesting ≤ 3, parameters ≤ 4
  (introduce a Parameter Object), public methods ≤ 10 (soft; the builder
  and the proxy are documented exceptions in ADR-013).
- Every type's docblock meets Spec V4.11.0 §17: role (C1), `Preconditions:`
  and `Thread-safety:` (C2), `Side effects:` (C3), an `Example:` (C4) and
  references with `@see` where they exist (C5), plus the ARFA principle or
  Spec section and `@since`; the conformance suite checks C1 to C4.
- Exceptions: named factories only, never `throw new`; each failure is a
  final class on the kariricode/exception base of its family, in one area
  (`PipelineException`, `StageException`, `SourceException` or
  `SinkException`, all interfaces), and its factories pass a `DfCode` case
  and an `ErrorKind` (ADR-018, ADR-021); the base writes the `[DF_51xx]`
  prefix; messages never echo record values (E-047). A state guard ships
  with a `canX()` query.
- Telemetry never carries payloads; keep redaction the default.
- Inter-component coupling goes through `kariricode/contract` ports where
  one exists (ADR-014); logging, events and caching through PSR-3, PSR-14 and
  PSR-16 (ADR-019); otherwise duck typing checked in the constructor
  (ADR-005). DataFlow ships no `RetryPolicy` of its own.
- Every bug fix ships with a regression test in `tests/Integration/Regression`;
  security-relevant tests carry `#[Group('security')]`, and those that inject
  hostile input and expect a refusal also `#[Group('fail-closed')]`.
- Architectural decisions go in `docs/adr/` (Context → Decision →
  Alternatives Considered → Consequences → References).

## Error-code allocation

| Range | Area |
|-------|------|
| 5100-5109 | Pipeline configuration and lifecycle |
| 5110 | Stage failure that halts the run |
| 5111-5119 | Stage execution and configuration |
| 5120-5129 | Sources (5125: protocol errors) |
| 5130-5139 | Sinks (5134: write before open) |

Ecosystem map (non-overlapping): 1000-1499 AsyncPrimitives (formerly AsyncHelper) · 2000-2499 EventLoop ·
3000-3049 Async · 4000-4099 Queue · **5100-5199 DataFlow** · 7000-7099 Template ·
7100-7199 CircuitBreaker · 8100-8199 EventDispatcher · 8200-8249 Observability ·
8300-8399 RateLimiter · 9100-9199 I18n · 9200-9399 CLI.

## Pull request checklist

- [ ] `composer check` passes locally
- [ ] Regression test for every fixed defect
- [ ] CHANGELOG entry; ADR when behaviour or architecture changes
- [ ] SPEC-001 tables regenerated when codes or files change
