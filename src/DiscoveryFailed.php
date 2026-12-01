<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/**
 * Reports a safe discovery failure while preserving its original cause.
 *
 * Diagnostics contain package-owned context only. Arbitrary nested exception
 * messages remain available through `getPrevious()` and are not copied into
 * the public message.
 */
final class DiscoveryFailed extends \RuntimeException
{
    /** @param non-empty-list<DiscoveryDiagnostic> $diagnostics */
    public function __construct(
        private readonly array $diagnostics,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($diagnostics[0]->message, 0, $previous);
    }

    /** @return non-empty-list<DiscoveryDiagnostic> */
    public function diagnostics(): array
    {
        return $this->diagnostics;
    }
}
