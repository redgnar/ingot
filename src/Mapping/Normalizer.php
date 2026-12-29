<?php

declare(strict_types=1);

namespace Ingot\Mapping;

use Ingot\Attribute\Transparent;
use Ingot\Mapping\Metadata\ClassMetadata;
use Ingot\Mapping\Metadata\MetadataFactory;
use Ingot\Mapping\Metadata\ParameterMetadata;
use Ingot\Mapping\Type\DateTimeType;
use Ingot\Mapping\Type\FormatKind;
use Ingot\Mapping\Type\NullableType;
use Ingot\Mapping\Type\TypeNode;

/**
 * The reverse of hydration: typed PHP values → json_encode-ready data,
 * driven by the same metadata the hydrator reads (zero drift).
 *
 * - constructor parameters and non-constructor members emit under their
 *   JSON keys (#[Name] honored),
 * - the #[Extras] bag merges back flat — unknown fields survive the
 *   round-trip untouched (raw \stdClass fragments pass through as-is),
 * - discriminated-union variants re-emit their discriminator field, which
 *   hydration consumed when selecting the variant,
 * - backed enums emit their value, \DateTimeInterface emits RFC 3339
 *   (#[Format('date')] members emit the full-date form instead).
 *
 * @internal
 */
final class Normalizer
{
    public function __construct(
        private readonly MetadataFactory $metadata,
        private readonly VariantRegistry $variants,
    ) {}

    public function normalize(mixed $value): mixed
    {
        /** @var \SplObjectStorage<object, null> $path */
        $path = new \SplObjectStorage();

        return $this->convert($value, $path);
    }

