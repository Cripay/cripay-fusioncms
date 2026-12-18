<?php

/**
 * The module's settings (FusionCMS admin panel → Store → Cripay, /donate_cripay/admin), read and checked.
 *
 * @license MIT
 */

namespace Cripay\FusionCMS;

use Cripay\FusionCMS\Core\Api;
use Cripay\FusionCMS\Core\Checkout;
use Cripay\FusionCMS\Core\Money;

final class Config
{
    public const PANEL = 'fusioncms';
    public const VERSION = '1.0.0';

    /** The most points one package may add (account_data.dp and vp are signed INT columns). */
    public const MAX_POINTS = 10000000;

    /** The FusionCMS balances a package may add to: donation points or vote points. */
    public const POINTS = ['dp', 'vp'];

    /** The settings the admin page saves, with their defaults. */
    public const DEFAULTS = [
        'enabled' => '0',
        'api_key' => '',
        'webhook_secret' => '',
        'currency' => 'USD',
        'points' => 'dp',
        'packages' => "5.00 = 500\n10.00 = 1100\n25.00 = 3000",
        'accepted_assets' => '',
        'accepted_chains' => '',
        'payment_window' => '60',
        'api_url' => '',
    ];

    /**
     * Reads the settings.
     *
     * @param callable $setting Returns a setting's saved value by its name, or null when it was never saved.
     * @return array{enabled: bool, key: string, secret: string, mode: string, currency: string, points: string,
     *               packages: array, invalid: array, assets: array, chains: array, window: int, api_url: string,
     *               ready: bool}
     */
    public static function read(callable $setting): array
    {
        $text = static function (string $field) use ($setting): string {
            $value = $setting($field);
            if ($value === null) {
                $value = self::DEFAULTS[$field];
            }

            return is_scalar($value) ? trim((string) $value) : '';
        };
        $key = $text('api_key');
        $secret = $text('webhook_secret');
        $currency = strtoupper($text('currency'));
        $currency = preg_match('/^[A-Z]{3}$/D', $currency) === 1 ? $currency : 'USD';
        [$packages, $invalid] = self::packages($text('packages'), $currency);
        $points = strtolower($text('points'));
        $points = in_array($points, self::POINTS, true) ? $points : 'dp';
        $enabled = $text('enabled') === '1';
        $mode = Api::keyMode($key);

        return [
            'enabled' => $enabled,
            'key' => $key,
            'secret' => $secret,
            'mode' => $mode,
            'currency' => $currency,
            'points' => $points,
            'packages' => $packages,
            'invalid' => $invalid,
            'assets' => Checkout::listSetting($text('accepted_assets'), true),
            'chains' => Checkout::listSetting($text('accepted_chains'), false),
            'window' => Checkout::window($text('payment_window')),
            'api_url' => $text('api_url'),
            'ready' => $enabled && $mode !== '' && Api::isWebhookSecret($secret),
        ];
    }

    /**
     * The points packages, one per line as "<price> = <points>", for example "5.00 = 500".
     *
     * @return array{0: array, 1: array} The packages (`amount`, `points`, `currency`), in the order written, and the
     *                                   lines that are not a package.
     */
    public static function packages(string $lines, string $currency): array
    {
        $packages = [];
        $invalid = [];
        foreach (preg_split('/\R/', $lines) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (preg_match('/^(\d{1,9}(?:\.\d{1,2})?)\s*=\s*(\d{1,9})$/D', $line, $m) !== 1) {
                $invalid[] = $line;
                continue;
            }
            $amount = Money::normalize($m[1]);
            $count = (int) $m[2];
            if ($amount === null || Money::compare($amount, '0') !== 1 || $count < 1 || $count > self::MAX_POINTS) {
                $invalid[] = $line;
                continue;
            }
            $packages[] = ['amount' => number_format((float) $amount, 2, '.', ''), 'points' => $count, 'currency' => $currency];
        }

        return [$packages, $invalid];
    }

    /**
     * The values a submitted settings form saves: the known fields only, trimmed. An empty API key or webhook secret
     * keeps the saved one, so the form never has to show a secret.
     *
     * @param array $posted The form fields ($_POST).
     * @param array $saved  The values saved before (name => value).
     */
    public static function fromForm(array $posted, array $saved): array
    {
        $values = [];
        foreach (array_keys(self::DEFAULTS) as $field) {
            $value = $posted[$field] ?? '';
            $value = is_string($value) ? trim(str_replace("\r\n", "\n", $value)) : '';
            if (in_array($field, ['api_key', 'webhook_secret'], true) && $value === '') {
                $value = (string) ($saved[$field] ?? '');
            }
            if ($field === 'enabled') {
                $value = $value === '1' ? '1' : '0';
            }
            if ($field === 'points') {
                $value = in_array($value, self::POINTS, true) ? $value : 'dp';
            }
            $values[$field] = substr($value, 0, 4000);
        }

        return $values;
    }

    /**
     * This installation, as written in the payments it opens: the host (with its port) and path of FusionCMS's
     * base_url(), for example "example.com/cms".
     *
     * @param string $baseUrl FusionCMS's base_url(), for example "https://example.com/cms/".
     */
    public static function site(string $baseUrl): string
    {
        $address = strtolower(trim($baseUrl));
        $address = (string) preg_replace('#^https?://#', '', $address);
        $address = rtrim($address, '/');

        return $address === '' ? 'fusioncms' : $address;
    }

    /** The API client for the settings' key. */
    public static function api(array $settings): Api
    {
        return new Api($settings['key'], $settings['api_url'], 'Cripay-FusionCMS/' . self::VERSION . ' PHP/' . PHP_VERSION);
    }
}
