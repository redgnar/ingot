<?php

declare(strict_types=1);

namespace Ingot\Attribute;

/**
 * The JSON form of the class is the JSON form of its one constructor
 * parameter: a value object around a string is a JSON string, a typed
 * collection is a JSON array. The parameter may be variadic, and then stands
 * for a list — PHP itself checks the elements. To be written back, the value
 * has to be kept in a property named like the parameter; every other property
 * is the business of the class and is neither read nor set.
 *
 * #[Constraints] and #[Format] on the parameter apply as on any member. Not
 * having exactly one parameter, or combining the attribute with #[Name],
 * #[Extras] or #[Discriminator], is a configuration error.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Transparent {}
