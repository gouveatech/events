<?php

declare(strict_types=1);

namespace GouveaTech\Events\Registry;

use GouveaTech\Events\Exception\ListenerRegistrationException;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionIntersectionType;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;
use Throwable;

/** @internal Registration-time validation for the PSR-14 one-event-argument contract. */
final class ListenerSignature
{
    /** Return a stable signature-cache key for non-closure callables. */
    public static function cacheKey(callable $listener): ?string
    {
        if (is_array($listener)) {
            $target = is_object($listener[0]) ? $listener[0]::class : (string) $listener[0];

            return $target . '::' . (string) $listener[1];
        }
        if (is_string($listener)) {
            return $listener;
        }
        if ($listener instanceof \Closure) {
            return null;
        }
        if (is_object($listener)) {
            return $listener::class . '::__invoke';
        }

        return null;
    }

    public static function assertCompatible(string $eventType, callable $listener): void
    {
        try {
            $reflection = self::reflect($listener);
        } catch (Throwable $failure) {
            throw new ListenerRegistrationException('The event listener cannot be inspected.', previous: $failure);
        }

        if ($reflection->getNumberOfParameters() !== 1) {
            throw new ListenerRegistrationException('A listener must declare exactly one event parameter.');
        }

        $parameter = $reflection->getParameters()[0];
        if ($parameter->isVariadic() || $parameter->isPassedByReference()) {
            throw new ListenerRegistrationException('The event parameter cannot be variadic or passed by reference.');
        }

        if (!self::accepts($parameter->getType(), $eventType, $reflection)) {
            throw new ListenerRegistrationException(
                "The listener parameter is not compatible with event type '{$eventType}'.",
            );
        }
    }

    private static function reflect(callable $listener): ReflectionFunctionAbstract
    {
        if ($listener instanceof \Closure) {
            return new ReflectionFunction($listener);
        }

        if (is_array($listener)) {
            return new ReflectionMethod($listener[0], (string) $listener[1]);
        }

        if (is_string($listener) && str_contains($listener, '::')) {
            [$class, $method] = explode('::', $listener, 2);

            return new ReflectionMethod($class, $method);
        }

        if (is_string($listener)) {
            return new ReflectionFunction($listener);
        }

        if (is_object($listener)) {
            return new ReflectionMethod($listener, '__invoke');
        }

        throw new ListenerRegistrationException('Unsupported listener callable.');
    }

    private static function accepts(?ReflectionType $type, string $eventType, ReflectionFunctionAbstract $callable): bool
    {
        if ($type === null) {
            return true;
        }

        if ($type instanceof ReflectionNamedType) {
            $name = $type->getName();
            if ($type->isBuiltin()) {
                return $name === 'mixed' || $name === 'object';
            }

            $declaringClass = $callable instanceof ReflectionMethod
                ? $callable->getDeclaringClass()
                : $callable->getClosureScopeClass();
            if ($name === 'self' || $name === 'static') {
                $name = $declaringClass?->getName() ?? $name;
            } elseif ($name === 'parent') {
                $parentClass = $declaringClass?->getParentClass();
                if (!$parentClass instanceof ReflectionClass) {
                    return false;
                }
                $name = $parentClass->getName();
            }

            return class_exists($name) || interface_exists($name)
                ? is_a($eventType, $name, true)
                : false;
        }

        if ($type instanceof ReflectionUnionType) {
            foreach ($type->getTypes() as $member) {
                if (self::accepts($member, $eventType, $callable)) {
                    return true;
                }
            }

            return false;
        }

        if ($type instanceof ReflectionIntersectionType) {
            foreach ($type->getTypes() as $member) {
                if (!self::accepts($member, $eventType, $callable)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }
}
