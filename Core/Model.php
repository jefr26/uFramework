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
     * Configuration data loaded for the current model instance.
     *
     * @var array<string, mixed>|null
     */
    private ?array $conf = null;

    /**
     * Database connection used by this model; access it from subclasses through `db()`.
     *
     * Not public so callers outside the model cannot bypass its query methods.
     */
    protected ?Connection $db = null;

    /**
     * Load configuration from the environment and establish or reuse a named connection.
     *
     * @param string $database Connection name (`default` reads `DB_*`; other names read `DB_<NAME>_*`).
     * @throws \InvalidArgumentException If the connection name contains unsupported characters.
     * @throws \RuntimeException If the connection configuration is missing, MySQL TLS options are
     *                           unavailable, or production TLS is required for a remote MySQL host but
     *                           not configured.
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
     * Store a connection in the shared cache for the given connection name.
     *
     * Models constructed with that name will reuse this instance.
     *
     * @param string     $database   Connection cache key.
     * @param Connection $connection Connection instance to cache.
     */
    public static function setConnection(string $database, Connection $connection): void
    {
        self::$connections[$database] = $connection;
    }

    /**
     * Remove all connections from the shared cache.
     *
     * Existing model instances retain their own connection property.
     */
    public static function clearConnections(): void
    {
        self::$connections = [];
    }

    /**
     * Build the DBAL connection parameter array from environment variables.
     *
     * For `pdo_mysql`, TLS driver options are added and the production TLS requirement is enforced
     * against the configured host (`localhost` when `<PREFIX>HOST` is unset).
     *
     * @param string $database Named connection key used to select the environment prefix.
     * @return array<string, mixed>
     * @throws \RuntimeException If `<PREFIX>DRIVER` is missing, MySQL TLS options are unavailable, or
     *                           production TLS is required but not configured.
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
            'charset' => Env::get($prefix . 'CHARSET') ?? (
                in_array($driver, ['pdo_mysql', 'mysqli'], true) ? 'utf8mb4' : 'utf8'
            ),
            'path' => Env::get($prefix . 'PATH'),
        ];

        if (Env::get($prefix . 'MEMORY') !== null) {
            $config['memory'] = Env::getBool($prefix . 'MEMORY');
        }

        if ($driver === 'pdo_mysql') {
            $config['driverOptions'] = $this->mysqlTlsOptions($prefix, (string) $config['server']);
        }

        return $config;
    }

    /**
     * Build PDO MySQL TLS driver options for the selected environment prefix.
     *
     * Certificate verification is enabled by default when TLS options are configured. In production
     * (see `Env::isProduction()`), connections to a host other than `localhost`, `127.0.0.1`, or `::1`
     * require at least one `<PREFIX>SSL_*` file or cipher setting unless `<PREFIX>SSL_REQUIRED=false`.
     *
     * @param string $prefix Environment variable prefix for this database connection.
     * @param string $host   Configured database host, compared case-insensitively with loopback names.
     * @return array<int, string|bool> Driver option identifiers mapped to configured TLS values; empty
     *                                 when no TLS settings apply.
     * @throws \RuntimeException If requested TLS options are unavailable in the PHP runtime, or TLS is
     *                           required but not configured.
     */
    private function mysqlTlsOptions(string $prefix, string $host): array
    {
        $optionMap = [
            'CA' => 'ATTR_SSL_CA',
            'CERT' => 'ATTR_SSL_CERT',
            'KEY' => 'ATTR_SSL_KEY',
            'CIPHER' => 'ATTR_SSL_CIPHER',
        ];
        $options = [];
        $hasTlsSettings = false;
        foreach ($optionMap as $suffix => $constantName) {
            $value = Env::get($prefix . 'SSL_' . $suffix);
            $constant = 'Pdo\\Mysql::' . $constantName;
            if ($value !== null && $value !== '') {
                $hasTlsSettings = true;
                if (!defined($constant)) {
                    throw new \RuntimeException('Configured MySQL TLS options are unavailable in this PHP runtime.');
                }
                $options[(int) constant($constant)] = $value;
            }
        }

        if (
            !$hasTlsSettings
            && Env::isProduction()
            && !in_array(strtolower($host), ['', 'localhost', '127.0.0.1', '::1', '[::1]'], true)
            && Env::getBool($prefix . 'SSL_REQUIRED', true)
        ) {
            throw new \RuntimeException(
                'Production MySQL connections to remote hosts require TLS (' . $prefix . 'SSL_CA) or an explicit '
                . $prefix . 'SSL_REQUIRED=false.'
            );
        }

        $verifyServerCertificate = Env::get($prefix . 'SSL_VERIFY_SERVER_CERT');
        $verifyConstant = 'Pdo\\Mysql::ATTR_SSL_VERIFY_SERVER_CERT';
        if ($hasTlsSettings || $verifyServerCertificate !== null) {
            if (!defined($verifyConstant)) {
                throw new \RuntimeException('MySQL TLS certificate verification is unavailable in this PHP runtime.');
            }
            $options[(int) constant($verifyConstant)] = $verifyServerCertificate === null
                || Env::getBool($prefix . 'SSL_VERIFY_SERVER_CERT', true);
        }

        return $options;
    }

    /**
     * Create the DBAL connection from loaded configuration and cache it by name.
     *
     * @param string $database Connection cache key.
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

        if (isset($conf['driverOptions']) && is_array($conf['driverOptions'])) {
            $connParams['driverOptions'] = $conf['driverOptions'];
        }

        $config = new Configuration();
        $connection = DriverManager::getConnection($connParams, $config);
        self::$connections[$database] = $connection;
        $this->db = $connection;
    }

    /**
     * Return the initialized database connection for subclasses.
     *
     * @throws \RuntimeException If the connection has not been initialized.
     */
    protected function db(): Connection
    {
        if ($this->db === null) {
            throw new \RuntimeException('Database connection is not initialized.');
        }

        return $this->db;
    }
}
