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
     * Create a new Respect\Validation builder instance.
     */
    public static function rule(): ValidatorBuilder
    {
        return ValidatorBuilder::init();
    }

    /**
     * Validate an associative input array against a map of Respect\Validation builders.
     *
     * @param array<string, mixed>                  $data
     * @param array<string, ValidatorBuilder|Chain> $rules
     * @return array<string, string> Map of field => error message (empty when valid)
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
