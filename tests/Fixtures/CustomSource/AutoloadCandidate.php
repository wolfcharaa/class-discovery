<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests\Fixtures\CustomSource;

use Wolfcharaa\ClassDiscovery\Tests\SourceContractMarker;

#[SourceContractMarker('autoload')]
final class AutoloadCandidate {}
