<?php

declare(strict_types=1);

namespace Ingot\Tests\Mapping;

use Ingot\Coercion;
use Ingot\Error\ErrorReport;
use Ingot\MapperBuilder;
use Ingot\SchemaGen\SchemaGenerator;
use Ingot\Source;
use Ingot\Tests\Fixture\AnyValue;
use Ingot\Tests\Fixture\Article;
use Ingot\Tests\Fixture\DateDefaults;
use Ingot\Tests\Fixture\Day;
use Ingot\Tests\Fixture\Forgetful;
use Ingot\Tests\Fixture\ForgetfulDefault;
use Ingot\Tests\Fixture\LoopA;
use Ingot\Tests\Fixture\ObjectDefaults;
use Ingot\Tests\Fixture\Rows;
use Ingot\Tests\Fixture\SelfWrapping;
use Ingot\Tests\Fixture\SelfWrappingDocblock;
use Ingot\Tests\Fixture\Slug;
use Ingot\Tests\Fixture\Slugs;
use Ingot\Tests\Fixture\TransparentAbstract;
use Ingot\Tests\Fixture\TransparentEmpty;
use Ingot\Tests\Fixture\TransparentExtras;
use Ingot\Tests\Fixture\TransparentNamed;
use Ingot\Tests\Fixture\TransparentPair;
use Ingot\Tests\Fixture\TransparentTree;
use Ingot\Tests\Fixture\TransparentUnion;
use Ingot\Tests\Fixture\Uninitialized;
use Ingot\Tests\Fixture\UnionOfTransparent;
use Ingot\Tests\Fixture\WrapsPair;
use Ingot\Tests\Fixture\WrapsSlug;
use Ingot\Validation\ObjectValidator;
use Ingot\Validation\ValidationContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TransparentTest extends TestCase
{
    public function testMapsAValueObjectAndACollectionFromWhatTheyStandFor(): void
    {
        // GIVEN
        $source = Source::json('{"slug": "news", "related": ["a", "b"], "parent": "root"}');

        // WHEN
        $article = MapperBuilder::create()->build()->map(Article::class, $source);

        // THEN
        self::assertEquals(new Article(new Slug('news'), new Slugs(new Slug('a'), new Slug('b')), new Slug('root')), $article);
    }

    public function testMapsATransparentRoot(): void
    {
        // WHEN
        $slug = MapperBuilder::create()->build()->map(Slug::class, Source::json('"news"'));

        // THEN
        self::assertEquals(new Slug('news'), $slug);
    }

    /** @param class-string $class */
    #[DataProvider('roundTrips')]
    public function testWritesBackWhatItRead(string $class, string $json): void
    {
        // GIVEN
        $mapper = MapperBuilder::create()->build();

        // WHEN
        $written = $mapper->normalize($mapper->map($class, Source::json($json)));

        // THEN
        self::assertSame($json, json_encode($written));
    }

    /** @return iterable<string, array{class-string, string}> */
    public static function roundTrips(): iterable
    {
        yield 'members' => [Article::class, '{"slug":"news","related":["a","b"],"parent":"root"}'];
        yield 'a member left out' => [Article::class, '{"slug":"news","related":["a"]}'];
        yield 'a collection' => [Slugs::class, '["a","b"]'];
        yield 'a type from the docblock of a variadic parameter' => [Rows::class, '[[1,2],[]]'];
        yield 'a format' => [Day::class, '"2026-12-29"'];
        yield 'an object' => [AnyValue::class, '{"a":{"b":1}}'];
        yield 'null' => [AnyValue::class, 'null'];
        yield 'a transparent class in another' => [WrapsSlug::class, '"news"'];
        yield 'null in a transparent class' => [WrapsSlug::class, 'null'];
        yield 'a class that contains itself' => [TransparentTree::class, '[[],[[]]]'];
    }

    #[DataProvider('objectDefaults')]
    public function testLeavesOutAnObjectEqualToTheDefault(string $json, string $expected): void
    {
        // GIVEN another mapper, so that the default is another instance too
        $object = MapperBuilder::create()->build()->map(ObjectDefaults::class, Source::json($json));

        // WHEN
        $written = MapperBuilder::create()->build()->normalize($object);

        // THEN
        self::assertSame($expected, json_encode($written));
    }

    /** @return iterable<string, array{string, string}> */
    public static function objectDefaults(): iterable
    {
        yield 'nothing given' => ['{}', '{}'];
        yield 'the defaults given' => ['{"slug":"news","related":["a","b"],"value":1}', '{}'];
        yield 'fewer elements' => ['{"related":["a"]}', '{"related":["a"]}'];
        yield 'an element of another value' => ['{"related":["a","c"]}', '{"related":["a","c"]}'];
        yield 'other values' => ['{"slug":"a","related":["a"],"value":"1"}', '{"slug":"a","related":["a"],"value":"1"}'];
        yield 'a list in place of a number' => ['{"value":[1]}', '{"value":[1]}'];
        yield 'null in place of an object' => ['{"value":null}', '{"value":null}'];
    }

    public function testADefaultNobodyChangedNeedsNoValueToCompare(): void
    {
        // GIVEN
        $mapper = MapperBuilder::create()->build();

        // WHEN
        $written = $mapper->normalize($mapper->map(ForgetfulDefault::class, Source::json('{}')));

        // THEN
        self::assertSame('{}', json_encode($written));
    }

    public function testAlwaysWritesADateBecauseItsDefaultMayChange(): void
    {
        // GIVEN
        $today = new \DateTimeImmutable()->format('Y-m-d');

        // WHEN
        $written = MapperBuilder::create()->build()->normalize(new DateDefaults());

        // THEN
        self::assertSame(['day' => $today, 'wrapped' => $today], $written);
    }

    public function testWritesASharedValueTwice(): void
    {
        // GIVEN
        $slug = new Slug('news');

        // WHEN
        $written = MapperBuilder::create()->build()->normalize([$slug, $slug]);

        // THEN
        self::assertSame(['news', 'news'], $written);
    }

    /** @param list<string> $expected each a pointer and a code */
    #[DataProvider('refused')]
    public function testReportsAtTheValueItself(string $json, array $expected): void
    {
        // WHEN
        $result = MapperBuilder::create()->build()->tryMap(Article::class, Source::json($json));

        // THEN
        self::assertSame($expected, self::codes($result->errors()));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function refused(): iterable
    {
        yield 'another type' => ['{"slug": {"value": "news"}, "related": "a"}', ['/slug mapping.type', '/related mapping.type']];
        yield 'constraints' => ['{"slug": "NEWS", "related": []}', ['/slug mapping.pattern', '/related mapping.min_items']];
        yield 'too many elements' => ['{"slug": "news", "related": ["a", "b", "c", "d"]}', ['/related mapping.max_items']];
        yield 'the constructor' => ['{"slug": "forbidden", "related": ["a"]}', ['/slug mapping.constructor']];
        yield 'elements' => ['{"slug": "news", "related": ["a", 1, "forbidden"]}', ['/related/1 mapping.type', '/related/2 mapping.constructor']];
        yield 'null' => ['{"slug": null, "related": ["a"]}', ['/slug mapping.type']];
    }

    public function testCoercesTheValueInLaxMode(): void
    {
        // GIVEN
        $mapper = MapperBuilder::create()->withCoercion(Coercion::Lax)->build();

        // WHEN
        $rows = $mapper->map(Rows::class, Source::json('[["1"]]'));

        // THEN
        self::assertSame([[1]], $rows->rows);
    }

    public function testValidatorsRunOnTransparentObjects(): void
    {
        // GIVEN
        $validator = new class implements ObjectValidator {
            public function validate(object $object, ValidationContext $context): void
            {
                $context->addError('', 'test.seen', 'Seen.');
            }
        };
        $mapper = MapperBuilder::create()->withValidator(Slug::class, $validator)->build();

        // WHEN
        $result = $mapper->tryMap(Article::class, Source::json('{"slug": "news", "related": ["a"]}'));

        // THEN
        self::assertSame(['/slug test.seen', '/related/0 test.seen'], self::codes($result->errors()));
    }

    public function testTheSchemaDescribesWhatTheClassStandsFor(): void
    {
        // WHEN
        $document = json_decode((string) json_encode(new SchemaGenerator()->generate(Article::class)->document), true);

        // THEN
        self::assertIsArray($document);
        self::assertSame([
            'Ingot.Tests.Fixture.Article' => [
                'type' => 'object',
                'properties' => [
                    'slug' => ['$ref' => '#/$defs/Ingot.Tests.Fixture.Slug'],
                    'related' => ['$ref' => '#/$defs/Ingot.Tests.Fixture.Slugs'],
                    'parent' => ['anyOf' => [['$ref' => '#/$defs/Ingot.Tests.Fixture.Slug'], ['type' => 'null']]],
                ],
                'required' => ['slug', 'related'],
                'additionalProperties' => false,
            ],
            'Ingot.Tests.Fixture.Slug' => ['type' => 'string', 'maxLength' => 10, 'pattern' => '^[a-z]+$'],
            'Ingot.Tests.Fixture.Slugs' => ['type' => 'array', 'items' => ['$ref' => '#/$defs/Ingot.Tests.Fixture.Slug'], 'minItems' => 1, 'maxItems' => 3],
        ], $document['$defs']);
    }

    public function testTheSchemaOfAnythingAcceptsAnything(): void
    {
        // WHEN
        $schema = new SchemaGenerator()->generate(AnyValue::class);

        // THEN
        self::assertStringContainsString('"$defs":{"Ingot.Tests.Fixture.AnyValue":true}', (string) json_encode($schema->document));
    }

    /** @param class-string $class */
    #[DataProvider('misconfigured')]
    public function testRefusesAClassThatCannotBeTransparent(string $class, string $message): void
    {
        // THEN
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage($message);

        // WHEN
        MapperBuilder::create()->build()->tryMap($class, Source::json('{"type": "any"}'));
    }

    /** @return iterable<string, array{class-string, string}> */
    public static function misconfigured(): iterable
    {
        $shape = 'must be instantiable and have exactly one constructor parameter';
        $mix = 'does not go with #[Discriminator], #[Name] or #[Extras]';
        yield 'two parameters' => [TransparentPair::class, $shape];
        yield 'no constructor' => [TransparentEmpty::class, $shape];
        yield 'abstract' => [TransparentAbstract::class, $shape];
        yield 'a name' => [TransparentNamed::class, $mix];
        yield 'extras' => [TransparentExtras::class, $mix];
        yield 'a union' => [TransparentUnion::class, $mix];
        yield 'itself' => [SelfWrapping::class, 'stands for itself'];
        yield 'itself, repeated in the docblock' => [SelfWrappingDocblock::class, 'stands for itself'];
        yield 'a class that leads back to it' => [LoopA::class, 'stands for itself'];
        yield 'a variant' => [UnionOfTransparent::class, 'cannot be a variant of a discriminated union'];
    }

    public function testTheSchemaRefusesATransparentVariant(): void
    {
        // THEN
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('cannot be a variant of a discriminated union');

        // WHEN
        new SchemaGenerator()->generate(UnionOfTransparent::class);
    }

    public function testRefusesToWriteAValueTheClassDidNotKeep(): void
    {
        // THEN
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('keeps no property "value"');

        // WHEN
        MapperBuilder::create()->build()->normalize(new Forgetful('news'));
    }

    public function testRefusesToWriteAValueThatWasNeverSet(): void
    {
        // THEN
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('keeps no property "value"');

        // WHEN
        MapperBuilder::create()->build()->normalize(new Uninitialized(''));
    }

    public function testAClassRefusedOnceIsRefusedAgainForTheSameReason(): void
    {
        // GIVEN
        $mapper = MapperBuilder::create()->build();
        $messages = [];

        // WHEN
        for ($attempt = 0; $attempt < 2; ++$attempt) {
            try {
                $mapper->tryMap(WrapsPair::class, Source::json('1'));
            } catch (\LogicException $exception) {
                $messages[] = $exception->getMessage();
            }
        }

        // THEN
        $message = TransparentPair::class . ' is #[Transparent], so it must be instantiable and have exactly one constructor parameter.';
        self::assertSame([$message, $message], $messages);
    }

    /** @return list<string> */
    private static function codes(ErrorReport $report): array
    {
        return array_map(static fn($error): string => $error->pointer->toString() . ' ' . $error->code, $report->errors);
    }
}
