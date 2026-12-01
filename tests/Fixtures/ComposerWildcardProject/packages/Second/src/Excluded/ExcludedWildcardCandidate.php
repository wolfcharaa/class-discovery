<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests\Fixtures\ComposerWildcardProject\Second\Excluded;

use Wolfcharaa\ClassDiscovery\Tests\MessageMarker;

#[MessageMarker('excluded-wildcard')]
final class ExcludedWildcardCandidate {}
