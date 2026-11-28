# ADR-016: Supply Chain and the kariricode/contract Path Repository

**Status:** Superseded by ADR-020 (kariricode/contract resolves from Packagist)  
**Date:** 2026-10-02  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow 5.0.1

---

## Context

Spec V4.3.3 §32 asks every component for a committed `composer.lock`, an
SBOM per release, CI with actions pinned by commit SHA, and signed release
tags. DataFlow 5.0.0 shipped without the lock, the SBOM and CI.

The lock has a complication: DataFlow requires `kariricode/contract ^2.10`,
and 2.10.0 and 2.11.0 are released as archives but not yet tagged on
Packagist. A lock must name where each package comes from, and today that
is a local directory.

## Decision

- `composer.json` declares a path repository `../contract` with the version
  stated explicitly (`options.versions`: 2.11.0), and `composer.lock` is
  committed against it. Repositories only apply to the root project, so
  applications that require DataFlow are not affected; they follow the
  README until the tag exists.
- `composer sbom` (`tools/sbom.php`) writes a CycloneDX 1.5 SBOM from the
  lock: runtime packages with scope `required`, development tools with
  scope `excluded`.
- `.github/workflows/ci.yml` checks out DataFlow and the contract side by
  side, installs from the lock and runs `composer check`, `composer
  infection` and `composer sbom`. Every action is pinned by the commit SHA
  of a named release, resolved with `git ls-remote` against the action's
  repository.

## Alternatives Considered

### Keep the lock out until the contract is tagged
Simpler, but the gate results would not be reproducible, and §32 has no
exception for it.

### Commit a lock generated without the repository entry
Composer hashes the repositories into the lock; `composer validate
--strict` would then report the lock as out of date.

## Consequences

- Contributors and CI need the contract at `../contract`.
- When the tag exists: delete the repository entry, run `composer update
  kariricode/contract`, commit the new lock.
- The CI workflow has not run yet; its repository variable
  `KARIRICODE_CONTRACT_REF` must point at the 2.11.0 commit.
- The lock pins development tools only; it never constrains applications
  that require DataFlow (Composer ignores a dependency's lock file).

## References

- KaririCode Specification V4.3.3 §32
- CycloneDX 1.5 JSON specification — https://cyclonedx.org/docs/1.5/json/
- Composer documentation, "Repositories: path" and "Lock file"
- CVE-2025-30066 (tj-actions/changed-files): why actions are pinned by SHA
