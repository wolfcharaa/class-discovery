<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/**
 * Immutable non-empty set of every target match for one listener/class callback.
 *
 * Reflection attributes are not instantiated by the engine. A listener may
 * inspect names and arguments first and call `ReflectionAttribute::newInstance()`
 * only when its own domain registration requires an attribute object.
 * `classAttributes()`, `methodAttributes()`, and `types()` let the listener
 * impose a stricter combination such as class AND method matches.
 *
 * @implements \IteratorAggregate<int, DiscoveryMatch>
 */
final readonly class MatchCollection implements \IteratorAggregate, \Countable
{
    /** @param non-empty-list<DiscoveryMatch> $matches */
    public function __construct(private array $matches)
    {
        self::assertMatches($matches);
    }

    /** @param array<array-key, mixed> $matches */
    private static function assertMatches(array $matches): void
    {
        if ($matches === [] || !array_is_list($matches)) {
            throw new \InvalidArgumentException('MatchCollection requires a non-empty list of DiscoveryMatch instances.');
        }
        foreach ($matches as $match) {
            if (!$match instanceof DiscoveryMatch) {
                throw new \InvalidArgumentException('MatchCollection requires a non-empty list of DiscoveryMatch instances.');
            }
        }
    }

    /** @return non-empty-list<DiscoveryMatch> */
    public function all(): array
    {
        return $this->matches;
    }

    /** @return list<ClassAttributeMatch> */
    public function classAttributes(): array
    {
        return array_values(array_filter(
            $this->matches,
            static fn(DiscoveryMatch $match): bool => $match instanceof ClassAttributeMatch,
        ));
    }

    /** @return list<MethodAttributeMatch> */
    public function methodAttributes(): array
    {
        return array_values(array_filter(
            $this->matches,
            static fn(DiscoveryMatch $match): bool => $match instanceof MethodAttributeMatch,
        ));
    }

    /** @return list<TypeMatch> */
    public function types(): array
    {
        return array_values(array_filter(
            $this->matches,
            static fn(DiscoveryMatch $match): bool => $match instanceof TypeMatch,
        ));
    }

    public function count(): int
    {
        return \count($this->matches);
    }

    /** @return \Traversable<int, DiscoveryMatch> */
    public function getIterator(): \Traversable
    {
        yield from $this->matches;
    }
}
