<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests\Fixtures;

use Wolfcharaa\ClassDiscovery\Tests\CandidateContract;
use Wolfcharaa\ClassDiscovery\Tests\ChildMarker;
use Wolfcharaa\ClassDiscovery\Tests\HandlerMarker;
use Wolfcharaa\ClassDiscovery\Tests\MessageMarker;

#[MessageMarker('candidate')]
#[ChildMarker]
final class AttributedCandidate implements CandidateContract
{
    #[HandlerMarker('handle')]
    public function handle(): void {}
}
