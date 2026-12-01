<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/** Selects whether one compiled listener participates in the current discovery run. */
enum CompiledListenerState
{
    /** A validated listener-owned result is loaded and ready for consumers. */
    case Ready;

    /** The listener needs ordinary matching, delivery, and finalization. */
    case DiscoveryRequired;
}
