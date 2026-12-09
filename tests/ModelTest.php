<?php

declare(strict_types=1);

namespace Tests;

use Core\Model;
use Doctrine\DBAL\Connection;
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
            'DB_SSL_CA',
            'DB_SSL_CERT',
            'DB_SSL_KEY',
            'DB_SSL_CIPHER',
            'DB_SSL_VERIFY_SERVER_CERT',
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

    public function testMysqlConfigurationDefaultsToUtf8mb4AndSupportsTls(): void
    {
        $_ENV['DB_DRIVER'] = 'pdo_mysql';
        $supportsMysqlTls = defined('Pdo\\Mysql::ATTR_SSL_CA')
            && defined('Pdo\\Mysql::ATTR_SSL_CERT')
            && defined('Pdo\\Mysql::ATTR_SSL_KEY')
            && defined('Pdo\\Mysql::ATTR_SSL_CIPHER')
            && defined('Pdo\\Mysql::ATTR_SSL_VERIFY_SERVER_CERT');
        if ($supportsMysqlTls) {
            $_ENV['DB_SSL_CA'] = '/etc/ssl/certs/mysql-ca.pem';
            $_ENV['DB_SSL_CERT'] = '/etc/ssl/certs/client-cert.pem';
            $_ENV['DB_SSL_KEY'] = '/etc/ssl/private/client-key.pem';
            $_ENV['DB_SSL_CIPHER'] = 'TLS_AES_256_GCM_SHA384';
        }
        $model = (new \ReflectionClass(Model::class))->newInstanceWithoutConstructor();
        $loader = new \ReflectionMethod(Model::class, 'loadFromEnvironment');
        /** @var array<string, mixed> $configuration */
        $configuration = $loader->invoke($model, 'default');

        $this->assertSame('utf8mb4', $configuration['charset']);
        $this->assertIsArray($configuration['driverOptions']);
        if ($supportsMysqlTls) {
            $driverOptions = $configuration['driverOptions'];
            $this->assertSame('/etc/ssl/certs/mysql-ca.pem', $driverOptions[(int) constant('Pdo\\Mysql::ATTR_SSL_CA')]);
            $this->assertSame(
                '/etc/ssl/certs/client-cert.pem',
                $driverOptions[(int) constant('Pdo\\Mysql::ATTR_SSL_CERT')]
            );
            $this->assertSame(
                '/etc/ssl/private/client-key.pem',
                $driverOptions[(int) constant('Pdo\\Mysql::ATTR_SSL_KEY')]
            );
            $this->assertSame('TLS_AES_256_GCM_SHA384', $driverOptions[(int) constant('Pdo\\Mysql::ATTR_SSL_CIPHER')]);
            $this->assertTrue($driverOptions[(int) constant('Pdo\\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')]);
        }
    }

    public function testMysqlTlsCertificateVerificationCanBeDisabled(): void
    {
        if (!defined('Pdo\\Mysql::ATTR_SSL_CA') || !defined('Pdo\\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')) {
            $this->markTestSkipped('MySQL TLS options are not available.');
        }

        $_ENV['DB_DRIVER'] = 'pdo_mysql';
        $_ENV['DB_SSL_CA'] = '/etc/ssl/certs/mysql-ca.pem';
        $_ENV['DB_SSL_VERIFY_SERVER_CERT'] = 'false';

        $model = (new \ReflectionClass(Model::class))->newInstanceWithoutConstructor();
        $loader = new \ReflectionMethod(Model::class, 'loadFromEnvironment');
        /** @var array<string, mixed> $configuration */
        $configuration = $loader->invoke($model, 'default');
        $driverOptions = $configuration['driverOptions'];

        $this->assertFalse($driverOptions[(int) constant('Pdo\\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')]);
    }

    public function testProtectedDatabaseAccessorReturnsConnection(): void
    {
        if (!extension_loaded('pdo_sqlite') && !extension_loaded('sqlite3')) {
            $this->markTestSkipped('SQLite extension not available.');
        }

        $driver = extension_loaded('pdo_sqlite') ? 'pdo_sqlite' : 'sqlite3';
        $connection = DriverManager::getConnection(['driver' => $driver, 'memory' => true]);
        Model::setConnection('accessor_test', $connection);
        $model = new class ('accessor_test') extends Model {
            public function connectionForTest(): Connection
            {
                return $this->db();
            }
        };

        $this->assertSame($connection, $model->connectionForTest());
    }

    public function testThrowsWhenEnvironmentConfigIsMissing(): void
    {
        $this->expectException(\RuntimeException::class);
        new Model('default');
    }
}
