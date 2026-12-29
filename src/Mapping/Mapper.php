<?php

declare(strict_types=1);

namespace Ingot\Mapping;

use Ingot\Coercion;
use Ingot\Error\ErrorReport;
use Ingot\Error\MappingError;
use Ingot\JsonPointer;
use Ingot\Mapping\Metadata\MetadataFactory;
use Ingot\Mapping\Type\TypeParser;
use Ingot\MappingFailure;
use Ingot\MappingResult;
use Ingot\MappingSuccess;
use Ingot\Schema\SchemaValidator;
use Ingot\Schema\SchemaVault;
use Ingot\Source;
use Ingot\TreeMapper;
use Ingot\Validation\ValidationContext;

/**
 * The TreeMapper implementation: schema pre-check (per-call override or
 * vault) → hydration → semantic validators, one aggregated report.
 *
 * Built by {@see \Ingot\MapperBuilder}; build once, map many times.
 *
 * @internal
 */
final readonly class Mapper implements TreeMapper
{
    private Normalizer $normalizer;

    public function __construct(
        private TypeParser $parser,
        private MetadataFactory $metadata,
        private VariantRegistry $variants,
        private ValidatorRegistry $validators,
        private SchemaValidator $schemaValidator,
        private SchemaVault $vault,
        private Coercion $coercion,
    ) {
        $this->normalizer = new Normalizer($metadata, $variants);
    }

    public function map(string $target, Source $source): mixed
    {
        return $this->tryMap($target, $source)->value();
    }

    public function tryMap(string $target, Source $source): MappingResult
    {
        try {
            $data = $source->data();
        } catch (\JsonException $exception) {
            return new MappingFailure(ErrorReport::of(
                new MappingError(JsonPointer::root(), 'source.malformed_json', $exception->getMessage()),
            ));
        }

        $schemaReport = $this->schemaCheck($target, $source, $data);

        if (!$schemaReport->isEmpty()) {
            return new MappingFailure($schemaReport);
        }

        $type = $this->parser->parse($target);
        $hydrator = new Hydrator($this->metadata, $this->variants, $this->coercion, !$this->validators->isEmpty());
        [$value, $errors, $objects] = $hydrator->hydrate($type, $data);

        if ($errors !== []) {
            return new MappingFailure(ErrorReport::of(...$errors));
        }

        $semanticReport = $this->runValidators($objects, $value);

        if (!$semanticReport->isEmpty()) {
            return new MappingFailure($semanticReport);
        }

        return new MappingSuccess($value);
    }

    public function normalize(mixed $value): mixed
    {
        return $this->normalizer->normalize($value);
    }

    private function schemaCheck(string $target, Source $source, mixed $data): ErrorReport
    {
        $schema = $source->schemaOverride;

        if ($schema === null && (class_exists($target) || interface_exists($target))) {
            $schema = $this->vault->resolve($target, $data);
        }

        if ($schema === null) {
            return ErrorReport::none();
        }

        return $this->schemaValidator->validate($data, $schema);
    }

    /**
     * Runs bound validators over the recorded objects. The recording order is
     * construction order, which is post-order: children validate before their
     * parents and the document root validates last.
     *
     * @param list<array{object, JsonPointer}> $objects
     */
    private function runValidators(array $objects, mixed $root): ErrorReport
    {
        $report = ErrorReport::none();

        foreach ($objects as [$object, $path]) {
            foreach ($this->validators->for($object) as $validator) {
                $context = new ValidationContext($path, $root);
                $validator->validate($object, $context);
                $report = $report->merge($context->errors());
            }
        }

        return $report;
    }
}
