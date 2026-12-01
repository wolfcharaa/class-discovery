---
doc_id: reference.diagnostics
contract_revision: 2
---
# Diagnostics and retry boundary

[Русский](../ru/diagnostics.md) · [Documentation index](README.md)

`DiscoveryEngine::run()` and
`Bridge\Psr11\PsrContainerListenerProvider` expose package failures as
`DiscoveryFailed`. Read `diagnostics()` for safe structured context and retain
`getPrevious()` when translating the exception at a framework or CLI boundary.
Nested exception messages may contain application secrets and are not copied
into the public diagnostic.

Each `DiscoveryDiagnostic` identifies the stable `code`, lifecycle `phase`,
safe `subjectKind`/`subject`, expected and actual values where relevant, source
path, listener type/index, and protected cause class. The codes below are part
of the stable 1.x diagnostic contract; minor releases may add codes, but do not
incompatibly change an existing code's meaning.
A `DiscoveryFailed` constructed by consumer code is not trusted as a
package-owned diagnostic. If a custom source or iterable throws one, the engine
wraps it in the lifecycle code it controls (`CD010`, `CD011`, or `CD012`) and
keeps that exact exception as `previous`. This prevents an extension message
from bypassing the safe public boundary. The public constructor requires a
non-empty list of `DiscoveryDiagnostic` instances.

## Code and correction index

| Code | Phase and correction owner | Direct correction | Verification and retry |
| --- | --- | --- | --- |
| `CD001` | configuration; PSR-11 composition | Register the requested listener ID and all of its dependencies. | Materialize `PsrContainerListenerProvider` again; retry is safe before discovery. |
| `CD002` | configuration; PSR-11 composition | Bind the ID to an object implementing `DiscoveryListener`. | Resolve the provider and run the same bootstrap; no listener ran before failure. |
| `CD003` | configuration; source bootstrap | Pass only `DiscoverySource` instances. | Rerun `DiscoveryEngine::run()`; retry is safe. |
| `CD004` | configuration; source/bootstrap policy | Supply at least one source, unless every compiled listener prepares `Ready`. | A successful report has `sourceCount > 0`, or `sourceCount === 0` only on all-ready path. |
| `CD005` | configuration; listener bootstrap | Pass only ready `DiscoveryListener` instances. | Rerun the same bootstrap; sources were not materialized. |
| `CD006` | configuration; listener bootstrap | Remove the duplicate object; distinct listener instances remain valid. | Verify `listenerCount` after a successful run. |
| `CD007` | configuration; listener bootstrap | Supply at least one listener. | Successful `run()` returns a report. |
| `CD008` | configuration; listener declaration | Correct the target type and native `Attribute` class/method flags. | Target validation completes before preparation or source iteration; retry is safe. |
| `CD009` | configuration; listener declaration | Add at least one `ClassAttributeTarget`, `MethodAttributeTarget`, or `TypeTarget`. | Run the same bootstrap and inspect its report/result. |
| `CD010` | source collection; source implementation/configuration | Correct the manifest, root, mapping, or candidate named by the diagnostic and inspect protected `previous`. | Rerun from the start; no listener callback occurred. |
| `CD011` | configuration; source provider | Fix the throwing source iterable/generator. | Materialize it through `run()` again; no source was collected. |
| `CD012` | configuration; listener provider | Fix the throwing listener iterable/generator. | Materialize it through `run()` again; no source was touched. |
| `CD013` | listener preparation; compiled listener/host policy | Correct the required artifact, dependency, or acceptance policy. | Retry the complete run only after reconciling any earlier listener preparation state. |
| `CD020` | catalog validation; source catalog owner | Remove conflicting case-insensitive symbols or path/autoload entries. | Rerun and verify catalog/report counts; no listener callback occurred. |
| `CD021` | loading; source/catalog owner | Make the authoritative file readable and ensure it declares the exact symbol/casing without an earlier conflicting load. | Compare diagnostic `expected` and `actual`, then rerun from a fresh compatible process when necessary. |
| `CD030` | matching; listener target/application metadata | Inspect protected `previous` and correct the reported target/class metadata. | Rerun after correction; the full plan failed before dispatch. |
| `CD040` | listener dispatch; listener implementation | Reconcile or discard earlier listener-owned effects and correct `listen()`. | Retry only when completed effects are idempotent or explicitly reconciled. |
| `CD041` | listener finalization; listener/host publication | Reconcile any already finalized results and correct `finalize()`. | Retry only after resolving partial publication; later listeners were not finalized. |

