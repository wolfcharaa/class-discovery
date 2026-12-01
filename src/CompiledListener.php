<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/**
 * Opts a listener into reuse of its own prepared domain result.
 *
 * `prepare()` runs once after listener and target validation but before source
 * materialization. Returning `Ready` means the implementation has already
 * loaded and validated its application-owned result; the engine will not scan
 * sources or call `listen()`/`finalize()` for that listener. Returning
 * `DiscoveryRequired` selects the normal discovery lifecycle.
 *
 * The implementation owns artifact/cache policy, freshness, serialization,
 * build identity, publication, and its typed result. The engine treats the
 * returned state as authoritative and defines none of those policies.
 */
interface CompiledListener extends DiscoveryListener
{
    /** Loads a reusable result or requests participation in discovery. */
    public function prepare(): CompiledListenerState;
}
