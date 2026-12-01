# Class Discovery

[Русский](README.ru.md)

Framework-neutral PHP 8.2+ class discovery over explicitly selected Composer
sources. The package computes one deterministic match plan and passes matching
classes to ready listener instances without making the engine a service
locator.

The public API remains pre-1.0. The current test release is
`v1.0.0-alpha.2`; no stable release has been tagged.

## When it fits

Use this package when several libraries repeat the same “scan Composer classes,
inspect attributes, then build a registry” bootstrap. It provides:

- production PSR-4 and classmap discovery from one explicit `composer.json`;
- class-, method-, and type-based listener targets declared with repeatable
  typed attributes;
- exact loading for path-backed candidates and a complete match plan before
  callbacks begin;
- ready listener instances, including an explicit PSR-11 provider;
- opt-in compiled listeners which may load their own validated result and skip
  source collection for that listener;
- safe diagnostics that preserve the original exception as `previous`.

It does not scan every installed package, mutate a container, instantiate the
application's attributes automatically, choose cache freshness, or define a
domain registry artifact. Those choices stay with the host application or
listener.

## Requirements

- PHP 8.2 or newer;
- `ext-json`;
- `composer/class-map-generator` 1.9;
- `psr/container` 1.x or 2.x.

## Install the alpha

The alpha tags are published through Packagist. Require the exact test version
so Composer does not silently select a different pre-release:

```bash
composer require romanfedorskij/class-discovery:1.0.0-alpha.2
```

For a contributor checkout, install dependencies and run the packaged example:

```bash
composer install
php examples/basic/run.php
```

Expected example output:

```text
Discovered ClassDiscoveryExample\ConsoleAction as console.action (1 match, 1 callback)
```

For local development against uncommitted changes, a separate consumer may use
a Composer `path` repository instead:

```bash
composer config repositories.class-discovery path /absolute/path/to/class-discovery
composer require romanfedorskij/class-discovery:@dev
```

## Bootstrap

A listener declares what it accepts. The engine reflects the application's
attribute but leaves object construction to the listener. The following host
bootstrap assumes `$container` is the application's PSR-11 container:

```php
<?php

use Wolfcharaa\ClassDiscovery\ClassAttributeTarget;
use Wolfcharaa\ClassDiscovery\ComposerJsonSource;
use Wolfcharaa\ClassDiscovery\DiscoveredClass;
use Wolfcharaa\ClassDiscovery\DiscoveryEngine;
use Wolfcharaa\ClassDiscovery\DiscoveryListener;
use Wolfcharaa\ClassDiscovery\MatchCollection;
use Wolfcharaa\ClassDiscovery\Bridge\Psr11\PsrContainerListenerProvider;

#[Attribute(Attribute::TARGET_CLASS)]
final readonly class RegisterService
{
    public function __construct(public string $id) {}
}

#[RegisterService('clock')]
final class ClockService {}

#[ClassAttributeTarget(RegisterService::class)]
final class ServiceDiscoveryListener implements DiscoveryListener
{
    /** @var array<string, class-string> */
    private array $services = [];

    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        foreach ($matches->classAttributes() as $match) {
            /** @var RegisterService $attribute */
            $attribute = $match->attribute->newInstance();
            $this->services[$attribute->id] = $class->name();
        }
    }

    public function finalize(): void
    {
        // Validate or publish the complete application-owned registry here.
    }
}

$report = (new DiscoveryEngine())->run(
    sources: [new ComposerJsonSource(__DIR__ . '/composer.json')],
    listeners: new PsrContainerListenerProvider(
        container: $container,
        listenerIds: [ServiceDiscoveryListener::class],
    ),
);
```

Register `ServiceDiscoveryListener` as a ready service in the host's PSR-11
container. `PsrContainerListenerProvider` resolves every listed ID before the
engine scans sources; the engine never asks the container for discovered
classes.

For method attributes, add `MethodAttributeTarget` and choose
`MethodScope::Declared` or `MethodScope::Effective` explicitly. For structural
matching, add `TypeTarget` with an autoloadable class or interface.

## Reuse a listener-owned compiled result

Implement `CompiledListener` only when the listener owns a result which can be
loaded and validated without scanning application sources. Its `prepare()`
method chooses the path for the current run:

```php
use Wolfcharaa\ClassDiscovery\CompiledListener;
use Wolfcharaa\ClassDiscovery\CompiledListenerState;

final class ServiceDiscoveryListener implements CompiledListener
{
    public function prepare(): CompiledListenerState
    {
        $registry = $this->artifacts->loadIfValid();
        if ($registry === null) {
            return CompiledListenerState::DiscoveryRequired;
        }

        $this->registry = $registry;

        return CompiledListenerState::Ready;
    }

    // The target attributes, listen(), finalize(), and typed result remain
    // application-owned.
}
```

The snippet is partial: `$artifacts` and `$registry` are domain-owned values.
`Ready` means the result has already been loaded and validated, not merely that
a cache file exists. That listener receives no `listen()` or `finalize()` call.
`DiscoveryRequired` selects the normal shared scan.

When every listener is ready, the engine does not materialize or collect
sources, and `sources: []` is valid. Otherwise the ordered source list must be
non-empty. A mixed set scans once and dispatches only to ordinary listeners and
compiled listeners which requested discovery.

The package never decides whether a stale result should rebuild, fail, or be
accepted. Development may select refresh-on-stale while production may require
a build-identified artifact and fail closed. See the complete
[compiled-listener lifecycle](docs/en/compiled-listeners.md) and its runnable
`examples/compiled/run.php` example.

## Choose a source

