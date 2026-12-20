<?php

declare(strict_types=1);

namespace GouveaTech\Core\Application;

class Application
{
}

namespace GouveaTech\Core\Config;

class ConfigRepository
{
    /** @param array<string, mixed> $values */
    public function __construct(array $values = [])
    {
    }
}

namespace GouveaTech\Core\Container;

class Container
{
    public function has(string $id): bool
    {
        return false;
    }

    public function get(string $id): mixed
    {
        return null;
    }

    public function instance(string $id, mixed $instance): self
    {
        return $this;
    }

    /** @param array<string, mixed> $parameters */
    public function bind(
        string $id,
        ?string $implementation = null,
        Lifetime $lifetime = Lifetime::TRANSIENT,
        array $parameters = [],
    ): self {
        return $this;
    }

    public function runInScope(\GouveaTech\Core\Lifecycle\WorkUnitType $type, callable $operation, string $label = ''): mixed
    {
        return $operation();
    }
}

enum Lifetime
{
    case TRANSIENT;
    case SINGLETON;
    case SCOPED;
}

namespace GouveaTech\Core\Lifecycle;

enum WorkUnitType
{
    case TEST;
}

namespace GouveaTech\Core\Provider;

interface ServiceProvider
{
    public function id(): string;

    /** @return list<string> */
    public function dependencies(): array;

    public function register(\GouveaTech\Core\Container\Container $container, \GouveaTech\Core\Config\ConfigRepository $configuration): void;

    public function boot(\GouveaTech\Core\Application\Application $application): void;

    public function shutdown(\GouveaTech\Core\Application\Application $application): void;
}

namespace GouveaTech\Core\Exception;

class ContainerException extends \RuntimeException
{
}

final class ScopeNotActiveException extends ContainerException
{
}

final class NotFoundException extends ContainerException
{
}
