<?php

declare(strict_types=1);

namespace Tests;

use Core\Model;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class ModelTest extends TestCase
{
    protected function tearDown(): void
    {
        Model::clearConnections();
        $keys = [
            'DB_DRIVER',
            'DB_MEMORY',
            'DB_ANALYTICS_DRIVER',
            'DB_ANALYTICS_MEMORY',
        ];
        foreach ($keys as $key) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }
    }

    public function testRejectsInvalidDatabaseKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Model('../evil');
    }

    public function testReusesInjectedConnectionAndExecutesDbal4Query(): void
    {
        if (!extension_loaded('pdo_sqlite') && !extension_loaded('sqlite3')) {
            $this->markTestSkipped('SQLite extension not available.');
        }

        $driver = extension_loaded('pdo_sqlite') ? 'pdo_sqlite' : 'sqlite3';
        $conn = DriverManager::getConnection([
            'driver' => $driver,
            'memory' => true,
        ]);
        $conn->executeStatement('CREATE TABLE items (id INTEGER PRIMARY KEY, title TEXT)');
        $conn->executeStatement("INSERT INTO items (id, title) VALUES (1, 'php85')");

        Model::setConnection('test_db', $conn);

        $modelA = new Model('test_db');
        $modelB = new Model('test_db');

        $this->assertSame($modelA->db, $modelB->db);
        $this->assertNotNull($modelA->db);

        $row = $modelA->db->createQueryBuilder()
            ->select('id', 'title')
            ->from('items')
            ->where('id = 1')
            ->executeQuery()
            ->fetchAssociative();

        $this->assertSame(['id' => 1, 'title' => 'php85'], $row);
    }

    public function testLoadsNamedConnectionFromEnvironment(): void
    {
        if (!extension_loaded('pdo_sqlite') && !extension_loaded('sqlite3')) {
            $this->markTestSkipped('SQLite extension not available.');
        }

        $driver = extension_loaded('pdo_sqlite') ? 'pdo_sqlite' : 'sqlite3';
        $_ENV['DB_ANALYTICS_DRIVER'] = $driver;
        $_ENV['DB_ANALYTICS_MEMORY'] = 'true';

        $model = new Model('analytics');
        $this->assertNotNull($model->db);
        $this->assertSame(1, $model->db->fetchOne('SELECT 1'));
    }

    public function testThrowsWhenEnvironmentConfigIsMissing(): void
    {
        $this->expectException(\RuntimeException::class);
        new Model('default');
    }
}