| Source | Use it when | Boundary |
| --- | --- | --- |
| `ComposerJsonSource` | A package or application owns a Composer manifest | Reads production `psr-4`, `classmap`, and `exclude-from-classmap`; expands classmap `*`; ignores `autoload-dev` and dependencies |
| `ExplicitRootSource` | Bootstrap owns an exact file/directory set | Scans only those roots |
| `ExplicitSymbolSource` | Bootstrap already knows exact class names | Uses the active autoloader and performs no directory scan |
| `DiscoverySource` | A new source model is genuinely required | The implementation contributes candidates through `SourceCollector`; it must not load symbols itself |

Sources and listeners keep caller order; target and repeated attributes keep
declaration order. Catalog symbols and reflected methods use a stable canonical
sort. Duplicate identical catalog entries are collapsed; conflicting
declarations fail before dispatch.

`ComposerJsonSource` resolves paths relative to its manifest, including `../`
paths, multiple PSR-4 roots, and a configured `vendor-dir`. It never selects a
root inside that vendor directory and prunes vendor or excluded directories
during traversal. Nested directory symlinks are not followed; pass a symlink
itself as an explicit root when that target is intentional.

## Matching semantics

- Multiple targets on one listener use OR semantics for dispatch. If any target
  matches, the listener receives one callback for that class with every class,
  method, and type match produced by all of its targets. A listener that needs
  class AND method metadata checks both filtered collections before performing
  side effects.
- Class attributes are direct attributes of the discovered class; PHP does not
  inherit them from a parent class.
- `AttributeMatchMode::Exact` matches the named attribute class using PHP's
  case-insensitive class identity and validates that its native `Attribute`
  declaration permits the requested class or method location. `InstanceOf`
  matches an attribute class or interface relationship.
- `MethodScope::Declared` considers every visibility declared by the discovered
  class. `MethodScope::Effective` considers its effective reflected method set:
  inherited public and protected methods are included, while inaccessible
  private parent methods are not.
- Interfaces, traits, and enums may be catalogued and reflected but are not
  dispatched. Abstract classes remain dispatchable and may satisfy a
  `TypeTarget`.

Matches keep listener-target order, canonical method order, and native repeated
attribute order. Matching returns `ReflectionAttribute` metadata and never
constructs application attributes; the listener decides whether and when to
call `newInstance()`. See [combine listener targets](docs/en/listener-targets.md)
for OR, application-level AND, callback/report counts, and a runnable example.

## Extend source collection

Implement `DiscoverySource` only when the built-in source models cannot express
the catalog. Contribute exact symbols during `collect()` and optionally record
files or directories that a cache should observe:

```php
use Wolfcharaa\ClassDiscovery\DiscoverySource;
use Wolfcharaa\ClassDiscovery\SourceCollector;

final readonly class GeneratedCatalogSource implements DiscoverySource
{
    /** @param array<class-string, string> $classMap */
    public function __construct(private array $classMap) {}

    public function collect(SourceCollector $collector): void
    {
        foreach ($this->classMap as $class => $file) {
            $collector->path($class, $file);
            $collector->resource($file);
        }
    }
}
```

A source may also call `autoload()` for an exact symbol already owned by the
active autoloader. Do not retain the collector, load symbols, scan unrelated
packages, or perform container work: the engine seals collection and owns
loading, validation, and dispatch.

When an integration adapter needs cheap freshness inputs before discovery,
implement the optional `DescribedDiscoverySource`. Built-in Composer and
explicit-root sources already expose an opaque configuration fingerprint plus
canonical resources without cataloguing or loading declarations. The host
still owns hashing policy, artifacts, locks, and publication.

The complete [custom-source guide](docs/en/custom-sources.md) covers placement,
composition, optional input descriptions, invocation, failure behavior, and
verification. Its shared example is executable from a checkout or installed
package:

```bash
php examples/custom-source/run.php
# custom_source_candidates=1 matches=1 resources=1 described_resources=1
```

## Lifecycle and failure boundary

`DiscoveryEngine::run()` is synchronous and reusable. Each run:

1. materializes every listener and validates its targets;
2. prepares compiled listeners and returns immediately when all are ready;
3. only when discovery is required, materializes sources and builds the complete
   class catalog;
4. loads path-backed candidates and computes every active-listener match;
5. calls `listen()` once per matching class;
6. calls `finalize()` once per listener which participated in discovery after
   all deliveries succeed.

`finalize()` is still called for a discovery listener with no matches. A ready
compiled listener is neither dispatched nor finalized. Preparation, listener,
or finalization failure stops immediately. Earlier preparation or listener
effects may already exist, so the host must reconcile or make them idempotent
before retrying the whole run.

Catch `DiscoveryFailed` at the bootstrap boundary. Its diagnostics contain
safe package context; the protected original cause remains available through
`getPrevious()`.

## Reference

- [English documentation index](docs/en/README.md)
- [Generated public API](docs/reference/public-api.md)
- [Diagnostics and retry boundary](docs/en/diagnostics.md)
- [Compiled-listener lifecycle](docs/en/compiled-listeners.md)
- [Custom source extension](docs/en/custom-sources.md)
- [Packaged agent integration skill](resources/skills/class-discovery-integration/SKILL.md)
- [Changelog](CHANGELOG.md)

## Development

```bash
composer install
composer check
composer test:coverage
composer archive:check
```

`test:coverage` requires Xdebug or PCOV and enforces 90% line coverage over
`src/`. `archive:check` builds the Composer TAR, installs its unpacked contents
without development dependencies or a path symlink, and runs all shipped
examples.

The package is licensed under the [MIT License](LICENSE).
