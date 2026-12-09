<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Core\Model;
use Doctrine\DBAL\Connection;

/** Test double exposing the protected connection accessor of `Core\Model`. */
final class ExposingModel extends Model
{
    /**
     * Return the model's connection through the protected `db()` accessor.
     *
     * @return Connection The connection resolved or reused by the model constructor.
     * @throws \RuntimeException If the connection has not been initialized.
     */
    public function connectionForTest(): Connection
    {
        return $this->db();
    }
}
