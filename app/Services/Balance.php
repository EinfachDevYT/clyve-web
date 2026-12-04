<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\Security;
use RuntimeException;

/**
 * Prepaid balance for bot hosting. Customers top up by bank transfer (booked by staff),
 * renewals are booked by the customer and paid from the balance. No balance, no renewal.
 */
final class Balance
{
    public const KINDS = [
        'topup'      => 'Aufladung',
        'renewal'    => 'Abbuchung',
        'payout'     => 'Auszahlung',
        'correction' => 'Korrektur',
    ];

    public static function of(int $customerId): int
    {
        return (int)Db::value('SELECT COALESCE(SUM(amount_cents), 0) FROM balance_entries WHERE customer_id = ?', [$customerId]);
    }

    public static function entries(int $customerId, int $limit = 50): array
    {
        return Db::all(
            'SELECT b.*, COALESCE(s.name, CASE WHEN r.id IS NOT NULL THEN \'Projekt \' || r.public_id END) AS service_name, i.number AS invoice_number FROM balance_entries b
             LEFT JOIN services s ON s.id = b.service_id LEFT JOIN requests r ON r.id = b.request_id LEFT JOIN invoices i ON i.id = b.invoice_id
             WHERE b.customer_id = ? ORDER BY b.id DESC LIMIT ' . max(1, $limit),
            [$customerId]
        );
    }

    /** Payment reference for top-ups, so a transfer can be matched to the account. */
    public static function reference(int $customerId): string
    {
        return 'GUTHABEN K' . str_pad((string)$customerId, 5, '0', STR_PAD_LEFT);
    }

    /** Bank details for top-ups, taken from the operator details. */
    public static function bank(): array
    {
        $b = (array)config('business', []);
        return [
            'owner' => trim((string)($b['owner'] ?? '')) ?: (string)($b['name'] ?? ''),
            'iban'  => trim((string)($b['iban'] ?? '')),
            'bic'   => trim((string)($b['bic'] ?? '')),
            'bank'  => trim((string)($b['bank'] ?? '')),
        ];
    }

    /** Staff booking: top-up after a transfer arrived, payout of the remaining balance, or a correction. */
    public static function book(int $customerId, int $cents, string $kind, string $note, int $staffId): int
    {
        if (!in_array($kind, ['topup', 'payout', 'correction'], true) || $cents === 0) {
            throw new RuntimeException('Invalid booking');
        }
        if ($kind === 'topup') {
            $cents = abs($cents);
        }
        if ($kind === 'payout') {
            $cents = -abs($cents);
        }
        if ($cents < 0 && self::of($customerId) + $cents < 0) {
            throw new RuntimeException('Balance would be negative');
        }
        $id = Db::insert(
            'INSERT INTO balance_entries (customer_id, amount_cents, kind, note, created_by) VALUES (?, ?, ?, ?, ?)',
            [$customerId, $cents, $kind, $note, $staffId]
        );
        if ($kind === 'topup') {
            $c = Db::one('SELECT name, email FROM customers WHERE id = ?', [$customerId]);
            if ($c) {
                Mailer::send((string)$c['email'], 'Guthaben aufgeladen: +' . money($cents), Mailer::compose((string)$c['name'], [
                    'deine Überweisung ist da – wir haben dir ' . money($cents) . ' gutgeschrieben.',
                    'Dein Guthaben beträgt jetzt ' . money(self::of($customerId)) . '. Damit kannst du im Kundenpanel Angebote annehmen und deine Dienste verlängern.',
                ], 'Zum Guthaben', RequestService::siteUrl('/konto/guthaben')));
            }
        }
        return $id;
    }

    /** Receipt for a term paid from the balance (issued and marked as paid). */
    private static function receipt(array $s, array $customer, int $entryId, string $what, string $until, int $months): ?string
    {
        try {
            $title = $s['name'] . ' – ' . $what;
            $invoiceId = InvoiceService::createDraft((int)$customer['id'], $title, null, $s['request_id'] ? (int)$s['request_id'] : null);
            InvoiceService::addItem($invoiceId, mb_substr($s['name'] . ' – Hosting bis ' . date_de($until), 0, 300), 1, Hosting::termLabel($months), (int)$s['price_cents']);
            InvoiceService::updateDraft($invoiceId, $title, '', 'Bezahlt aus Guthaben.');
            $number = InvoiceService::issue($invoiceId);
            InvoiceService::markPaid($invoiceId);
            Db::exec('UPDATE balance_entries SET invoice_id = ? WHERE id = ?', [$invoiceId, $entryId]);
            return $number;
        } catch (\Throwable $e) {
            error_log('[balance] receipt for entry #' . $entryId . ' failed: ' . $e->getMessage());
            Notifier::event('Beleg für Hosting-Laufzeit fehlt', $s['name'], ['Kunde' => $customer['name'], 'Fehler' => $e->getMessage()], 'Hosting');
            return null;
        }
    }

