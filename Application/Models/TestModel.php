<?php

declare(strict_types=1);

namespace Application\Models;

use Core\Model;

/**
 * TestModel
 */
class TestModel extends Model
{
    public string $table = 'tabla_pruebas';

    public function __construct()
    {
        parent::__construct('default');
    }

    /**
     * Example query builder usage with Doctrine DBAL 4
     */
    public function testFunction(): void
    {
        if ($this->db === null) {
            throw new \RuntimeException('Database connection is not initialized.');
        }

        echo '<pre>';

        $qb = $this->db->createQueryBuilder()
            ->select('*')
            ->from('test_table', 't')
            ->where('t.id <= 3');

        var_dump($qb->executeQuery());

        echo "\n--------- fetch single ---------\n";
        var_dump($qb->executeQuery()->fetchAssociative());

        echo "\n--------- fetch all ---------\n";
        var_dump($qb->executeQuery()->fetchAllAssociative());
        echo '</pre>';
    }
}
