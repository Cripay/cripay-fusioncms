<?php

/**
 * The module's tables (one row per points order, one per credited payment, one per handled event, and the settings),
 * kept in FusionCMS's own database next to the two FusionCMS tables it writes: account_data (each account's donation
 * points `dp` and vote points `vp`) and monthly_income (the income the admin dashboard shows).
 *
 * Credits are what make a payment add points once. The row is keyed by the Cripay payment id and written in the same
 * transaction that marks the order paid and adds the points, so a redelivered or concurrent webhook for the same payment
 * finds the row (or waits for it) and adds nothing. FusionCMS creates its tables as InnoDB, so the whole step is one
 * transaction: either everything is written or nothing is.
 *
 * The SQL runs on MySQL/MariaDB (FusionCMS's database) and on SQLite (the unit tests).
 *
 * @license MIT
 */

namespace Cripay\FusionCMS;

final class Store
{
    /** @var \PDO */
    private $db;

    /** @var bool */
    private $sqlite;

    /** @param \PDO $db A connection to FusionCMS's database (its "cms" connection). */
    public function __construct(\PDO $db)
    {
        $this->db = $db;
        $this->sqlite = $db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite';
    }

    /** The CREATE TABLE statements, for MySQL/MariaDB or SQLite. */
    public function schema(): array
    {
        $id = $this->sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
        $tail = $this->sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4';

        return [
            "CREATE TABLE IF NOT EXISTS `cripay_orders` (
                `id` {$id},
                `account_id` INT NOT NULL,
                `username` VARCHAR(64) NOT NULL,
                `balance` VARCHAR(8) NOT NULL,
                `points` INT NOT NULL,
                `amount` VARCHAR(32) NOT NULL,
                `currency` VARCHAR(8) NOT NULL,
                `site` VARCHAR(255) NOT NULL,
                `status` VARCHAR(16) NOT NULL DEFAULT 'open',
                `payment_id` VARCHAR(64) NOT NULL DEFAULT '',
                `note` TEXT,
                `created_at` INT NOT NULL,
                `updated_at` INT NOT NULL
            ){$tail}",
            "CREATE TABLE IF NOT EXISTS `cripay_credits` (
                `payment_id` VARCHAR(64) NOT NULL PRIMARY KEY,
                `order_id` INT NOT NULL,
                `account_id` INT NOT NULL,
                `balance` VARCHAR(8) NOT NULL,
                `points` INT NOT NULL,
                `amount` VARCHAR(32) NOT NULL,
                `currency` VARCHAR(8) NOT NULL,
                `mode` VARCHAR(8) NOT NULL,
                `created_at` INT NOT NULL
            ){$tail}",
            "CREATE TABLE IF NOT EXISTS `cripay_events` (
                `event_id` VARCHAR(64) NOT NULL PRIMARY KEY,
                `type` VARCHAR(32) NOT NULL,
                `payment_id` VARCHAR(64) NOT NULL DEFAULT '',
                `order_id` INT NOT NULL DEFAULT 0,
                `decision` VARCHAR(32) NOT NULL,
                `created_at` INT NOT NULL
            ){$tail}",
            "CREATE TABLE IF NOT EXISTS `cripay_settings` (
                `name` VARCHAR(64) NOT NULL PRIMARY KEY,
                `value` TEXT
            ){$tail}",
        ];
    }

    /** Creates the tables when they are missing. */
    public function install(): void
    {
        foreach ($this->schema() as $sql) {
            $this->db->exec($sql);
        }
    }

    /** True when the module's tables exist. */
    public function installed(): bool
    {
        try {
            $this->run('SELECT 1 FROM `cripay_settings` WHERE 1 = 0', []);

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // --- Settings -----------------------------------------------------------------------------------------------

    /** The saved settings, name => value. */
    public function settings(): array
    {
        $values = [];
        foreach ($this->run('SELECT `name`, `value` FROM `cripay_settings`', [])->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $values[(string) $row['name']] = (string) $row['value'];
        }

        return $values;
    }

    /** Saves settings (name => value), in one transaction. */
    public function saveSettings(array $values): void
    {
        $this->db->beginTransaction();
        try {
            foreach ($values as $name => $value) {
                $exists = $this->run('SELECT 1 FROM `cripay_settings` WHERE `name` = ?', [(string) $name])->fetchColumn();
                if ($exists) {
                    $this->run('UPDATE `cripay_settings` SET `value` = ? WHERE `name` = ?', [(string) $value, (string) $name]);
                } else {
                    $this->run('INSERT INTO `cripay_settings` (`name`, `value`) VALUES (?, ?)', [(string) $name, (string) $value]);
                }
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // --- FusionCMS's tables -------------------------------------------------------------------------------------

    /**
     * An account's row in account_data (FusionCMS writes it at the account's first sign-in), or null: `id`, `dp` and
     * `vp`.
     */
    public function account(int $accountId): ?array
    {
        $row = $this->run('SELECT `id`, `dp`, `vp` FROM `account_data` WHERE `id` = ?', [$accountId])->fetch(\PDO::FETCH_ASSOC);

        return $row ? ['id' => (int) $row['id'], 'dp' => (int) $row['dp'], 'vp' => (int) $row['vp']] : null;
    }

    // --- Orders -------------------------------------------------------------------------------------------------

    /**
     * The order to pay a package with: the account's unpaid order for the same package, opened within the payment
     * window, or a new one. Reusing it lets Cripay hand back the payment already open for it, so pressing the button
     * twice never opens two payments.
     *
     * @param array  $account `account_id` and `username`.
     * @param array  $package `amount` (decimal string), `points` (int) and `currency`.
     * @param string $balance The balance the points go to: "dp" or "vp".
     */
    public function orderFor(array $account, array $package, string $balance, string $site, int $windowMinutes, int $now): array
    {
        self::balanceColumn($balance);
        $rows = $this->run(
            "SELECT * FROM `cripay_orders` WHERE `account_id` = ? AND `balance` = ? AND `points` = ? AND `amount` = ? AND `currency` = ? AND `site` = ? AND `status` IN ('open', 'pending') AND `created_at` >= ? ORDER BY `id` DESC LIMIT 1",
            [$account['account_id'], $balance, $package['points'], $package['amount'], $package['currency'], $site, $now - $windowMinutes * 60]
        )->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows) {
            return self::row($rows[0]);
        }
        $this->run(
            "INSERT INTO `cripay_orders` (`account_id`, `username`, `balance`, `points`, `amount`, `currency`, `site`, `status`, `payment_id`, `note`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, ?, ?, ?, 'open', '', '', ?, ?)",
            [$account['account_id'], substr((string) $account['username'], 0, 64), $balance, $package['points'], $package['amount'], $package['currency'], $site, $now, $now]
        );

        return $this->order((int) $this->db->lastInsertId());
    }

    /** One order, or null. */
    public function order(int $id): ?array
    {
        $row = $this->run('SELECT * FROM `cripay_orders` WHERE `id` = ?', [$id])->fetch(\PDO::FETCH_ASSOC);

        return $row ? self::row($row) : null;
    }

    /** The latest orders, newest first, optionally of one account. */
    public function orders(int $limit, int $accountId = 0): array
    {
        $limit = max(1, min(500, $limit));
        $rows = $accountId > 0
            ? $this->run("SELECT * FROM `cripay_orders` WHERE `account_id` = ? ORDER BY `id` DESC LIMIT {$limit}", [$accountId])
            : $this->run("SELECT * FROM `cripay_orders` ORDER BY `id` DESC LIMIT {$limit}", []);

        return array_map([self::class, 'row'], $rows->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** The credit of a payment, or null when it added no points. */
    public function credit(string $paymentId): ?array
    {
        $row = $this->run('SELECT * FROM `cripay_credits` WHERE `payment_id` = ?', [$paymentId])->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** True when this event id was handled before. */
    public function seen(string $eventId): bool
    {
        return (bool) $this->run('SELECT 1 FROM `cripay_events` WHERE `event_id` = ?', [$eventId])->fetchColumn();
    }

    /** Remembers a handled event; a second delivery of it changes nothing. */
    public function remember(array $event, int $orderId, string $decision, int $now): void
    {
        $this->insertOnce(
            'INSERT INTO `cripay_events` (`event_id`, `type`, `payment_id`, `order_id`, `decision`, `created_at`) VALUES (?, ?, ?, ?, ?, ?)',
            [substr($event['event_id'], 0, 64), substr($event['type'], 0, 32), substr($event['payment_id'], 0, 64), $orderId, substr($decision, 0, 32), $now]
        );
    }

    /** Links the payment opened for an order to it. */
    public function opened(int $orderId, string $paymentId, int $now): void
    {
        $this->run(
            "UPDATE `cripay_orders` SET `payment_id` = ?, `updated_at` = ? WHERE `id` = ? AND `status` IN ('open', 'pending')",
            [$paymentId, $now, $orderId]
        );
    }

    /**
     * Sets an unpaid order's status (pending or failed) and its note. A paid order never changes back.
     *
     * @param string|null $status Null to change only the note.
     */
    public function mark(int $orderId, ?string $status, string $paymentId, string $note, int $now): void
    {
        if ($status === null) {
            $this->run('UPDATE `cripay_orders` SET `note` = ?, `updated_at` = ? WHERE `id` = ?', [$note, $now, $orderId]);

            return;
        }
        $this->run(
            "UPDATE `cripay_orders` SET `status` = ?, `payment_id` = ?, `note` = ?, `updated_at` = ? WHERE `id` = ? AND `status` <> 'paid'",
            [$status, $paymentId, $note, $now, $orderId]
        );
    }

    /**
     * Adds an order's points to its account for a payment, once. In one transaction it writes the payment's credit,
     * marks the order paid, adds the points to account_data and, for a live payment, adds the price to the month's
     * income on the admin dashboard.
     *
     * @return string `credited`, `duplicate` (this payment already added its points) or `already_paid` (the order was
     *                paid by another payment; nothing was added).
     */
    public function addCredits(array $order, array $payment, string $mode, string $note, int $now): string
    {
        $paymentId = (string) $payment['id'];
        $points = (int) $order['points'];
        $column = self::balanceColumn((string) $order['balance']);
        if ($points < 1) {
            throw new \InvalidArgumentException('An order without points: ' . $order['id']);
        }
        $this->db->beginTransaction();
        try {
            $inserted = $this->insertOnce(
                'INSERT INTO `cripay_credits` (`payment_id`, `order_id`, `account_id`, `balance`, `points`, `amount`, `currency`, `mode`, `created_at`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$paymentId, $order['id'], $order['account_id'], $column, $points, (string) ($payment['amount'] ?? ''), (string) ($payment['currency'] ?? ''), $mode, $now]
            );
            if (!$inserted) {
                $this->db->rollBack();

                return 'duplicate';
            }
            $paid = $this->run(
                "UPDATE `cripay_orders` SET `status` = 'paid', `payment_id` = ?, `note` = ?, `updated_at` = ? WHERE `id` = ? AND `status` <> 'paid'",
                [$paymentId, $note, $now, $order['id']]
            )->rowCount();
            if ($paid !== 1) {
                $this->db->rollBack();

                return 'already_paid';
            }
            $added = $this->run(
                "UPDATE `account_data` SET `{$column}` = COALESCE(`{$column}`, 0) + ? WHERE `id` = ?",
                [$points, $order['account_id']]
            )->rowCount();
            if ($added !== 1) {
                throw new \RuntimeException(sprintf('account %d has no row in account_data', $order['account_id']));
            }
            if ($mode === 'live') {
                // The dashboard's monthly income, as FusionCMS's own donations add to it: whole units of the price.
                $income = (int) floor((float) $order['amount']);
                $upsert = $this->sqlite
                    ? 'INSERT INTO `monthly_income` (`month`, `amount`) VALUES (?, ?) ON CONFLICT(`month`) DO UPDATE SET `amount` = COALESCE(`amount`, 0) + ?'
                    : 'INSERT INTO `monthly_income` (`month`, `amount`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `amount` = COALESCE(`amount`, 0) + ?';
                $this->run($upsert, [date('Y-m', $now), $income, $income]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return 'credited';
    }

    /** The account_data column of a balance: "dp" or "vp", nothing else. */
    public static function balanceColumn(string $balance): string
    {
        if (!in_array($balance, Config::POINTS, true)) {
            throw new \InvalidArgumentException('Not a points balance: ' . $balance);
        }

        return $balance;
    }

    /** Runs a statement; any database error is thrown, whatever error mode the connection uses. */
    private function run(string $sql, array $params): \PDOStatement
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false) {
            throw new \RuntimeException('Database error: ' . implode(' ', (array) $this->db->errorInfo()));
        }
        if ($statement->execute($params) === false) {
            $error = $statement->errorInfo();
            throw new \PDOException('Database error: ' . implode(' ', (array) $error), 0);
        }

        return $statement;
    }

    /** Runs an INSERT; false when the row's key already exists. */
    private function insertOnce(string $sql, array $params): bool
    {
        try {
            $statement = $this->db->prepare($sql);
            if ($statement === false) {
                throw new \RuntimeException('Database error: ' . implode(' ', (array) $this->db->errorInfo()));
            }
            if ($statement->execute($params)) {
                return true;
            }
            $state = (string) ($statement->errorInfo()[0] ?? '');
        } catch (\PDOException $e) {
            $state = (string) ($e->errorInfo[0] ?? $e->getCode());
        }
        if ($state === '23000') {
            return false;
        }
        throw new \RuntimeException('Database error: SQLSTATE ' . $state);
    }

    /** An order row with typed numbers. */
    private static function row(array $row): array
    {
        foreach (['id', 'account_id', 'points', 'created_at', 'updated_at'] as $key) {
            $row[$key] = (int) $row[$key];
        }
        $row['note'] = (string) ($row['note'] ?? '');

        return $row;
    }
}
