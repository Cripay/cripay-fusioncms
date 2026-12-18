<?php

use MX\MX_Controller;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Admin panel → Store → Cripay, /donate_cripay/admin: the module's settings, the webhook address to paste in the
 * Cripay console, whether the module is ready, and the latest orders with their payment and notes.
 *
 * @license MIT
 */
class Admin extends MX_Controller
{
    private const FIELDS = [
        ['api_key', 'API key', 'Your secret key from the Cripay console → Developers: cpr_test_… while you test, cpr_live_… to take real payments. Leave empty to keep the saved one.', 'password'],
        ['webhook_secret', 'Webhook secret', 'The signing secret (whsec_…) of the webhook endpoint you add in the Cripay console → Developers → Webhooks, with the webhook URL above. Leave empty to keep the saved one.', 'password'],
        ['currency', 'Currency', 'The currency of the package prices, as a three-letter code: USD, EUR, BRL…', 'text'],
        ['packages', 'Packages', 'One package per line, as "price = points". For example "5.00 = 500" sells 500 points for 5.00.', 'textarea'],
        ['accepted_assets', 'Accepted coins', 'Optional, comma-separated, for example "USDT, USDC". Empty accepts every coin your Cripay account accepts.', 'text'],
        ['accepted_chains', 'Accepted networks', 'Optional, comma-separated network ids, for example "tron, polygon". Empty accepts every network your Cripay account accepts.', 'text'],
        ['payment_window', 'Payment window (minutes)', 'How long the player has to send the payment, from 5 to 2880.', 'number'],
        ['api_url', 'API URL', 'Leave empty. Only for testing against another Cripay API.', 'text'],
    ];

    public function __construct()
    {
        parent::__construct();

        $this->load->library('administrator');

        requirePermission('viewAdmin');

        require_once APPPATH . 'modules/donate_cripay/cripay/runtime.php';
    }

    public function index(): void
    {
        $error = '';
        $saved = '';
        $problems = [];
        try {
            $cripay = cripay_fusioncms();
        } catch (\Throwable $e) {
            $cripay = null;
            $error = 'The module could not reach its tables: ' . $e->getMessage();
        }

        $data = [];
        if ($cripay) {
            if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $this->input->post('cripay_save') !== null) {
                $cripay['store']->saveSettings(\Cripay\FusionCMS\Config::fromForm($this->posted(), $cripay['saved']));
                $cripay = cripay_fusioncms_reload($cripay);
                $saved = 'Settings saved.';
            }
            $settings = $cripay['settings'];
            if (!$settings['enabled']) {
                $problems[] = 'The module is off.';
            }
            if ($settings['mode'] === '') {
                $problems[] = 'The API key is missing or is not a Cripay secret key (cpr_test_… or cpr_live_…).';
            }
            if (!\Cripay\FusionCMS\Core\Api::isWebhookSecret($settings['secret'])) {
                $problems[] = 'The webhook secret is missing or is not one (whsec_…).';
            }
            if (!$settings['packages']) {
                $problems[] = 'There are no packages.';
            }
            foreach ($settings['invalid'] as $line) {
                $problems[] = 'This package line is not "price = points" and is left out: ' . $line;
            }
            $value = static function (string $field) use ($cripay): string {
                return (string) ($cripay['saved'][$field] ?? \Cripay\FusionCMS\Config::DEFAULTS[$field]);
            };
            $fields = [];
            foreach (self::FIELDS as [$name, $label, $help, $type]) {
                $fields[] = [
                    'name' => $name,
                    'label' => $label,
                    'help' => $help,
                    'type' => $type,
                    // Secrets are never printed back.
                    'value' => $type === 'password' ? '' : $value($name),
                    'placeholder' => $type === 'password' && $value($name) !== '' ? 'Saved. Leave empty to keep it.' : '',
                ];
            }
            $orders = [];
            foreach ($cripay['store']->orders(100) as $order) {
                $order['points_text'] = number_format($order['points']) . ' ' . $order['balance'];
                $order['updated'] = gmdate('Y-m-d H:i', $order['updated_at']) . ' UTC';
                $orders[] = $order;
            }
            $data += [
                'webhook_url' => base_url('donate_cripay/callback'),
                'player_url' => base_url('donate_cripay'),
                'mode' => $settings['mode'] !== '' ? $settings['mode'] : 'none',
                'site' => $cripay['site'],
                'problems' => $problems,
                'enabled' => $settings['enabled'],
                'points' => $settings['points'],
                'fields' => $fields,
                'orders' => $orders,
                'action' => base_url('donate_cripay/admin'),
                'csrf_name' => $this->security->get_csrf_token_name(),
                'csrf_hash' => $this->security->get_csrf_hash(),
            ];
        }

        $data += ['error' => $error, 'saved' => $saved, 'cripay' => $cripay !== null];
        $this->administrator->setTitle('Cripay');
        $output = $this->template->loadPage('admin.tpl', $data);
        $content = $this->administrator->box('Cripay', $output);
        $this->administrator->view($content, 'modules/donate_cripay/css/cripay.css');
    }

    /** The settings form's fields, as strings. */
    private function posted(): array
    {
        $posted = [];
        foreach (array_merge(['enabled', 'points'], array_column(self::FIELDS, 0)) as $name) {
            $value = $this->input->post($name, false);
            $posted[$name] = is_string($value) ? $value : '';
        }

        return $posted;
    }
}
