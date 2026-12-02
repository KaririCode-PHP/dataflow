# ADR-020: Quality Gates through KaririCode Devkit, Lock from Packagist

**Status:** Accepted; amended 2026-12-02 (KaririCode Devkit 1.3.1); supersedes ADR-016 (the path repository and the lock it produced) and the toolchain parts of ADR-012 and ADR-013  
**Date:** 2026-11-27  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow 6.0.0

---

## Context

DataFlow ran its gates with the tools in `require-dev`: PHPStan, Psalm,
PHP-CS-Fixer, Infection, PHPUnit, PHPMD for cyclomatic complexity and
parameters, and the cognitive-complexity extension through a second
PHPStan config at level 0. ADR-016 resolved `kariricode/contract` from a
path repository, `../contract`, because 2.10.0 and 2.11.0 were not on
Packagist, and committed the lock that path produced.

kariricode/contract 2.11.0 and 2.12.x are on Packagist. kcode 1.2.x runs
the configs a component commits when `devkit.php` sets `'root_configs' =>
true`, and installs the versions it pins into `.kcode/` with a lock of its
own. kariricode/router, exception, circuit-breaker, rate-limiter,
dependency-injection, authorization and observability run their gates this
way, with one shared `tools/complexity.php`, `tools/sbom.php` and secret
scan.

## Decision

| Item | Before | Now |
|---|---|---|
| Tools | `require-dev`: PHPStan, Psalm, PHP-CS-Fixer, Infection, PHPUnit, PHPMD, cognitive-complexity | `devkit.php`: PHPUnit 11.5.56, PHPStan 2.3.7 with tomasvotruba/cognitive-complexity 1.2.0, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5 |
| `require-dev` | the tools and the symfony/* packages | the symfony/* packages only: the mapping bridges' tests need them |
| `kariricode/contract` | path repository `../contract`, version forced to 2.11.0 | Packagist, `^2.11`; no `repositories` key |
| `composer.lock` | resolved through the path repository | resolved from Packagist with a clean Composer home; `export-ignore` |
| Cyclomatic, parameters | PHPMD | the ecosystem's `kcode complexity` over `src`, which also measures nesting; the baseline is empty |
| Cognitive complexity | `phpstan.complexity.neon`, level 0, on `src` | the PHPStan rule in `phpstan.neon`, on `src` and `tools` |
| PHPStan paths | `src` | `src` and `tools`; `tests` and `bench` stay out (below) |
| Mutation testing | `composer infection` | `composer mutation`, `infection.json5` against the toolchain's PHPUnit, every thread |
| `composer security` | validate, audit, group `security` | the same, with the audit of `.kcode/composer.lock` and the secret scan with its self-test |
| SBOM | `build/sbom.cdx.json` from the package's tool | the shared `kcode sbom`: `composer sbom` writes `sbom.cdx.json`, the toolchain marked `excluded` |
| `composer check` | every gate but mutation | style, PHPStan, Psalm, complexity, the four suites, mutation |
| Test suites | `Unit`, `Integration`, `Regression`, `Conformance` | `unit`, `integration`, `regression`, `conformance` |
| CI | the gates on PHP 8.4 and 8.5 with the tools from `require-dev` | the gates on PHP 8.4 with pcov through kcode, pinned by version and SHA-256; the suites on PHP 8.5 with the lowest versions the constraints allow; dependency review on pull requests |
| `extra` | no error-code range, no branch alias | `error-code-range` `DF 5100–5199` (ADR-021); `branch-alias` `6.x-dev` |

PHPStan at level max reports 327 findings in `tests` and `bench`, nearly
all mixed values read from fixture arrays. They stay outside the analysed
paths until the tests are typed; the conformance suite keeps checking
their structure.

PHPStan 2.3 reports the ignored `$attributeClass` parameter of
`ProcessorPipelineBridge`. 5.0.1 kept it "so that existing calls compile;
removed in the next major", and 6.0.0 is that major, so it is removed:
`new ProcessorPipelineBridge($processor, 'name')` names the stage.

Amended 2026-12-02: the complexity check, the secret scan and the SBOM
run from KaririCode Devkit 1.3.1 (`kcode complexity`, `kcode secret:scan`,
`kcode sbom`), which ships them since 1.3.0. The copies in `tools/` are
gone, `tools/complexity-baseline.json` lists the accepted breaches, CI
pins kcode 1.3.1 by version and SHA-256, and the tool versions pinned in
`devkit.php` do not change.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep the tools in `require-dev` | their dependencies enter the component's lock and audit surface, and versions drift between components |
| Keep PHPMD | the shared checker makes the budgets read the same in every component and also measures nesting, which the conformance suite measured with a tokenizer |
| Type the tests now to bring them under PHPStan | 327 findings across 20 files is a change of its own; it does not block the gates the Spec names |

## Consequences

### Positive

- The same gates, with the same commands, as the other components.
- The lock names Packagist only; both locks are audited.
- The suites run against the lowest dependencies in CI.

### Negative

- `composer install` alone does not bring the tools; contributors install
  kcode once (CONTRIBUTING.md).
- The cognitive rule does not reach the tests until they are analysed.

## References

- KaririCode Spec V4.3.3 §13, §19, §24, §29, §31, §32.
- ADR-016 (superseded), ADR-012, ADR-013.
- kariricode/circuit-breaker ADR-005 and kariricode/observability ADR-020 (the same move).
- KaririCode Devkit 1.3.1: https://github.com/KaririCode-PHP/devkit/releases/tag/v1.3.1
