<?php

/**
 * Cripay's signed webhook (/donate_cripay/callback).
 *
 * Answers 400 to an unsigned, forged or stale request; 503 while the module is off or has no key or secret; 500 when
 * the points could not be added (Cripay retries those); and otherwise 200 after carrying out what the shared core
 * decides. A confirmed payment adds its order's points to the account once: the points come from the order stored on
 * this site, never from the message.
 *
 * @license MIT
 */

namespace Cripay\FusionCMS;

use Cripay\FusionCMS\Core\Events;
use Cripay\FusionCMS\Core\Money;
use Cripay\FusionCMS\Core\Notes;
use Cripay\FusionCMS\Core\Signature;

final class Webhook
{
    /**
     * Handles one delivery.
     *
     * @param string        $raw      The request body as received.
     * @param array         $server   Request headers, as in $_SERVER.
     * @param array         $settings Config::read().
     * @param Store         $store    The module's and FusionCMS's tables.
     * @param string        $site     Config::site() of this installation.
     * @param callable|null $log      Receives a line for the server's log.
     * @param callable|null $credited Receives each order whose points were just added, after the commit.
     * @return array{0: int, 1: string} HTTP status and body of the answer.
     */
    public static function handle(string $raw, array $server, array $settings, Store $store, string $site, int $now, ?callable $log = null, ?callable $credited = null): array
    {
        $log = $log ?? static function (string $line): void {
        };
        if (!$settings['ready']) {
            return [503, 'The Cripay module is off, or has no API key or webhook secret yet.'];
        }
        if (!Signature::verify($raw, Signature::header($server, 'X-CryptoPay-Signature'), Signature::header($server, 'X-CryptoPay-Timestamp'), $settings['secret'], $now)) {
            return [400, 'The signature does not match the webhook secret, or the timestamp is more than five minutes off.'];
        }
        $event = json_decode($raw, true);
        if (!is_array($event) || empty($event['type'])) {
            return [400, 'The body is not an event.'];
        }
        try {
            return self::apply($event, $settings, $store, $site, $now, $log, $credited);
        } catch (\Throwable $e) {
            $ref = Events::references($event);
            $log(sprintf('Cripay: event %s (%s) of payment %s could not be applied, Cripay retries it: %s', $ref['event_id'], $ref['type'], $ref['payment_id'], $e->getMessage()));

            return [500, 'error'];
        }
    }

    /** Carries out what a verified event does to its order. */
    private static function apply(array $event, array $settings, Store $store, string $site, int $now, callable $log, ?callable $credited): array
    {
        $ref = Events::references($event);
        $orderId = $ref['panel'] === Config::PANEL && preg_match('/^[1-9]\d{0,9}$/D', $ref['invoice_id']) === 1 ? (int) $ref['invoice_id'] : 0;
        $order = $orderId ? $store->order($orderId) : null;
        $payment = (array) $ref['payment'];
        $paymentId = $ref['payment_id'];
        $record = '';
        if ($paymentId !== '' && $store->credit($paymentId)) {
            $record = 'paid';
        } elseif ($order && $order['payment_id'] === $paymentId && in_array($order['status'], ['pending', 'failed'], true)) {
            $record = $order['status'];
        }
        $decision = Events::decide($event, [
            'panel' => Config::PANEL,
            // The site the order was opened on: an order of another installation never has this id here with this
            // account.
            'site' => $order ? $order['site'] : $site,
            'mode' => $settings['mode'],
            'invoice' => $order ? [
                'client_id' => (string) $order['account_id'],
                'currency' => $order['currency'],
                'paid' => $order['status'] === 'paid',
            ] : null,
            'record' => $record,
            'seen' => $ref['event_id'] !== '' && $store->seen($ref['event_id']),
        ]);
        $action = $decision['action'];
        $reason = $decision['reason'];
        $note = $action === 'ignore' ? '' : Notes::text($reason, $payment);
        if ($action === 'pay' && Money::compare($payment['amount'] ?? null, $order['amount']) === -1) {
            $action = 'note';
            $reason = 'amount_mismatch';
            $note = sprintf('Cripay payment %s was confirmed for %s %s, less than the order\'s %s %s. No points were added; check the payment in your Cripay console.', $paymentId, (string) $payment['amount'], (string) $payment['currency'], $order['amount'], $order['currency']);
        }

        switch ($action) {
            case 'pay':
                $note .= sprintf(' %d %s added to account %s.', $order['points'], $order['balance'] === 'vp' ? 'vote points' : 'donation points', $order['username']);
                $added = $store->addCredits($order, $payment, $settings['mode'], $note, $now);
                if ($added === 'already_paid') {
                    $reason = 'second_payment';
                    $note = Notes::text('second_payment', $payment);
                    $store->mark($order['id'], null, $paymentId, $note, $now);
                    $log('Cripay: ' . $note . ' Order ' . $order['id'] . '.');
                } elseif ($added === 'duplicate') {
                    $reason = 'already_paid';
                } elseif ($credited) {
                    try {
                        $credited($store->order($order['id']));
                    } catch (\Throwable $e) {
                        $log('Cripay: order ' . $order['id'] . ' was paid; a follow-up after it failed: ' . $e->getMessage());
                    }
                }
                break;
            case 'pending':
                $store->mark($order['id'], 'pending', $paymentId, $note, $now);
                break;
            case 'fail':
                $store->mark($order['id'], 'failed', $paymentId, $note, $now);
                break;
            case 'note':
                $store->mark($order['id'], null, $paymentId, $note, $now);
                $log('Cripay: ' . $note . ' Order ' . $order['id'] . '.');
                break;
        }
        if ($ref['event_id'] !== '') {
            $store->remember($ref, $order ? $order['id'] : 0, $reason, $now);
        }

        return [200, 'ok'];
    }
}
