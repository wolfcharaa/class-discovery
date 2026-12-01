<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/**
 * Declares a direct class-attribute type that a listener wants to receive.
 *
 * Native class attributes are not inherited from parent classes. `InstanceOf`
 * applies to the attribute object's class/interface relationship, not to the
 * discovered class hierarchy.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class ClassAttributeTarget
{
    /** @param class-string $attribute */
    public function __construct(
        public string $attribute,
        public AttributeMatchMode $mode = AttributeMatchMode::Exact,
    ) {}
}
