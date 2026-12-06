<?php

declare(strict_types=1);

namespace App\Infrastructure\Concerns;

use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionProperty;

/**
 * @see EloquentDomainMappableInterface
 */
trait AutoDomainMappingTrait
{
    /**
     * @return class-string
     */
    abstract protected function domainClass(): string;

    public function toDomain(): object
    {
        $class = $this->domainClass();
        $reflection = new ReflectionClass($class);
        $constructor = $reflection->getConstructor();

        if ($constructor === null) {
            return new $class();
        }

        $args = [];
        foreach ($constructor->getParameters() as $param) {
            $snakeName = Str::snake($param->getName());
            $args[$param->getName()] = $this->getAttribute($snakeName);
        }

        return new $class(...$args);
    }

    /**
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array
    {
        $reflection = new ReflectionClass($entity);
        $attributes = [];

        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $prop) {
            $snakeName = Str::snake($prop->getName());
            $attributes[$snakeName] = $prop->getValue($entity);
        }

        return $attributes;
    }
}