    /* ---------- projects ---------- */

    /** Why an offer can't be accepted (paid from the balance) right now, or null if it can. */
    public static function projectBlocker(array $request, array $offer): ?string
    {
        if ((int)$offer['amount_cents'] <= 0) {
            return null;
        }
        if (!$request['customer_id']) {
            return 'Bezahlt wird mit Guthaben aus deinem Kundenkonto. Erstelle ein Konto mit derselben E-Mail-Adresse (oder melde dich an), lade Guthaben auf und nimm das Angebot dann dort an.';
        }
        $customer = Db::one('SELECT * FROM customers WHERE id = ?', [$request['customer_id']]);
        if (!$customer) {
            return 'Kundenkonto nicht gefunden.';
        }
        if (InvoiceService::mode() !== 'hobby' && !CustomerProfile::complete($customer)) {
            return 'Bitte vervollständige zuerst deine Rechnungsadresse unter Einstellungen → Profil.';
        }
        $missing = InvoiceService::grossCents((int)$offer['amount_cents']) - self::of((int)$customer['id']);
        return $missing > 0 ? 'Dein Guthaben reicht nicht. Lade mindestens ' . money($missing) . ' auf, dann kannst du das Angebot annehmen.' : null;
    }

    /** Books the project price from the balance. Call inside the acceptance transaction. */
    public static function debitProject(array $request, array $offer): int
    {
        $price = InvoiceService::grossCents((int)$offer['amount_cents']);
        if (self::of((int)$request['customer_id']) < $price) {
            throw new \DomainException('Dein Guthaben reicht nicht.');
        }
        return Db::insert(
            "INSERT INTO balance_entries (customer_id, amount_cents, kind, request_id, note) VALUES (?, ?, 'renewal', ?, ?)",
            [$request['customer_id'], -$price, $request['id'], 'Angebot angenommen']
        );
    }

    /** Receipt for an accepted project, issued and marked as paid from the balance. */
    public static function projectReceipt(array $request, array $offer, int $entryId): ?string
    {
        try {
            $id = InvoiceService::draftFromOffer($request, $offer, null);
            $inv = InvoiceService::find($id);
            InvoiceService::updateDraft($id, (string)$inv['title'], '', 'Bezahlt aus Guthaben.');
            $number = InvoiceService::issue($id);
            InvoiceService::markPaid($id);
            Db::exec('UPDATE balance_entries SET invoice_id = ? WHERE id = ?', [$id, $entryId]);
            return $number;
        } catch (\Throwable $e) {
            error_log('[balance] receipt for project entry #' . $entryId . ' failed: ' . $e->getMessage());
            Notifier::event('Beleg für Projekt fehlt', (string)$request['public_id'], ['Fehler' => $e->getMessage()], 'Anfragen');
            return null;
        }
    }

    /** Why the first term of a new paid service can't be taken from the balance, or null if it can. */
    public static function firstTermBlocker(int $priceNet, array $customer): ?string
    {
        if (InvoiceService::mode() !== 'hobby' && !CustomerProfile::complete($customer)) {
            return 'Die Rechnungsadresse des Kunden ist unvollständig.';
        }
        $price = InvoiceService::grossCents($priceNet);
        $have = self::of((int)$customer['id']);
        return $have < $price ? 'Guthaben reicht nicht: ' . money($have) . ' vorhanden, ' . money($price) . ' nötig. Der Kunde muss erst aufladen.' : null;
    }

    /** First term of a new service, paid from the balance right when it is set up. */
    public static function chargeFirstTerm(array $s, array $customer): ?string
    {
        $price = self::renewalPrice($s);
        $entryId = Db::transaction(static function () use ($s, $customer, $price): int {
            if (self::of((int)$customer['id']) < $price) {
                throw new RuntimeException('Guthaben reicht nicht.');
            }
            return Db::insert(
                "INSERT INTO balance_entries (customer_id, amount_cents, kind, service_id, note) VALUES (?, ?, 'renewal', ?, ?)",
                [$customer['id'], -$price, $s['id'], 'Erste Laufzeit (' . Hosting::termLabel((int)$s['term_months']) . ')']
            );
        });
        Hosting::log((int)$s['id'], 'charged', money($price) . ' vom Guthaben abgebucht (erste Laufzeit).', 'system');
        return self::receipt($s, $customer, $entryId, 'Einrichtung', (string)$s['expires_on'], (int)$s['term_months']);
    }

