<?php

declare(strict_types=1);

namespace Application\Models;

use Core\Model;

/** Example model demonstrating a DBAL query against the sample table. */
class TestModel extends Model
{
    /** Initialize the model with the default database connection. */
    public function __construct()
    {
        parent::__construct('default');
    }

    /**
     * Fetch rows from `test_table` whose `id` is at most 3.
     *
     * @return list<array<string, mixed>> Rows returned by the DBAL query.
     */
    public function testFunction(): array
    {
        return $this->db()->createQueryBuilder()
            ->select('*')
            ->from('test_table', 't')
            ->where('t.id <= 3')
            ->executeQuery()
            ->fetchAllAssociative();
    }
}
