---
doc_id: extension.compiled-listeners
contract_revision: 1
---
# Reuse a listener-owned compiled result

[Русский](../ru/compiled-listeners.md) · [Documentation index](README.md)

Use `CompiledListener` when a domain listener can load a previously built
registry, provider, or other immutable result and should avoid another project
scan. Class Discovery decides only whether that listener participates in the
current run. The listener remains the owner of artifact format, storage,
freshness, build identity, validation, publication, and the typed result it
exposes to consumers.

Do not implement this interface merely because a cache file may exist. A
listener returning `CompiledListenerState::Ready` promises that its result is
already loaded, validated, and usable.

## Lifecycle

`DiscoveryEngine::run()` materializes and validates every listener and its
typed targets before preparation. It then calls `prepare()` once on each
`CompiledListener`, in caller order.

| Preparation result | Engine behavior | Listener responsibility |
| --- | --- | --- |
| `Ready` | Excludes the listener from matching, `listen()`, and `finalize()` | Expose the loaded and validated domain result |
| `DiscoveryRequired` | Includes the listener in the ordinary shared scan | Build through `listen()` and validate or publish in `finalize()` |
| Exception | Stops before source materialization with `CD013` | Correct or replace the listener-owned artifact/policy, then retry the complete run |

If every listener is ready, the engine does not materialize the source iterable,
collect candidates, load catalogued candidate classes, or invoke a finalizer.
Listener target validation may still autoload the exact attribute, class, or
interface named by that listener. In the ready case an empty source list is
valid. If any compiled or ordinary listener needs discovery, at least one
source remains required and `CD004` reports an empty source list.

With a mixed listener set, sources are scanned once and only listeners requiring
discovery receive matches. Diagnostics retain the original caller index for
each active listener.

## Implement, compose, and invoke

A domain listener normally receives storage and policy through its constructor.
`prepare()` applies that policy and returns one of the two states. The fragment
below is intentionally partial; the complete executable class follows the same
contract in the shared example.

```php
use Wolfcharaa\ClassDiscovery\CompiledListener;
use Wolfcharaa\ClassDiscovery\CompiledListenerState;

final class RegistryListener implements CompiledListener
{
    public function __construct(
        private RegistryArtifactStore $artifacts,
        private RegistryRefreshPolicy $policy,
    ) {}

    public function prepare(): CompiledListenerState
    {
        $artifact = $this->artifacts->loadIfAccepted($this->policy);
        if ($artifact === null) {
            return CompiledListenerState::DiscoveryRequired;
        }

        $this->registry = $artifact->registry();

        return CompiledListenerState::Ready;
    }

    // Typed target attributes, listen(), finalize(), and registry() belong here.
}
```

The placeholder types and the listener's `registry` are application-owned, not
Class Discovery APIs. Compose the concrete listener in the host bootstrap and
pass the same instance to the engine:

```php
$listener = new RegistryListener($artifacts, $policy);
$report = (new DiscoveryEngine())->run($sources, [$listener]);
$registry = $listener->registry();
```

Run the complete example from a checkout or installed package:

```bash
php examples/compiled/run.php
php vendor/romanfedorskij/class-discovery/examples/compiled/run.php
# build_discovery=1 runtime_ready=1 services=1
```

The example demonstrates the extension lifecycle and atomic replacement of one
file. Its intentionally small JSON schema is not a production compatibility
format. A production listener should fail closed on every identity it promises,
such as schema, content hash, domain configuration fingerprint, and application
build ID.

## Choose refresh behavior

The host selects a listener implementation or constructor policy; the engine
does not inspect environment variables or infer freshness.

- Development may return `DiscoveryRequired` for a missing or stale result and
  publish a replacement during `finalize()`.
- A controlled build may force `DiscoveryRequired` explicitly.
- Production should normally return `Ready` only after strict artifact
  validation and throw when a required artifact is missing, corrupt, or belongs
  to another build. Silent live-discovery fallback is a listener/host policy,
  not a package default.

`prepare()` should load or validate existing state, not publish a new external
effect. Earlier ready listeners are not rolled back if a later preparation or
discovery phase fails.

## Publication, failure, and verification

`finalize()` is the last domain callback for a listener which required
discovery, so that listener may validate or atomically publish its own result.
The engine cannot make several listener-owned files one transaction: an earlier
finalizer may complete before a later one fails. A host requiring a coherent
multi-artifact release should publish into a release-specific temporary
directory and promote one host-owned manifest only after the complete engine
run succeeds.

The report distinguishes both paths:

- `readyListenerCount` counts compiled listeners which returned `Ready`;
- `discoveryListenerCount` counts ordinary and compiled listeners which entered
  discovery;
- `finalizedListenerCount` counts only successfully finalized discovery
  listeners.

The report never contains the domain result. Obtain it from the concrete
listener's typed API after `run()` returns. Verify both a stale build path and a
fresh runtime path, an invalid required artifact that produces `CD013`, and an
all-ready run whose source iterable is never touched. See
[diagnostics](diagnostics.md) before implementing retry behavior.
