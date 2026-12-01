# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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
