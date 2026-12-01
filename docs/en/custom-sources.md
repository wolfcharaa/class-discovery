---
doc_id: extension.custom-sources
contract_revision: 2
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
# custom_source_candidates=1 matches=1 resources=1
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

Do not retain `SourceCollector`, perform another filesystem scan inside a
listener, or use a custom source as a container/provider abstraction. Those
shapes bypass the package's complete-plan and explicit-composition boundaries.
