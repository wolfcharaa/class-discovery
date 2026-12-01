# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-12-01

### Changed

- Promoted the tested `1.0.0-alpha.2` contract to the first stable release
  without public API changes. The release keeps discovery explicit and
  framework-neutral while allowing artifact-owning adapters to perform cheap,
  deterministic freshness checks.

## [1.0.0-alpha.2] - 2026-12-01

### Added

- Added the optional `DescribedDiscoverySource` contract and deterministic
  `DiscoverySourceDescription`, allowing artifact-owning adapters to inspect
  canonical freshness inputs without cataloguing or loading declarations.
- Added cheap descriptions for `ComposerJsonSource` and `ExplicitRootSource`,
  including configuration fingerprints which detect root ordering and newly
  matched Composer wildcard roots.

## [1.0.0-alpha.1] - 2026-12-01

### Added

- Deterministic discovery from Composer manifests, explicit roots, and exact
  symbols.
- Repeatable typed listener targets for class attributes, method attributes,
  and class/interface relationships.
- PSR-11 listener resolution, structured diagnostics, and discovery reports.
- Opt-in compiled listeners which own their result/cache policy and may bypass
  source materialization after loading a validated result.
- Generated public API reference, packaged integration skill, and runnable
  basic, custom-source, and compiled-listener examples.
- Paired English/Russian documentation for supported consumer, extension, and
  diagnostic paths.
- GitHub Actions coverage and distribution jobs with a 90% line-coverage
  ratchet and clean archive-consumer replay.
- Negative contract matrices for invalid listener targets, Composer manifests,
  source catalogs, loading failures, public value objects, and extension-thrown
  failures.
- A bilingual multi-target listener guide and runnable example covering OR
  dispatch, application-level AND filtering, and callback/match accounting.

### Changed

- Moved the optional PSR-11 adapter to the explicit
  `Bridge\Psr11\PsrContainerListenerProvider` composition namespace.
- Hardened Composer source handling for classmap `*`, up-level paths,
  exclusions, configured vendor directories, and non-followed nested symlinks.
- Sealed custom source collection after `collect()`, validated exact attribute
  locations, cached per-class reflection metadata, and documented precise
  class, method, and type matching semantics.
- Added safe iterable-materialization diagnostics (`CD011` and `CD012`) and
  corrected `CD021` expected/actual path reporting.
- Added safe compiled-listener preparation diagnostics (`CD013`) and report
  counters which distinguish ready listeners from listeners requiring
  discovery.
- Enabled the full GitHub Actions workflow for version tags and upgraded
  coverage artifact upload to the current action major.

### Fixed

- Normalize consumer-created `DiscoveryFailed` instances at extension
  boundaries while retaining the original throwable as `previous`, so nested
  messages cannot bypass package-controlled diagnostics.
- Reject malformed `DiscoveryFailed`, `MatchCollection`, and PSR-11 provider
  constructor input at runtime instead of allowing deferred type failures.
- Reject malformed Composer object/list shapes and invalid `config` values
  before scanning.
- Prove that matching for every dispatchable class completes before the first
  listener callback.
