<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests;

use Psr\Container\ContainerInterface;
use Testo\Assert;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;
use Wolfcharaa\ClassDiscovery\Bridge\Psr11\PsrContainerListenerProvider;
use Wolfcharaa\ClassDiscovery\ClassAttributeMatch;
use Wolfcharaa\ClassDiscovery\ClassAttributeTarget;
use Wolfcharaa\ClassDiscovery\DiscoveryDiagnostic;
use Wolfcharaa\ClassDiscovery\DiscoveryFailed;
use Wolfcharaa\ClassDiscovery\DiscoveryPhase;
use Wolfcharaa\ClassDiscovery\MatchCollection;
use Wolfcharaa\ClassDiscovery\MethodAttributeMatch;
use Wolfcharaa\ClassDiscovery\MethodAttributeTarget;
use Wolfcharaa\ClassDiscovery\MethodScope;
use Wolfcharaa\ClassDiscovery\TypeMatch;
use Wolfcharaa\ClassDiscovery\TypeTarget;

#[Test]
final class PublicValueContractTest
{
    /** @param array<array-key, mixed> $diagnostics */
    #[DataProvider('invalidDiagnosticLists')]
    public function discoveryFailureRejectsInvalidDiagnosticLists(array $diagnostics): never
    {
        Expect::exception(\InvalidArgumentException::class)
            ->withMessage('DiscoveryFailed requires a non-empty list of DiscoveryDiagnostic instances.');

        (new \ReflectionClass(DiscoveryFailed::class))->newInstance($diagnostics);

        throw new \LogicException('Expected DiscoveryFailed construction to reject invalid diagnostics.');
    }

    /** @return iterable<string, array{array<array-key, mixed>}> */
    public static function invalidDiagnosticLists(): iterable
    {
        yield 'empty' => [[]];
        yield 'not a list' => [[1 => self::diagnostic()]];
        yield 'wrong element type' => [[[self::diagnostic()]]];
    }

    /** @param array<array-key, mixed> $matches */
    #[DataProvider('invalidMatchLists')]
    public function matchCollectionRejectsInvalidMatchLists(array $matches): never
    {
        Expect::exception(\InvalidArgumentException::class)
            ->withMessage('MatchCollection requires a non-empty list of DiscoveryMatch instances.');

        (new \ReflectionClass(MatchCollection::class))->newInstance($matches);

        throw new \LogicException('Expected MatchCollection construction to reject invalid matches.');
    }

    /** @return iterable<string, array{array<array-key, mixed>}> */
    public static function invalidMatchLists(): iterable
    {
        yield 'empty' => [[]];
        yield 'not a list' => [[1 => new TypeMatch(new TypeTarget(CandidateContract::class))]];
        yield 'wrong element type' => [[new \stdClass()]];
    }

    /** @param array<array-key, mixed> $listenerIds */
    #[DataProvider('invalidListenerIdLists')]
    public function psrContainerProviderRejectsInvalidListenerIdLists(array $listenerIds): never
    {
        $container = new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                throw new \LogicException('The invalid provider must not resolve services.');
            }

            public function has(string $id): bool
            {
                return false;
            }
        };
        Expect::exception(\InvalidArgumentException::class)
            ->withMessage('PsrContainerListenerProvider requires a non-empty list of listener service IDs.');

        (new \ReflectionClass(PsrContainerListenerProvider::class))->newInstance($container, $listenerIds);

        throw new \LogicException('Expected PSR-11 provider construction to reject invalid listener IDs.');
    }

    /** @return iterable<string, array{array<array-key, mixed>}> */
    public static function invalidListenerIdLists(): iterable
    {
        yield 'empty' => [[]];
        yield 'not a list' => [['listener' => 'service']];
        yield 'empty service ID' => [['']];
        yield 'wrong element type' => [[42]];
    }

    public function exposesTheCompleteTypedMatchSetWithoutMutation(): void
    {
        $reflection = new \ReflectionClass(Fixtures\AttributedCandidate::class);
        $classAttribute = $reflection->getAttributes(MessageMarker::class)[0]
            ?? throw new \LogicException('Expected a class attribute fixture.');
        $method = $reflection->getMethod('handle');
        $methodAttribute = $method->getAttributes(HandlerMarker::class)[0]
            ?? throw new \LogicException('Expected a method attribute fixture.');
        $matches = [
            new ClassAttributeMatch(new ClassAttributeTarget(MessageMarker::class), $classAttribute),
            new MethodAttributeMatch(
                new MethodAttributeTarget(HandlerMarker::class, MethodScope::Declared),
                $method,
                $methodAttribute,
            ),
            new TypeMatch(new TypeTarget(CandidateContract::class)),
        ];

        $collection = new MatchCollection($matches);

        Assert::same($collection->all(), $matches);
        Assert::same($collection->classAttributes(), [$matches[0]]);
        Assert::same($collection->methodAttributes(), [$matches[1]]);
        Assert::same($collection->types(), [$matches[2]]);
        Assert::same($collection->count(), 3);
        Assert::same(iterator_to_array($collection), $matches);
    }

    private static function diagnostic(): DiscoveryDiagnostic
    {
        return new DiscoveryDiagnostic(
            code: 'CD999',
            phase: DiscoveryPhase::Configuration,
            message: 'A controlled diagnostic.',
            subjectKind: 'fixture',
            subject: 'value-contract',
        );
    }
}
