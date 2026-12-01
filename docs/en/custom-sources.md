---
doc_id: extension.custom-sources
contract_revision: 3
---
# Implement a custom discovery source

[Русский](../ru/custom-sources.md) · [Documentation index](README.md)

Choose a custom `DiscoverySource` only when `ComposerJsonSource`,
`ExplicitRootSource`, and `ExplicitSymbolSource` cannot represent a catalog the
host already owns. A source contributes declarations; it does not load classes,
inspect attributes, resolve services, or publish a domain registry.

## Implement and place it

Keep the implementation in the consumer application or in the integration
package that owns the catalog. During `collect()` contribute:

- `path($symbol, $file)` for one authoritative class/file pair;
- `autoload($symbol)` when the active autoloader already owns the exact symbol;
- `resource($path, $directory)` for a file or directory the host may include in
  its own freshness evidence.

```php
use Wolfcharaa\ClassDiscovery\DiscoverySource;
use Wolfcharaa\ClassDiscovery\SourceCollector;

final readonly class GeneratedCatalogSource implements DiscoverySource
{
    /** @param array<class-string, string> $catalog */
    public function __construct(private array $catalog) {}

    public function collect(SourceCollector $collector): void
    {
        foreach ($this->catalog as $class => $file) {
            $collector->path($class, $file);
            $collector->resource($file);
        }
    }
}
```

Paths are canonicalized at ingress. Exact duplicate candidates collapse later;
conflicting path/autoload or case-insensitive symbol entries fail before the
first listener callback. The collector is sealed after source collection, so a
retained reference cannot mutate the discovery plan.

## Compose and invoke it

Construct the source in the application composition root and pass it to the
same public entrypoint as a built-in source:

```php
$report = (new DiscoveryEngine())->run(
    sources: [new GeneratedCatalogSource($catalog)],
    listeners: [$listener],
);
```

The complete shared example provides the candidate, source, listener,
composition, invocation, and observable result:

```bash
php examples/custom-source/run.php
# custom_source_candidates=1 matches=1 resources=1 described_resources=1
```

When installed through Composer, use:

```bash
php vendor/romanfedorskij/class-discovery/examples/custom-source/run.php
```

## Failure and verification

An invalid source value fails as `CD003`; an exception from `collect()` becomes
`CD010`; a throwing source iterable becomes `CD011`. Conflicting candidates
become `CD020`, and a wrong authoritative file becomes `CD021`. All failures are
`DiscoveryFailed`, retain the protected cause when one exists, and stop before
listener dispatch.

Do not throw a consumer-constructed `DiscoveryFailed` to publish custom stable
codes. At a source boundary it is still an extension throwable: the engine
normalizes it to `CD010` (or `CD011` during iterable materialization), retains
the exact object as `previous`, and does not copy its message into the public
diagnostic.

Verify a custom source through `DiscoveryEngine::run()`, not by invoking
`collect()` alone. Assert the resulting domain output, canonical report
resources, duplicate/conflict behavior, and that unrelated vendor packages are
not scanned. See [diagnostics](diagnostics.md) for correction and retry rules.

## Describe inputs for an adapter freshness check

Ordinary discovery needs only `DiscoverySource`. Implement
`DescribedDiscoverySource` when an integration adapter must decide whether its
own artifact is stale before paying for class-map scanning, loading, or
reflection. `ComposerJsonSource` and `ExplicitRootSource` already implement this
optional contract.

`describe()` returns a `DiscoverySourceDescription` with:

- an opaque configuration fingerprint which changes when source selection or
  ordering changes;
- canonical, deduplicated, sorted files and directories whose contents the
  adapter may fingerprint according to its own policy.

The method must describe inputs without cataloguing declarations. It may read
its manifest and resolve explicit roots or globs. It must not build the class
map, load symbols, inspect attributes, or validate a listener-owned artifact.

```php
use Wolfcharaa\ClassDiscovery\DescribedDiscoverySource;
use Wolfcharaa\ClassDiscovery\DiscoveryResource;
use Wolfcharaa\ClassDiscovery\DiscoverySourceDescription;
use Wolfcharaa\ClassDiscovery\SourceCollector;

final readonly class GeneratedCatalogSource implements DescribedDiscoverySource
{
    /** @param array<class-string, string> $catalog */
    public function __construct(private array $catalog) {}

    public function describe(): DiscoverySourceDescription
    {
        $entries = $this->catalog;
        ksort($entries);

        return new DiscoverySourceDescription(
            configurationFingerprint: hash('sha256', json_encode($entries, JSON_THROW_ON_ERROR)),
            resources: array_map(
                static fn (string $file): DiscoveryResource => new DiscoveryResource($file, false),
                array_values($entries),
            ),
        );
    }

    public function collect(SourceCollector $collector): void
    {
        foreach ($this->catalog as $class => $file) {
            $collector->path($class, $file);
            $collector->resource($file);
        }
    }
}
```

The adapter or host calls `describe()` explicitly; `DiscoveryEngine::run()`
does not call it. A thrown description error therefore belongs to that adapter's
bootstrap boundary, while exceptions from `collect()` still become `CD010`.
Class Discovery does not compare resource contents, choose dev/prod policy,
serialize an artifact, lock rebuilds, or publish a result.

The shared custom-source example invokes both paths:

```bash
php examples/custom-source/run.php
# custom_source_candidates=1 matches=1 resources=1 described_resources=1
```

Do not retain `SourceCollector`, perform another filesystem scan inside a
listener, or use a custom source as a container/provider abstraction. Those
shapes bypass the package's complete-plan and explicit-composition boundaries.
