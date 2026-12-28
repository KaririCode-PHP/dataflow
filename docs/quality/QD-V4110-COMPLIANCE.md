# QD-V4110-COMPLIANCE: kariricode/dataflow

Quality record of version 8.2.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`cc4c0f540`](https://github.com/KaririCode-PHP/dataflow/commit/cc4c0f540647a2e2025393c737c884cf2b535859),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 200 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 783 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 138 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | dataflow-pipeline: 42,713,426 opcache (-2.02%), 32,890,827 jit (-2.39%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 787 tests, 15,273 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 94.02% (2,296 of 2,442), domain 95.97% (1,597 of 1,664); branches: 90.07% (2,350 of 2,609), domain 91.91% (1,796 of 1,954) (a lower bound: 1 test that Xdebug cannot follow in a useful time left out of the branch count) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 89%, 3,110 mutants, 316 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 41 tests, 8,477 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 111 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 145 run, 32 illustrative | pass |

## Reproduction

[CI run 52397782877](https://github.com/KaririCode-PHP/dataflow/actions/runs/52397782877) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`3de29eaff98e837bc9af8647bc07db03a3ad8fc9`. The reviewer is an AI agent (Claude) that wrote
none of the changes. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | An earlier review compared the documents with the code. This review read every later change, the README, SECURITY.md, the recovery guide, ADR-023 and the 8.2.0 changelog section, and compared 270 interrupted runs and their next run with 8.1.1. It corrected what the changelog says about checkpoints of 8.1.1, added a visible difference that was missing there, and moved the new requirement before the internal changes. |
| G3: a manual review for P0 issues | Accepted, no P0 | No critical defect was found, and the open point of the earlier review is closed: a file that is shorter than the output of the run is left to its SaveMode. The code that decides whether a run goes on in a file was read line by line and tried with changed, emptied, deleted and replaced files, 54 damaged checkpoint files, checkpoints of 8.1.1, a limit on the file size and 4,000 random interruptions; the only wrong files, 3 of the 4,000, came with the CSV escape character that the notes name. |
| G4: the declared levels have evidence | Accepted | ARFA 1.3 level 1 and ASVS 5.0 level 2 agree in composer.json, README, SPEC-001 and SECURITY.md. This review tried the statements on files and checkpoints again on the new code; the other rows and their code have not changed since the earlier review, which checked them. |

The decision covers the commits after that revision as well: they add 4 corrections of documents in the reviewer's own words and this record,
and change nothing else.

Not covered: Windows, network file systems, a power loss, and two processes that share a checkpoint. Records after the last checkpoint can appear twice, and a checkpoint does not notice a file that was replaced by a longer one. With a backslash as the CSV escape character, an interrupted run can leave a cut row in the file; the default has no escape character. The full test suites, the static analysis and the mutation testing were not repeated by the reviewer.
