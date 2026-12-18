<?php

namespace Graphita\Graphita\Support;

use Closure;
use ReflectionClass;
use ReflectionProperty;

/**
 * Shared plumbing for the custom serialization of Walk and WalkFindingAlgorithm.
 *
 * Both classes persist their own properties in a compact form and must still
 * carry along any state a user subclass adds. "Own" and "extra" are decided by
 * comparing mangled property keys ("\0Class\0name" for private, "\0*\0name" for
 * protected) against the keys the base class itself declares, so adding a
 * property to the base class never needs a matching edit here.
 *
 * @internal
 */
final class SerializationSupport
{
    /**
     * @var array<string, array<string, true>>
     */
    private static array $declaredKeys = [];

    private function __construct()
    {
    }

    /**
     * Mangled keys of the non-static properties declared by $class itself
     * (not by its parents or children). Computed once per class.
     *
     * @param class-string $class
     * @return array<string, true>
     */
    public static function declaredKeys(string $class): array
    {
        if (isset(self::$declaredKeys[$class])) {
            return self::$declaredKeys[$class];
        }

        $keys = [];
        foreach ((new ReflectionClass($class))->getProperties() as $property) {
            if ($property->isStatic() || $property->class !== $class) {
                continue;
            }
            $keys[self::mangle($property, $class)] = true;
        }

        return self::$declaredKeys[$class] = $keys;
    }

    /**
     * State of $object that $owner does not declare itself (declared by a
     * subclass, or added dynamically), by mangled key. A subclass that defines
     * __sleep() limits what is kept, exactly like native serialization would.
     *
     * @param object $object
     * @param class-string $owner the base class that serializes its own properties
     * @return array<string, mixed>
     */
    public static function extraState(object $object, string $owner): array
    {
        $extra = array_diff_key((array) $object, self::declaredKeys($owner));
        if ($extra === [] || !method_exists($object, '__sleep')) {
            return $extra;
        }

        $only = array_flip((array) $object->__sleep());
        $kept = [];
        foreach ($extra as $key => $value) {
            if (isset($only[$key]) || isset($only[self::unmangle((string) $key)])) {
                $kept[$key] = $value;
            }
        }

        return $kept;
    }

    /**
     * Counterpart of extraState(): writes mangled-key values back, using a bound
     * closure so private properties of subclasses can be set.
     *
     * @param object $object
     * @param array<string, mixed> $extra
     * @return void
     */
    public static function restoreExtraState(object $object, array $extra): void
    {
        foreach ($extra as $key => $value) {
            $key = (string) $key;
            if ($key === '' || $key[0] !== "\0") {
                $object->$key = $value;
                continue;
            }

            $end = strpos($key, "\0", 1);
            $scope = substr($key, 1, $end - 1);
            $name = substr($key, $end + 1);
            /** @var class-string $bindScope same value as $scope, except for the '*' (protected) marker handled below */
            $bindScope = $scope;
            $set = Closure::bind(function ($name, $value) {
                $this->$name = $value;
            }, $object, $scope === '*' ? get_class($object) : $bindScope);
            $set($name, $value);
        }
    }

    /**
     * Entries of a legacy (native-format) property array that do not belong to
     * $owner, i.e. whose key does not start with the owner's private prefix.
     *
     * @param array<string, mixed> $data
     * @param string $privatePrefix "\0Owner\0"
     * @return array<string, mixed>
     */
    public static function foreignEntries(array $data, string $privatePrefix): array
    {
        $length = strlen($privatePrefix);
        $foreign = [];
        foreach ($data as $key => $value) {
            if (strncmp((string) $key, $privatePrefix, $length) !== 0) {
                $foreign[$key] = $value;
            }
        }

        return $foreign;
    }

    private static function mangle(ReflectionProperty $property, string $class): string
    {
        if ($property->isPrivate()) {
            return "\0" . $class . "\0" . $property->getName();
        }

        return $property->isProtected() ? "\0*\0" . $property->getName() : $property->getName();
    }

    private static function unmangle(string $key): string
    {
        $position = strrpos($key, "\0");

        return $position === false ? $key : substr($key, $position + 1);
    }
}
