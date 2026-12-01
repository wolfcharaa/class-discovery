---
name: class-discovery-integration
description: Integrates romanfedorskij/class-discovery into a PHP application, defines typed listener targets, composes explicit sources and PSR-11 listeners, and diagnoses discovery failures.
---

# Class Discovery integration

Use this skill when an application installs `romanfedorskij/class-discovery`
or when a library replaces its own directory scanner with the shared engine.

## Read first

1. Read the installed package `README.md`.
2. Read `docs/reference/public-api.md`; import no symbol absent from it.
3. Read `docs/en/diagnostics.md` before translating a failure.
4. Inspect the host repository's `AGENTS.md`, Composer wrappers, container
   composition, and existing domain compiler/provider before changing code.

## Integration contract

- Pass an explicit ordered source list to `DiscoveryEngine::run()`. It may be
  empty only when every listener is a `CompiledListener` which prepares a
  `Ready` result; otherwise discovery fails with `CD004`.
- Pass ready listener instances, or use
  `Wolfcharaa\ClassDiscovery\Bridge\Psr11\PsrContainerListenerProvider` with
  an explicit ordered service-ID list.
- Put repeatable typed targets on the listener class. Choose `Declared` or
  `Effective` explicitly for every method target. `Declared` keeps all
  visibilities declared by that class; `Effective` adds inherited public and
  protected methods but not inaccessible private parent methods.
- Treat multiple targets on one listener as OR for dispatch. The engine invokes
  that listener once per class with all of its matches. When the domain requires
  class AND method (or another conjunction), check the relevant
  `MatchCollection` filters before side effects; use separate listeners when
  the target groups build independently owned results.
- Treat class attributes as direct-only. `InstanceOf` describes the attribute
  type relationship, not inheritance of attributes from a parent class.
- Keep custom sources synchronous and declarative: call `path()`, `autoload()`,
  and `resource()` only inside `collect()`. Never retain the collector or load
  candidate symbols there.
- When the host library owns a compiled artifact and must check freshness before
  discovery, require a `DescribedDiscoverySource`. Use its opaque configuration
  fingerprint and canonical resources as inputs to the host's policy; do not
  call `collect()` merely to learn freshness inputs. Class Discovery does not
  hash resource contents, lock rebuilds, or publish the host artifact.
- Collect candidates in `listen()` and construct/publish the domain result in
  `finalize()`. Do not launch another filesystem or reflection scan.
- Implement `CompiledListener` only when that listener can load and validate
  its own typed result before source collection. `Ready` must mean the result is
  usable, not only that a cache file exists. Return `DiscoveryRequired` when
  the listener should participate in the shared scan; the listener owns
  freshness, build identity, failure policy, serialization, and publication.
- Catch `DiscoveryFailed` only at a boundary that translates it into domain or
  CLI diagnostics, and preserve it as `previous`.
- Production may use a strict compiled listener to load a domain-owned artifact
  and skip live discovery. This package does not own that artifact format or
  silently fall back when the listener rejects it.

## Verification

Prove the host scans its explicitly supplied `composer.json`, resolves every
listener before scanning, produces the expected domain output, preserves the
cause of one loading failure, and does not scan unrelated vendor packages.
For a compiled path, also prove a ready result prevents source iteration,
missing/stale development state requests discovery, and invalid required
production state fails before fallback. When using Composer classmap patterns,
prove `*`, exclusions, configured `vendor-dir`, and any `../` paths used by the
host manifest. For a described source, prove that description does not
catalogue duplicate or malformed declarations, configuration changes alter the
fingerprint, and the host detects relevant file/directory changes itself.
