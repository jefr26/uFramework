<?php

declare(strict_types=1);

namespace Core;

use Respect\Validation\Mixins\Chain;
use Respect\Validation\ValidatorBuilder;

/**
 * Validation helper wrapping Respect\Validation 3.
 */
final class Validator
{
    /**
     * Create a new Respect\Validation rule builder.
     *
     * @return ValidatorBuilder Builder used to compose a validation rule.
     */
    public static function rule(): ValidatorBuilder
    {
        return ValidatorBuilder::init();
    }

    /**
     * Validate fields in an input array against their Respect\Validation rules.
     *
     * A missing field is validated as `null`. Fields that pass validation are omitted from the result.
     *
     * @param array<string, mixed>                  $data  Input values keyed by field name.
     * @param array<string, ValidatorBuilder|Chain> $rules Rules keyed by the field they validate.
     * @return array<string, string> Map of invalid field names to validation messages; empty when valid.
     */
    public static function validate(array $data, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $rule) {
            $value = $data[$field] ?? null;
            /** @var ValidatorBuilder $builder */
            $builder = $rule;
            $result = $builder->validate($value);
            if ($result->hasFailed()) {
                $errors[$field] = $result->getMessage();
            }
        }

        return $errors;
    }
}
