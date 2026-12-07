<?php

declare(strict_types=1);

/**
 * Konfigurasi global aplikasi ComPOS Application-Tier PHP.
 */
class Config
{
    public static string $APP_NAME = 'ComPOS Application-Tier API (Kopi Kenangan)';
    public static string $APP_VERSION = '1.0.0';
    public static bool $DEBUG_MODE = true;

    public static string $DB_HOST = 'localhost';
    public static string $DB_PORT = '3306';
    public static string $DB_NAME = 'compos_db';
    public static string $DB_USER = 'root';
    public static string $DB_PASS = '';
    public static string $DB_CHARSET = 'utf8mb4';

    public static bool $WS_NOTIFY_ENABLED = false;
    public static string $WS_NOTIFY_URL = 'http://localhost:3000/notify';
    public static float $WS_NOTIFY_TIMEOUT = 1.0;

    public static int $DEFAULT_PAGE_LIMIT = 15;
    public static int $MAX_PAGE_LIMIT = 100;

    private static bool $initialized = false;

    /**
     * Memuat override konfigurasi dari environment variable bila tersedia.
     */
    public static function init(): void
    {
        if (self::$initialized) {
            return;
        }

        self::$initialized = true;

        $envHost = getenv('COMPOS_DB_HOST');
        if ($envHost !== false && $envHost !== '') {
            self::$DB_HOST = $envHost;
        }

        $envPort = getenv('COMPOS_DB_PORT');
        if ($envPort !== false && $envPort !== '') {
            self::$DB_PORT = $envPort;
        }

        $envName = getenv('COMPOS_DB_NAME');
        if ($envName !== false && $envName !== '') {
            self::$DB_NAME = $envName;
        }

        $envUser = getenv('COMPOS_DB_USER');
        if ($envUser !== false && $envUser !== '') {
            self::$DB_USER = $envUser;
        }

        $envPass = getenv('COMPOS_DB_PASS');
        if ($envPass !== false) {
            self::$DB_PASS = $envPass;
        }

        $envDebug = getenv('COMPOS_DEBUG_MODE');
        if ($envDebug !== false && $envDebug !== '') {
            self::$DEBUG_MODE = filter_var($envDebug, FILTER_VALIDATE_BOOLEAN);
        }

        $envWsEnabled = getenv('COMPOS_WS_NOTIFY_ENABLED');
        if ($envWsEnabled !== false && $envWsEnabled !== '') {
            self::$WS_NOTIFY_ENABLED = filter_var($envWsEnabled, FILTER_VALIDATE_BOOLEAN);
        }

        $envWsUrl = getenv('COMPOS_WS_NOTIFY_URL');
        if ($envWsUrl !== false && $envWsUrl !== '') {
            self::$WS_NOTIFY_URL = $envWsUrl;
        }
    }
}

Config::init();
