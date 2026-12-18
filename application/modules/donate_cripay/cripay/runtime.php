<?php

/**
 * The module inside a running FusionCMS: its connection to FusionCMS's database, its settings, this site's address and
 * its log. Included by the module's controllers.
 *
 * @license MIT
 */

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/bootstrap.php';

if (!function_exists('cripay_fusioncms')) {
    /**
     * The module's settings and tables, and this installation's site.
     *
     * The connection uses FusionCMS's "cms" database settings (application/config/Database.php, written by its
     * installer), the database that holds account_data, so adding points is one transaction on one connection.
     *
     * @return array{settings: array, saved: array, store: \Cripay\FusionCMS\Store, site: string}
     */
    function cripay_fusioncms(): array
    {
        static $cripay = null;
        if ($cripay !== null) {
            return $cripay;
        }
        if (!extension_loaded('pdo_mysql')) {
            throw new RuntimeException("PHP's pdo_mysql extension is missing; Cripay needs it (most PHP builds include it).");
        }
        $config = (new \App\Config\Database())->cms;
        $host = (string) ($config['hostname'] ?? 'localhost');
        $dsn = 'mysql:';
        if ($host !== '' && $host[0] === '/') {
            $dsn .= 'unix_socket=' . $host;
        } else {
            $dsn .= 'host=' . $host;
            if (!empty($config['port'])) {
                $dsn .= ';port=' . (int) $config['port'];
            }
        }
        $dsn .= ';dbname=' . (string) ($config['database'] ?? '') . ';charset=utf8mb4';
        $db = new PDO($dsn, (string) ($config['username'] ?? ''), (string) ($config['password'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

        $store = new \Cripay\FusionCMS\Store($db);
        if (!$store->installed()) {
            $store->install();
        }
        $saved = $store->settings();
        $cripay = [
            'settings' => \Cripay\FusionCMS\Config::read(static function (string $field) use ($saved) {
                return $saved[$field] ?? null;
            }),
            'saved' => $saved,
            'store' => $store,
            'site' => \Cripay\FusionCMS\Config::site(base_url()),
        ];

        return $cripay;
    }

    /** Reloads the settings after the admin page saved them. */
    function cripay_fusioncms_reload(array $cripay): array
    {
        $saved = $cripay['store']->settings();
        $cripay['saved'] = $saved;
        $cripay['settings'] = \Cripay\FusionCMS\Config::read(static function (string $field) use ($saved) {
            return $saved[$field] ?? null;
        });

        return $cripay;
    }

    /** Writes a line to FusionCMS's log (writable/logs/), as an error so the default log threshold keeps it. */
    function cripay_fusioncms_log(string $line): void
    {
        log_message('error', str_replace(["\r", "\n"], ' ', $line));
    }

    /** The name of the balance a package adds to, for people. */
    function cripay_fusioncms_points(string $balance): string
    {
        return $balance === 'vp' ? 'vote points' : 'donation points';
    }
}
