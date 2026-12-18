<?php

use MX\MX_Controller;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Cripay's signed webhook, /donate_cripay/callback (FusionCMS leaves every address with "callback" in it out of its
 * form-token check, as for vote callbacks). The answer is plain text with the status Webhook::handle() decides.
 *
 * @license MIT
 */
class Callback extends MX_Controller
{
    public function index(): void
    {
        require_once APPPATH . 'modules/donate_cripay/cripay/runtime.php';

        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->answer(405, 'POST only.');
        }
        try {
            $cripay = cripay_fusioncms();
        } catch (\Throwable $e) {
            cripay_fusioncms_log('Cripay: the webhook could not reach the module\'s tables, Cripay retries it: ' . $e->getMessage());
            $this->answer(500, 'error');
        }
        try {
            $logger = $this->dblogger;
        } catch (\Throwable $e) {
            $logger = null;
        }
        [$status, $body] = \Cripay\FusionCMS\Webhook::handle(
            (string) file_get_contents('php://input'),
            $_SERVER,
            $cripay['settings'],
            $cripay['store'],
            $cripay['site'],
            time(),
            'cripay_fusioncms_log',
            static function (array $order) use ($logger): void {
                // FusionCMS's own log (admin panel → Logs), as its PayPal donations write it.
                if ($logger) {
                    $logger->createLog('user', 'donate', $order['amount'] . ' ' . $order['currency'], [$order['balance'] => $order['points'], 'order' => $order['id']], Dblogger::STATUS_SUCCEED, $order['account_id']);
                }
            }
        );
        $this->answer($status, $body);
    }

    private function answer(int $status, string $body): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');
        echo $body;
        exit;
    }
}
