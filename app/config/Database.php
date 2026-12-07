<?php

declare(strict_types=1);

/**
 * Pengelola koneksi tunggal (Singleton) PDO MySQL untuk Data Source Layer.
 */
class Database
{
    private static ?Database $instance = null;
    private ?PDO $pdo = null;

    private function __construct()
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            Config::$DB_HOST,
            Config::$DB_PORT,
            Config::$DB_NAME,
            Config::$DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ];

        $this->pdo = new PDO($dsn, Config::$DB_USER, Config::$DB_PASS, $options);
        $this->pdo->exec("SET time_zone = '+07:00'");
    }

    /**
     * Mengembalikan instance singleton Database.
     */
    public static function getInstance(): Database
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Mengembalikan objek PDO aktif.
     */
    public function getConnection(): PDO
    {
        if ($this->pdo === null) {
            self::$instance = new self();
            return self::$instance->pdo;
        }

        return $this->pdo;
    }

    /**
     * Shorthand statis untuk mengambil objek PDO.
     */
    public static function connection(): PDO
    {
        return self::getInstance()->getConnection();
    }

    private function __clone()
    {
    }

    public function __wakeup(): void
    {
        throw new \RuntimeException('Unserialize pada Database singleton tidak diizinkan.');
    }
}
