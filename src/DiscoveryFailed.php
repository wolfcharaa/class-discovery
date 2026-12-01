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
    private bool $packageOwned = false;

    /** @param non-empty-list<DiscoveryDiagnostic> $diagnostics */
    public function __construct(
        private readonly array $diagnostics,
        ?\Throwable $previous = null,
    ) {
        self::assertDiagnostics($diagnostics);

        parent::__construct($diagnostics[0]->message, 0, $previous);
    }

    /** @param array<array-key, mixed> $diagnostics */
    private static function assertDiagnostics(array $diagnostics): void
    {
        if ($diagnostics === [] || !array_is_list($diagnostics)) {
            throw new \InvalidArgumentException('DiscoveryFailed requires a non-empty list of DiscoveryDiagnostic instances.');
        }
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof DiscoveryDiagnostic) {
                throw new \InvalidArgumentException('DiscoveryFailed requires a non-empty list of DiscoveryDiagnostic instances.');
            }
        }
    }

    /**
     * Builds a failure whose diagnostics were produced by this package.
     *
     * @param non-empty-list<DiscoveryDiagnostic> $diagnostics
     * @internal
     */
    public static function fromPackage(array $diagnostics, ?\Throwable $previous = null): self
    {
        $failure = new self($diagnostics, $previous);
        $failure->packageOwned = true;

        return $failure;
    }

    /** @internal */
    public function isPackageOwned(): bool
    {
        return $this->packageOwned;
    }

    /** @return non-empty-list<DiscoveryDiagnostic> */
    public function diagnostics(): array
    {
        return $this->diagnostics;
    }
}
