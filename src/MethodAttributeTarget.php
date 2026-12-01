<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/**
 * Declares a method-attribute type and explicit method-inheritance scope.
 *
 * Every PHP method visibility is eligible. `Declared` keeps methods declared
 * by the dispatched class; `Effective` uses its effective reflection method
 * set, including inherited public/protected methods but not private parent
 * methods hidden from the child.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class MethodAttributeTarget
{
    /** @param class-string $attribute */
    public function __construct(
        public string $attribute,
        public MethodScope $scope,
        public AttributeMatchMode $mode = AttributeMatchMode::Exact,
    ) {}
}
