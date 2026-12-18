<?php

use MX\MX_Controller;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * The player's page, /donate_cripay, listed on FusionCMS's Donate page with the other payment methods: the points
 * packages with a pay button each, the status of an order (/donate_cripay/order/<id>) and the account's latest orders.
 * Pressing a button opens the package's Cripay payment and sends the player to its checkout. Points are only added by
 * Cripay's signed webhook (controllers/Callback.php), never by this page.
 *
 * @license MIT
 */
class Donate_cripay extends MX_Controller
{
    private const ERRORS = [
        'package' => 'Choose one of the packages.',
        'rate_unavailable' => 'The exchange rate is not available right now. Try again in a few minutes.',
        'unsupported_currency' => 'This price cannot be paid in crypto. Contact the server team.',
        'unavailable' => 'Crypto payments are not available right now. Try again later.',
    ];

    private const STATUSES = [
        'open' => 'Waiting for your payment.',
        'pending' => 'A transfer arrived. The points are added when the full payment is confirmed.',
        'paid' => 'Paid. The points were added to your account.',
        'failed' => 'Not paid. You can buy the package again.',
    ];

    public function __construct()
    {
        parent::__construct();

        $this->user->userArea();

        require_once APPPATH . 'modules/donate_cripay/cripay/runtime.php';
    }

    public function index(): void
    {
        requirePermission('view');

        $error = '';
        $cripay = $this->cripay($error);
        if ($cripay && $cripay['settings']['ready'] && strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $package = $this->input->post('cripay_package');
            $result = \Cripay\FusionCMS\Purchase::start(
                $cripay['settings'],
                $cripay['store'],
                [
                    'account_id' => (int) $this->user->getId(),
                    'username' => (string) $this->user->getUsername(),
                    'email' => (string) $this->user->getEmail(),
                ],
                is_string($package) ? $package : '',
                [
                    'site' => $cripay['site'],
                    'return' => base_url('donate_cripay/order') . '/{order}',
                    'back' => base_url('donate_cripay'),
                ],
                time(),
                'cripay_fusioncms_log'
            );
            if ($result['ok']) {
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                header('Location: ' . $result['url'], true, 303);
                exit;
            }
            $error = self::ERRORS[$result['error']] ?? self::ERRORS['unavailable'];
        }

        $this->show($cripay, null, $error);
    }

    /** One order of the signed-in account, where Cripay's checkout sends the player back to. */
    public function order($id = ''): void
    {
        requirePermission('view');

        $error = '';
        $cripay = $this->cripay($error);
        $order = null;
        if ($cripay && is_string($id) && preg_match('/^[1-9]\d{0,9}$/D', $id) === 1) {
            $order = $cripay['store']->order((int) $id);
            if ($order && $order['account_id'] !== (int) $this->user->getId()) {
                $order = null;
            }
        }
        if ($cripay && !$order) {
            $error = 'This order was not found in your account.';
        }

        $this->show($cripay, $order, $error);
    }

    /** The module, or null (with a message for the player) when its tables cannot be reached. */
    private function cripay(string &$error): ?array
    {
        try {
            return cripay_fusioncms();
        } catch (\Throwable $e) {
            cripay_fusioncms_log('Cripay: the module could not reach its tables: ' . $e->getMessage());
            $error = self::ERRORS['unavailable'];

            return null;
        }
    }

    private function show(?array $cripay, ?array $order, string $error): void
    {
        $settings = $cripay ? $cripay['settings'] : null;
        $notice = '';
        if ($cripay && (!$settings['ready'] || !$settings['packages'])) {
            $notice = 'Crypto payments are not available right now.';
            if (hasPermission('viewAdmin')) {
                $notice .= ' Admin: turn the module on and enter the API key, the webhook secret and at least one package in the admin panel, Store → Cripay.';
            }
            $settings = null;
        }
        $accountId = (int) $this->user->getId();
        $balance = $settings ? $settings['points'] : 'dp';
        $account = $cripay ? $cripay['store']->account($accountId) : null;
        $packages = [];
        foreach ($settings ? $settings['packages'] : [] as $index => $package) {
            $packages[] = [
                'index' => $index,
                'points' => number_format($package['points']),
                'price' => $package['amount'] . ' ' . $package['currency'],
            ];
        }
        $row = static function (array $o): array {
            return [
                'id' => $o['id'],
                'points' => number_format($o['points']) . ' ' . cripay_fusioncms_points($o['balance']),
                'price' => $o['amount'] . ' ' . $o['currency'],
                'status' => $o['status'],
                'status_text' => self::STATUSES[$o['status']] ?? $o['status'],
                'url' => base_url('donate_cripay/order/' . $o['id']),
            ];
        };

        $data = [
            'error' => $error,
            'notice' => $notice,
            'ready' => $settings !== null,
            'packages' => $packages,
            'points_name' => cripay_fusioncms_points($balance),
            'balance' => number_format($account ? $account[$balance] : 0),
            'order' => $order ? $row($order) : null,
            'orders' => $cripay && $settings ? array_map($row, $cripay['store']->orders(5, $accountId)) : [],
            'action' => base_url('donate_cripay'),
            'csrf_name' => $this->security->get_csrf_token_name(),
            'csrf_hash' => $this->security->get_csrf_hash(),
        ];

        $this->template->setTitle('Pay with crypto');
        $content = $this->template->loadPage('cripay.tpl', $data);
        $page = $this->template->loadPage('page.tpl', [
            'module' => 'default',
            'headline' => breadcrumb([
                'ucp' => lang('ucp'),
                'donate' => 'Donate',
                'donate_cripay' => 'Pay with crypto',
            ]),
            'content' => $content,
        ]);
        $this->template->view($page, 'modules/donate_cripay/css/cripay.css');
    }
}
