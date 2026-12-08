<?php

declare(strict_types=1);

namespace Tests;

use Core\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testValidatePassesWithValidInput(): void
    {
        $errors = Validator::validate(
            ['name' => 'Jonathan', 'age' => 30],
            [
                'name' => Validator::rule()->stringType()->notBlank(),
                'age' => Validator::rule()->intType()->positive(),
            ]
        );

        $this->assertSame([], $errors);
    }

    public function testValidateReturnsErrorMessagesForInvalidInput(): void
    {
        $errors = Validator::validate(
            ['name' => '', 'age' => -5],
            [
                'name' => Validator::rule()->stringType()->notBlank(),
                'age' => Validator::rule()->intType()->positive(),
            ]
        );

        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('age', $errors);
        $this->assertNotSame('', $errors['name']);
        $this->assertNotSame('', $errors['age']);
    }
}