    /**
     * @param \SplObjectStorage<object, null> $path objects on the current descent path (cycle guard)
     */
    private function convert(mixed $value, \SplObjectStorage $path): mixed
    {
        if ($value === null || \is_scalar($value)) {
            return $value;
        }

        if (\is_array($value)) {
            $normalized = [];

            foreach ($value as $key => $item) {
                $normalized[$key] = $this->convert($item, $path);
            }

            return $normalized;
        }

        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DateTimeInterface::RFC3339);
        }

        if ($value instanceof \stdClass) {
            return $value; // a raw JSON fragment (e.g. inside an extras bag)
        }

        if (!\is_object($value)) {
            throw new \LogicException(\sprintf('Cannot normalize a value of type %s.', get_debug_type($value)));
        }

        return $this->object($value, $path);
    }

    /**
     * @param \SplObjectStorage<object, null> $path
     *
     * @return mixed an array or \stdClass, or whatever a #[Transparent] class stands for
     */
    private function object(object $value, \SplObjectStorage $path): mixed
    {
        if ($path->offsetExists($value)) {
            throw new \LogicException(\sprintf('Cannot normalize %s — the object graph contains a cycle.', $value::class));
        }

        $path->offsetSet($value);
        $metadata = $this->metadata->for($value::class);
        $reflection = new \ReflectionClass($value::class);

        if ($metadata->transparent !== null) {
            $inner = $this->member(self::standsFor($metadata->transparent, $reflection, $value), $metadata->transparent->type, $path);
            $path->offsetUnset($value);

            return $inner;
        }

        $result = $this->discriminatorEntry($value::class);

        foreach ($metadata->parameters as $parameter) {
            if ($parameter->isExtras || !$reflection->hasProperty($parameter->name)) {
                continue; // a constructor-only parameter leaves nothing to read back
            }

            $property = $reflection->getProperty($parameter->name);

            if (!$property->isInitialized($value)) {
                continue;
            }

            $memberValue = $property->getValue($value);

            if ($this->isOmittable($memberValue, $parameter->hasDefault, $parameter->default, $parameter->type)) {
                continue;
            }

            $result[$parameter->jsonKey] = $this->member($memberValue, $parameter->type, $path);
        }

        foreach ($metadata->properties as $member) {
            if ($member->isExtras) {
                continue;
            }

            $property = $reflection->getProperty($member->name);

            if (!$property->isInitialized($value)) {
                continue;
            }

            $memberValue = $property->getValue($value);

            if ($this->isOmittable($memberValue, $member->hasDefault, $member->default, $member->type)) {
                continue;
            }

            $result[$member->jsonKey] = $this->member($memberValue, $member->type, $path);
        }

        foreach ($this->extras($metadata, $reflection, $value) as $key => $extra) {
            $result[$key] = $this->convert($extra, $path);
        }

        $path->offsetUnset($value); // sharing an object between branches is legal, only true cycles are not

        return $result === [] ? new \stdClass() : $result;
    }

    /** @param \ReflectionClass<object> $reflection */
    private static function standsFor(ParameterMetadata $parameter, \ReflectionClass $reflection, object $value): mixed
    {
        if (!$reflection->hasProperty($parameter->name) || !$reflection->getProperty($parameter->name)->isInitialized($value)) {
            throw new \LogicException(\sprintf(
                'Cannot normalize %s — it is #[Transparent] and keeps no property "%s" to read its value from.',
                $value::class,
                $parameter->name,
            ));
        }

        return $reflection->getProperty($parameter->name)->getValue($value);
    }

    /**
     * Emits a member value, honoring the member's declared #[Format]: a
     * date-formatted \DateTimeImmutable round-trips as "Y-m-d", not RFC 3339.
     *
     * @param \SplObjectStorage<object, null> $path
     */
    private function member(mixed $value, TypeNode $type, \SplObjectStorage $path): mixed
    {
        if ($type instanceof NullableType) {
            $type = $type->inner;
        }

        if ($type instanceof DateTimeType && $type->format === FormatKind::Date && $value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return $this->convert($value, $path);
    }

    /**
     * A member is omitted when hydration would restore it from the missing
     * key anyway: values equal to the declared default, and nulls in nullable
     * members without a default. Keeps round-trips minimal — normalize()
     * never invents keys the source document did not have.
     */
    private function isOmittable(mixed $memberValue, bool $hasDefault, mixed $default, TypeNode $type): bool
    {
        if ($hasDefault) {
            return $this->isSame($memberValue, $default);
        }

        return $memberValue === null && $type instanceof NullableType;
    }

    /**
     * Two objects are never identical, so #[Transparent] ones are compared by what they stand for.
     * Any other object, a date above all, holds more than its written form shows.
     */
    private function isSame(mixed $value, mixed $default): bool
    {
        if ($value === $default) {
            return true;
        }

        if (\is_array($value) && \is_array($default)) {
            return array_keys($value) === array_keys($default)
                && array_all($value, fn(mixed $element, int|string $key): bool => $this->isSame($element, $default[$key]));
        }

        if (!\is_object($value) || !\is_object($default) || $value::class !== $default::class) {
            return false;
        }

        $reflection = new \ReflectionClass($value::class);
        $parameter = $reflection->getAttributes(Transparent::class) === [] ? null : $this->metadata->for($value::class)->transparent;

        return $parameter !== null
            && $this->isSame(self::standsFor($parameter, $reflection, $value), self::standsFor($parameter, $reflection, $default));
    }

    /**
     * The discriminator entry for a union variant: hydration consumed the
     * field when selecting the variant, so serialization must re-emit it.
     * Ancestors (parent classes and interfaces) are searched for a
     * #[Discriminator] whose map — or the runtime registry — names this class.
     *
     * @param class-string $class
     *
     * @return array<string, string>
     */
    private function discriminatorEntry(string $class): array
    {
        foreach ([...class_parents($class), ...class_implements($class)] as $ancestor) {
            $metadata = $this->metadata->for($ancestor);

            if ($metadata->discriminatorField === null) {
                continue;
            }

            $variants = [...$metadata->discriminatorMap, ...$this->variants->variantsFor($ancestor)];
            $selector = array_search($class, $variants, true);

            if ($selector !== false) {
                return [$metadata->discriminatorField => $selector];
            }
        }

        return [];
    }

    /**
     * @param \ReflectionClass<object> $reflection
     *
     * @return array<string, mixed>
     */
    private function extras(ClassMetadata $metadata, \ReflectionClass $reflection, object $value): array
    {
        $bag = $metadata->extrasParameter()->name ?? $metadata->extrasProperty()?->name;

        if ($bag === null) {
            return [];
        }

        $property = $reflection->getProperty($bag);

        if (!$property->isInitialized($value)) {
            return [];
        }

        $extras = $property->getValue($value);

        if (!\is_array($extras)) {
            return [];
        }

        /** @var array<string, mixed> $extras */
        return $extras;
    }
}
