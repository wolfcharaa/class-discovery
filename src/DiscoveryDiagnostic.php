<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/** Safe structured context for one stable discovery failure code. */
final readonly class DiscoveryDiagnostic
{
    /** @param class-string<DiscoveryListener>|null $listenerClass */
    public function __construct(
        public string $code,
        public DiscoveryPhase $phase,
        public string $message,
        public string $subjectKind,
        public string $subject,
        public ?string $sourcePath = null,
        public ?string $listenerClass = null,
        public ?int $listenerIndex = null,
        public ?string $expected = null,
        public ?string $actual = null,
        public ?string $causeClass = null,
    ) {}
}