    /** Price of one renewal term as the customer pays it. */
    public static function renewalPrice(array $s): int
    {
        return InvoiceService::grossCents((int)$s['price_cents']);
    }

    /** Why a service can't be renewed by the customer right now, or null if it can. */
    public static function renewBlocker(array $s, array $customer): ?string
    {
        if ($s['status'] === 'cancelled') {
            return 'Dieser Dienst ist gekündigt.';
        }
        if ($s['status'] === 'suspended' && $s['suspended_by'] !== 'auto') {
            return 'Dieser Dienst ist gesperrt. Bitte melde dich beim Support.';
        }
        if ((int)$s['term_months'] <= 0 || !$s['expires_on']) {
            return 'Dieser Dienst ist unbefristet und muss nicht verlängert werden.';
        }
        if ((int)$s['price_cents'] <= 0) {
            return 'Dieser Dienst ist kostenlos – für eine Verlängerung melde dich beim Support.';
        }
        if (Hosting::daysLeft($s) !== null && Hosting::daysLeft($s) > 62) {
            return 'Verlängern kannst du frühestens 2 Monate vor Ablauf.';
        }
        if (InvoiceService::mode() !== 'hobby' && !CustomerProfile::complete($customer)) {
            return 'Bitte vervollständige zuerst deine Rechnungsadresse unter Einstellungen → Profil.';
        }
        $missing = self::renewalPrice($s) - self::of((int)$customer['id']);
        if ($missing > 0) {
            return 'Dein Guthaben reicht nicht. Lade mindestens ' . money($missing) . ' auf, dann kannst du verlängern.';
        }
        return null;
    }

    /**
     * Customer renews one term from their balance: books the charge, extends the service,
     * issues a receipt/invoice marked as paid and sends a confirmation.
     * @return array{until: string, price: int, number: ?string, balance: int}
     */
    public static function renew(array $s, array $customer, bool $earlyStart): array
    {
        if ($reason = self::renewBlocker($s, $customer)) {
            throw new RuntimeException($reason);
        }
        $price = self::renewalPrice($s);
        $months = (int)$s['term_months'];

        [$entryId, $until] = Db::transaction(static function () use ($s, $customer, $price, $months, $earlyStart): array {
            if (self::of((int)$customer['id']) < $price) {
                throw new RuntimeException('Dein Guthaben reicht nicht.');
            }
            $entryId = Db::insert(
                "INSERT INTO balance_entries (customer_id, amount_cents, kind, service_id, note) VALUES (?, ?, 'renewal', ?, ?)",
                [$customer['id'], -$price, $s['id'], 'Verlängerung um ' . Hosting::termLabel($months)]
            );
            $until = Hosting::renew($s, $months, 'customer');
            Db::exec(
                'INSERT INTO renewal_consents (service_id, balance_entry_id, terms_id, early_start, ip_hash) VALUES (?, ?, ?, ?, ?)',
                [$s['id'], $entryId, Legal::enabled() ? Legal::current('terms')['id'] : null, $earlyStart ? 1 : 0, Security::hmac('ip|' . Security::clientIp())]
            );
            return [$entryId, $until];
        });

        $number = self::receipt($s, $customer, $entryId, 'Verlängerung', $until, $months);

        $balance = self::of((int)$customer['id']);
        Mailer::send((string)$customer['email'], $s['name'] . ' verlängert bis ' . date_de($until), Mailer::compose((string)$customer['name'], [
            '„' . $s['name'] . '“ ist jetzt verlängert bis ' . date_de($until) . '. Wir haben ' . money($price) . ' von deinem Guthaben abgebucht.',
            'Dein restliches Guthaben: ' . money($balance) . '.' . ($number ? ' Den Beleg ' . $number . ' findest du im Kundenpanel.' : ''),
        ], 'Zum Dienst', RequestService::siteUrl('/konto/dienste/' . $s['id'])));
        if (Settings::on('hosting_notify_discord')) {
            Notifier::event('Dienst verlängert (Guthaben)', $s['name'], ['Kunde' => $customer['name'], 'Bis' => date_de($until), 'Betrag' => money($price)], 'Hosting');
        }
        audit('customer:' . $customer['id'], 'service_renewed_balance', '#' . $s['id']);
        return ['until' => $until, 'price' => $price, 'number' => $number, 'balance' => $balance];
    }
}