## PSR-11 composition (`CD001`–`CD002`)

Incorrect application composition binds the configured ID to an unrelated
object or leaves it unresolved:

```php
$provider = new PsrContainerListenerProvider(
    container: $container,
    listenerIds: [ServiceDiscoveryListener::class], // missing/wrong binding
);
```

Change the application container definition so that the same ID resolves a
ready listener, then invoke the provider through the engine:

```php
$container->set(ServiceDiscoveryListener::class, new ServiceDiscoveryListener());

$report = (new DiscoveryEngine())->run(
    [new ComposerJsonSource(__DIR__ . '/composer.json')],
    new PsrContainerListenerProvider($container, [ServiceDiscoveryListener::class]),
);
```

The exact container registration method is host-specific; `$container->set()`
is illustrative, not a Class Discovery API. Verification is a successful
`run()` and the listener's domain result.

## Bootstrap collections (`CD003`–`CD007`, `CD011`–`CD012`)

Do not pass class names, factories, duplicate objects, or lazy providers that
throw while iterating:

```php
$engine->run(
    sources: [ComposerJsonSource::class],
    listeners: [$listener, $listener],
);
```

Construct ready objects once in the application composition root:

```php
$engine->run(
    sources: [new ComposerJsonSource(__DIR__ . '/composer.json')],
    listeners: [$listener],
);
```

For all-ready compiled listeners, `sources: []` is the only supported empty
source case. Configuration failures occur before source scanning, so retry is
safe after correcting the composition.

## Listener targets (`CD008`–`CD009`, `CD030`)

A listener without target metadata, or one naming an unavailable/wrong-location
attribute, cannot define a match plan:

```php
final class ServiceListener implements DiscoveryListener
{
    // listen() and finalize() alone are insufficient.
}
```

Correct the application-owned listener declaration and invoke the same engine
bootstrap:

```php
#[ClassAttributeTarget(RegisterService::class)]
final class ServiceListener implements DiscoveryListener
{
    // listen() and finalize()
}

$report = $engine->run($sources, [new ServiceListener()]);
```

For exact matching, the native `#[Attribute(...)]` declaration of
`RegisterService` must permit the selected class or method location. `CD030`
retains an unexpected reflection cause; it still occurs before any callback.

## Sources, catalog, and loading (`CD010`, `CD020`, `CD021`)

Do not let two source entries claim the same PHP symbol with different files or
mix path and autoload ownership:

```php
$collector->path(App\Handler::class, '/app/src/Handler.php');
$collector->path(App\Handler::class, '/app/generated/Handler.php');
```

Keep one authoritative entry and record freshness resources separately:

```php
$collector->path(App\Handler::class, '/app/src/Handler.php');
$collector->resource('/app/src/Handler.php');
```

For `CD021`, `expected` is the catalogued canonical file and `actual` is the
file observed by reflection, or `null` when no symbol was loaded. Correct the
consumer-owned catalog/source, then retry from a process where the wrong symbol
has not already been defined.

## Compiled preparation (`CD004`, `CD013`)

Do not treat file existence as readiness or silently fall back in strict
production policy:

```php
public function prepare(): CompiledListenerState
{
    return is_file($this->artifact)
        ? CompiledListenerState::Ready
        : CompiledListenerState::DiscoveryRequired;
}
```

Load and validate every identity promised by the host. Return `Ready` only with
a usable typed result; return `DiscoveryRequired` only when policy explicitly
allows a rebuild, otherwise throw and let the engine publish `CD013`:

```php
public function prepare(): CompiledListenerState
{
    $artifact = $this->store->loadAndValidate($this->buildId);
    if ($artifact === null && $this->policy->allowsRebuild()) {
        return CompiledListenerState::DiscoveryRequired;
    }
    $this->registry = $artifact ?? throw new RuntimeException('Required artifact is unavailable.');

    return CompiledListenerState::Ready;
}
```

Verify a build run, a fresh all-ready run with an untouched source iterable,
and an invalid required artifact that fails before fallback. Earlier listeners
may already have loaded state when a later preparation fails; there is no
rollback.

## Listener side effects (`CD040`–`CD041`)

The engine builds the complete active-listener match plan before the first
`listen()` call, but it cannot roll back application effects. Keep collection in
listener memory where practical and publish atomically in `finalize()`. If
`listen()` or `finalize()` fails, do not blindly retry: reconcile completed
callbacks or published artifacts first, or prove that the operation is
idempotent. A host coordinating several artifacts must provide its own release
manifest/transaction boundary.
