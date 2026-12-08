<?php

declare(strict_types=1);

namespace Core;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

/**
 * uFramework - Simple and Minimal PHP framework
 *
 * @package uFramework
 * @author Jonathan Esquivel
 * @link https://github.com/jefr26/uFramework/
 * @license https://choosealicense.com/licenses/mpl-2.0/ Mozilla Public License 2.0
 */
class Model
{
    /** @var array<string, Connection> */
    private static array $connections = [];

    /**
     * configuration data
     * @var array<string, mixed>|null
     */
    private ?array $conf = null;

    /**
     * database object
     */
    public ?Connection $db = null;

    /**
     * Load configuration from environment and establish or reuse the database connection.
     *
     * @param string $database name of the connection to use ('default' => DB_*, '<name>' => DB_<NAME>_*)
     */
    public function __construct(string $database = 'default')
    {
        if (preg_match('/^[a-zA-Z0-9_-]+$/', $database) !== 1) {
            throw new \InvalidArgumentException('Invalid database configuration key.');
        }

        if (isset(self::$connections[$database])) {
            $this->db = self::$connections[$database];
            return;
        }

        $this->conf = $this->loadFromEnvironment($database);
        $this->connection($database);
    }

    /**
     * Inject a Connection instance (useful for testing or custom DI).
     */
    public static function setConnection(string $database, Connection $connection): void
    {
        self::$connections[$database] = $connection;
    }

    /**
     * Clear cached connections.
     */
    public static function clearConnections(): void
    {
        self::$connections = [];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadFromEnvironment(string $database): array
    {
        $prefix = $database === 'default'
            ? 'DB_'
            : 'DB_' . strtoupper(str_replace('-', '_', $database)) . '_';

        $driver = Env::get($prefix . 'DRIVER');
        if ($driver === null || $driver === '') {
            throw new \RuntimeException('Database configuration not found in environment.');
        }

        $config = [
            'type' => $driver,
            'server' => Env::get($prefix . 'HOST') ?? 'localhost',
            'port' => Env::getInt($prefix . 'PORT'),
            'dbname' => Env::get($prefix . 'NAME'),
            'user' => Env::get($prefix . 'USER') ?? '',
            'pass' => Env::get($prefix . 'PASS') ?? '',
            'charset' => Env::get($prefix . 'CHARSET') ?? 'utf8',
            'path' => Env::get($prefix . 'PATH'),
        ];

        if (Env::get($prefix . 'MEMORY') !== null) {
            $config['memory'] = Env::getBool($prefix . 'MEMORY');
        }

        return $config;
    }

    /**
     * Make and cache the connection.
     */
    private function connection(string $database): void
    {
        $conf = $this->conf ?? [];

        /** @var array<string, mixed> $connParams */
        $connParams = [
            'driver' => (string) ($conf['type'] ?? ''),
            'host' => (string) ($conf['server'] ?? 'localhost'),
            'user' => (string) ($conf['user'] ?? ''),
            'password' => (string) ($conf['pass'] ?? ''),
            'charset' => !empty($conf['charset']) ? (string) $conf['charset'] : 'utf8',
        ];

        if (!empty($conf['dbname'])) {
            $connParams['dbname'] = (string) $conf['dbname'];
        }

        if (!empty($conf['port'])) {
            $connParams['port'] = (int) $conf['port'];
        }

        if (!empty($conf['path'])) {
            $connParams['path'] = (string) $conf['path'];
        }

        if (isset($conf['memory'])) {
            $connParams['memory'] = (bool) $conf['memory'];
        }

        $config = new Configuration();
        $connection = DriverManager::getConnection($connParams, $config);
        self::$connections[$database] = $connection;
        $this->db = $connection;
    }
}
