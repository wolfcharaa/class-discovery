<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Internal;

use Wolfcharaa\ClassDiscovery\AttributeMatchMode;
use Wolfcharaa\ClassDiscovery\ClassAttributeMatch;
use Wolfcharaa\ClassDiscovery\ClassAttributeTarget;
use Wolfcharaa\ClassDiscovery\DiscoveredClass;
use Wolfcharaa\ClassDiscovery\DiscoveryMatch;
use Wolfcharaa\ClassDiscovery\MethodAttributeMatch;
use Wolfcharaa\ClassDiscovery\MethodAttributeTarget;
use Wolfcharaa\ClassDiscovery\MethodScope;
use Wolfcharaa\ClassDiscovery\TypeMatch;
use Wolfcharaa\ClassDiscovery\TypeTarget;

/** @internal Owns one cached reflection inspection for a discovered class. */
final class ClassMatcher
{
    /** @var list<\ReflectionAttribute<object>>|null */
    private ?array $classAttributes = null;

    /** @var list<array{method: \ReflectionMethod, attributes: list<\ReflectionAttribute<object>>}>|null */
    private ?array $methods = null;

    public function __construct(private readonly DiscoveredClass $class) {}

    /**
     * @param non-empty-list<ClassAttributeTarget|MethodAttributeTarget|TypeTarget> $targets
     * @return list<DiscoveryMatch>
     */
    public function matches(array $targets): array
    {
        $matches = [];
        foreach ($targets as $target) {
            if ($target instanceof ClassAttributeTarget) {
                foreach ($this->matchingAttributes($this->classAttributes(), $target->attribute, $target->mode) as $attribute) {
                    $matches[] = new ClassAttributeMatch($target, $attribute);
                }

                continue;
            }
            if ($target instanceof MethodAttributeTarget) {
                foreach ($this->methods() as $method) {
                    if ($target->scope === MethodScope::Declared
                        && $method['method']->getDeclaringClass()->getName() !== $this->class->name()) {
                        continue;
                    }
                    foreach ($this->matchingAttributes($method['attributes'], $target->attribute, $target->mode) as $attribute) {
                        $matches[] = new MethodAttributeMatch($target, $method['method'], $attribute);
                    }
                }

                continue;
            }
            if (is_a($this->class->name(), $target->type, true)) {
                $matches[] = new TypeMatch($target);
            }
        }

        return $matches;
    }

    /** @return list<\ReflectionAttribute<object>> */
    private function classAttributes(): array
    {
        return $this->classAttributes ??= $this->class->reflection->getAttributes();
    }

    /** @return list<array{method: \ReflectionMethod, attributes: list<\ReflectionAttribute<object>>}> */
    private function methods(): array
    {
        if ($this->methods !== null) {
            return $this->methods;
        }
        $methods = $this->class->reflection->getMethods();
        usort($methods, static fn(\ReflectionMethod $a, \ReflectionMethod $b): int => [strtolower($a->getName()), $a->getName(), $a->getDeclaringClass()->getName()] <=> [strtolower($b->getName()), $b->getName(), $b->getDeclaringClass()->getName()]);

        return $this->methods = array_map(
            static fn(\ReflectionMethod $method): array => [
                'method' => $method,
                'attributes' => $method->getAttributes(),
            ],
            $methods,
        );
    }

    /**
     * @param list<\ReflectionAttribute<object>> $attributes
     * @param class-string $type
     * @return list<\ReflectionAttribute<object>>
     */
    private function matchingAttributes(array $attributes, string $type, AttributeMatchMode $mode): array
    {
        return array_values(array_filter(
            $attributes,
            static fn(\ReflectionAttribute $attribute): bool => $mode === AttributeMatchMode::Exact
                ? strcasecmp($attribute->getName(), $type) === 0
                : is_a($attribute->getName(), $type, true),
        ));
    }
}
