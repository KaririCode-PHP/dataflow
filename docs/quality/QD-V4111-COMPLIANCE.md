# QD-V4111-COMPLIANCE: kariricode/dataflow

Quality record of version 8.2.1 against KaririCode Specification 4.11.1 (§29.4).
The gates ran on 2026-12-29 on revision [`c631182c7`](https://github.com/KaririCode-PHP/dataflow/commit/c631182c78b0a7446bf2fc803f3082325b2b5d72),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add this record, its name in README.md, CONTRIBUTING.md and docs/README.md, and the
version with its date in the CHANGELOG. They change no code.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.1; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 200 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 784 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 138 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | dataflow-pipeline: 42,713,426 opcache (-2.02%), 32,890,827 jit (-2.39%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 793 tests, 15,317 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 94.07% (2,299 of 2,444), domain 95.97% (1,597 of 1,664); branches: 89.20% (2,361 of 2,647), domain 91.97% (1,797 of 1,954) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 89%, 3,118 mutants, 315 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 41 tests, 8,485 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 111 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 7 checks passed, 1 warning | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 145 run, 32 illustrative | pass |

The one warning of `kcode spec:check` says that this DevKit carries the rules of Specification 4.11.0. Version 4.11.1
changes no rule for this library: it adds the transition to Contract 3.0 (§32.4) and says how that package proves that
mutation does not apply to it.

## Reproduction

[CI run 52609181462](https://github.com/KaririCode-PHP/dataflow/actions/runs/52609181462) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-29, on revision
`a6701750c850247aebc319549014d6b629735f09`. The reviewer is an AI agent (Claude) that wrote
none of the changes, apart from the wording of the corrections it asked for. Another such agent had
reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | The exceptions of 8.2.0 that the README names were run on 8.1.1 and on b77a166, except the CSV row that fits only in part, and they are true; their code has not changed since. The sentences corrected since then, on results of other types, on the result types of the contract and on the SBOM, match the code, the runs and the SBOM of 8.2.0. |
| G3: a manual review for P0 issues | Accepted, no P0 | A result whose hasErrors() is private or protected, or needs an argument, is read as in 8.2.0 again, and a run of three records with such a result writes two and refuses one, as 8.2.0 did. Of 34 shapes of a result that were tried, 30 behave as in 8.2.0. Three go on because their hasErrors() says false although getErrors() lists something, which the changelog names; one goes to the dead letters because its hasErrors() throws an exception, which 8.2.0 never called. |
| G4: the declared levels have evidence | Accepted | The release adds no dependency and touches no declared level and no row of the ASVS map, so ARFA level 1 and ASVS level 2 still fit. What SECURITY.md says about the result types, the two locks, the audit and the SBOM matches the code, the repository and its CI. |

The review ran on PHP 8.4.21 for Linux with files and servers on the same machine, and it did not repeat the whole test suite, the mutation tests or the benchmarks. Redirects were tried without ext-curl only, and the write failure of a CSV row that fits only in part was read in the code and not run. The correction of the bridge was written in this review, so for these lines the reviewer is also the author. One test that this review proposed, for a result without hasErrors(), was added afterwards and changes no source file.
