<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use DateTimeImmutable;
use RuntimeException;

final class InvoiceService
{
    public const MODES = [
        'hobby'            => 'Hobby (Privatperson, Quittungen)',
        'kleinunternehmer' => 'Kleinunternehmer (§ 19 UStG)',
        'regular'          => 'Regelbesteuert (mit USt.)',
    ];

    /** hobby: private person, issues receipts without VAT. kleinunternehmer: invoices per § 19 UStG. regular: invoices with VAT. */
    public static function mode(): string
    {
        $mode = (string)config('business.mode', '');
        if (isset(self::MODES[$mode])) {
            return $mode;
        }
        if (!config('business.registered', false)) {
            return 'hobby';
        }
        return config('business.kleinunternehmer', true) ? 'kleinunternehmer' : 'regular';
    }

    public static function docLabel(?array $invoice = null): string
    {
        return ($invoice['mode'] ?? self::mode()) === 'hobby' ? 'Quittung' : 'Rechnung';
    }

    /** Offer and hosting prices are stored net; customers must see the final price (PAngV). */
    public static function grossCents(int $netCents): int
    {
        return self::mode() === 'regular' ? $netCents + (int)round($netCents * (int)config('business.vat_rate', 19) / 100) : $netCents;
    }

    /** Short note shown next to a final price. */
    public static function priceNote(): string
    {
        return match (self::mode()) {
            'regular'          => 'Gesamtpreis inkl. ' . (int)config('business.vat_rate', 19) . ' % USt.',
            'kleinunternehmer' => 'Endpreis – gemäß § 19 UStG wird keine Umsatzsteuer berechnet.',
            default            => 'Endpreis',
        };
    }

    public static function canIssue(): bool
    {
        return true;
    }

    public static function find(int $id, ?int $customerId = null): ?array
    {
        $sql = 'SELECT i.*, c.name AS customer_name, c.email AS customer_email
                FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE i.id = ?';
        $params = [$id];
        if ($customerId !== null) {
            $sql .= " AND i.customer_id = ? AND i.status <> 'draft'";
            $params[] = $customerId;
        }
        $invoice = Db::one($sql, $params);
        if (!$invoice) {
            return null;
        }
        $invoice['items'] = Db::all('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY position, id', [$id]);
        $invoice['recipient'] = $invoice['recipient_json'] ? json_decode($invoice['recipient_json'], true) : null;
        $invoice['sender'] = $invoice['sender_json'] ? json_decode($invoice['sender_json'], true) : null;
        return $invoice + self::totals($invoice);
    }

    public static function totals(array $invoice): array
    {
        $net = 0;
        foreach ($invoice['items'] as $item) {
            $net += self::lineTotal($item);
        }
        $sender = $invoice['sender'] ?? null;
        $mode = $sender['mode'] ?? ($sender ? (!empty($sender['kleinunternehmer']) ? 'kleinunternehmer' : 'regular') : self::mode());
        $rate = $mode === 'regular' ? (int)($sender['vat_rate'] ?? config('business.vat_rate', 19)) : 0;
        $vat = (int)round($net * $rate / 100);
        return [
            'net_cents' => $net, 'vat_rate' => $rate, 'vat_cents' => $vat, 'gross_cents' => $net + $vat,
            'small_business' => $mode !== 'regular', 'mode' => $mode,
        ];
    }

    public static function lineTotal(array $item): int
    {
        return (int)round((float)$item['quantity'] * (int)$item['unit_price_cents']);
    }

    public static function createDraft(int $customerId, string $title, ?int $staffId, ?int $requestId = null): int
    {
        return Db::insert(
            'INSERT INTO invoices (customer_id, title, created_by, request_id) VALUES (?, ?, ?, ?)',
            [$customerId, $title, $staffId ?: null, $requestId]
        );
    }

    /** Draft with the accepted offer as single position. */
    public static function draftFromOffer(array $request, array $offer, int $staffId): int
    {
        $title = $request['title'] !== '' ? $request['title'] : Notifier::TYPES[$request['type']];
        $id = self::createDraft((int)$request['customer_id'], $title, $staffId, (int)$request['id']);
        self::addItem($id, mb_substr($title . ' – laut Angebot', 0, 300), 1, 'Pausch.', (int)$offer['amount_cents']);
        return $id;
    }

    public static function addItem(int $invoiceId, string $description, float $qty, string $unit, int $priceCents): void
    {
        self::assertDraft($invoiceId);
        $pos = (int)Db::value('SELECT COALESCE(MAX(position), 0) + 1 FROM invoice_items WHERE invoice_id = ?', [$invoiceId]);
        Db::exec(
            'INSERT INTO invoice_items (invoice_id, position, description, quantity, unit, unit_price_cents) VALUES (?, ?, ?, ?, ?, ?)',
            [$invoiceId, $pos, $description, $qty, $unit, $priceCents]
        );
    }

    public static function removeItem(int $invoiceId, int $itemId): void
    {
        self::assertDraft($invoiceId);
        Db::exec('DELETE FROM invoice_items WHERE id = ? AND invoice_id = ?', [$itemId, $invoiceId]);
    }

    public static function updateDraft(int $invoiceId, string $title, string $serviceDate, string $notes): void
    {
        self::assertDraft($invoiceId);
        Db::exec('UPDATE invoices SET title = ?, service_date = ?, notes = ? WHERE id = ?', [$title, $serviceDate, $notes, $invoiceId]);
    }

    public static function deleteDraft(int $invoiceId): void
    {
        self::assertDraft($invoiceId);
        Db::exec("DELETE FROM invoices WHERE id = ? AND status = 'draft'", [$invoiceId]);
    }

    /**
     * Assigns a gapless number and freezes sender/recipient/total. After this the invoice is immutable;
     * corrections are only possible by cancelling it.
     */
    public static function issue(int $invoiceId): string
    {
        return Db::transaction(static function () use ($invoiceId): string {
            $invoice = self::find($invoiceId);
            if (!$invoice || $invoice['status'] !== 'draft') {
                throw new RuntimeException('Not a draft');
            }
            if (!$invoice['items']) {
                throw new RuntimeException('No items');
            }
            $mode = self::mode();
            $customer = Db::one('SELECT * FROM customers WHERE id = ?', [$invoice['customer_id']]);
            if (!$customer || ($mode !== 'hobby' && !CustomerProfile::complete($customer))) {
                throw new RuntimeException('Customer address incomplete');
            }

            $now = new DateTimeImmutable('today');
            $prefix = $mode === 'hobby' ? 'Q' : (string)config('business.invoice_prefix', 'RE');
            $series = $prefix . '-' . $now->format('Y');
            do {
                $next = (int)Db::value('SELECT last FROM invoice_series WHERE series = ?', [$series]) + 1;
                Db::exec('INSERT INTO invoice_series (series, last) VALUES (?, ?) ON CONFLICT(series) DO UPDATE SET last = excluded.last', [$series, $next]);
                $number = sprintf('%s-%04d', $series, $next);
            } while (Db::value('SELECT 1 FROM invoices WHERE number = ?', [$number]));

            $b = (array)config('business');
            $sender = [
                'name' => $b['name'] ?? '', 'owner' => $b['owner'] ?? '', 'street' => $b['street'] ?? '',
                'zip' => $b['zip'] ?? '', 'city' => $b['city'] ?? '', 'email' => $b['email'] ?? '',
                'tax_number' => $b['tax_number'] ?? '', 'vat_id' => $b['vat_id'] ?? '',
                'iban' => $b['iban'] ?? '', 'bic' => $b['bic'] ?? '', 'bank' => $b['bank'] ?? '',
                'mode' => $mode, 'kleinunternehmer' => $mode === 'kleinunternehmer', 'vat_rate' => (int)($b['vat_rate'] ?? 19),
            ];
            $recipient = [
                'name' => $customer['name'], 'company' => $customer['company'], 'street' => CustomerProfile::streetLine($customer),
                'extra' => $customer['address_extra'], 'zip' => $customer['zip'], 'city' => $customer['city'], 'country' => $customer['country'],
                'vat_id' => $customer['company'] !== '' ? $customer['vat_id'] : '',
            ];
            $totals = self::totals(['items' => $invoice['items'], 'sender' => $sender]);
            $due = $now->modify('+' . (int)($b['payment_days'] ?? 14) . ' days');

            Db::exec(
                "UPDATE invoices SET number = ?, status = 'issued', issue_date = ?, due_date = ?,
                 service_date = CASE WHEN service_date = '' THEN ? ELSE service_date END,
                 sender_json = ?, recipient_json = ?, total_cents = ? WHERE id = ? AND status = 'draft'",
                [
                    $number, $now->format('Y-m-d'), $due->format('Y-m-d'), $now->format('d.m.Y'),
                    json_encode($sender, JSON_UNESCAPED_UNICODE), json_encode($recipient, JSON_UNESCAPED_UNICODE),
                    $totals['gross_cents'], $invoiceId,
                ]
            );
            return $number;
        });
    }

    /** Prepayment: tells the customer the invoice is ready, with bank details and due date. */
    public static function notifyIssued(int $invoiceId): bool
    {
        $i = self::find($invoiceId);
        if (!$i || $i['status'] !== 'issued' || !Mailer::enabled()) {
            return false;
        }
        $s = $i['sender'] ?? [];
        $facts = [
            self::docLabel($i) => (string)$i['number'],
            'Betrag'          => money((int)$i['total_cents']),
            'Fällig bis'      => date_de($i['due_date']),
        ];
        if (!empty($s['iban'])) {
            $facts += ['Empfänger' => (string)($s['owner'] ?: $s['name']), 'IBAN' => (string)$s['iban']]
                + (!empty($s['bic']) ? ['BIC' => (string)$s['bic']] : []) + ['Verwendungszweck' => (string)$i['number']];
        }
        $lines = $i['request_id']
            ? ['deine ' . self::docLabel($i) . ' ist da. Wir arbeiten gegen Vorkasse – sobald deine Zahlung eingegangen ist, legen wir mit deinem Projekt los und geben dir Bescheid.']
            : ['deine ' . self::docLabel($i) . ' ist da. Bitte überweise den Betrag bis zum Fälligkeitsdatum.'];
        $lines[] = 'Bitte gib als Verwendungszweck die Nummer ' . $i['number'] . ' an, damit wir die Zahlung zuordnen können.';
        return Mailer::send((string)$i['customer_email'], 'Deine ' . self::docLabel($i) . ' ' . $i['number'],
            Mailer::compose((string)$i['customer_name'], $lines, self::docLabel($i) . ' ansehen', RequestService::siteUrl('/konto/rechnungen/' . $i['id']), $facts));
    }

    /** Payment received: confirms it and says when work starts (after the withdrawal period unless an early start was demanded). */
    public static function notifyPaid(int $invoiceId): bool
    {
        $i = self::find($invoiceId);
        if (!$i || $i['status'] !== 'paid' || !Mailer::enabled()) {
            return false;
        }
        $start = self::workStart($i);
        $lines = ['deine Zahlung für ' . self::docLabel($i) . ' ' . $i['number'] . ' über ' . money((int)$i['total_cents']) . ' ist eingegangen – danke!'];
        if ($i['request_id']) {
            $lines[] = $start ? 'Wie vereinbart beginnen wir nach Ablauf der Widerrufsfrist am ' . date_de($start) . ' mit deinem Projekt.' : 'Wir legen jetzt mit deinem Projekt los. Den Fortschritt siehst du jederzeit in deinem Kundenpanel.';
        }
        $url = $i['request_id'] ? RequestService::siteUrl('/konto/anfragen/' . $i['request_id']) : RequestService::siteUrl('/konto/rechnungen/' . $i['id']);
        return Mailer::send((string)$i['customer_email'], 'Zahlung eingegangen: ' . $i['number'], Mailer::compose((string)$i['customer_name'], $lines, 'Zum Kundenpanel', $url));
    }

    /** Date work may start because the withdrawal period is still running, or null if it can start now. */
    public static function workStart(array $invoice): ?string
    {
        if (empty($invoice['request_id'])) {
            return null;
        }
        $offer = RequestService::acceptedOffer((int)$invoice['request_id']);
        $consent = $offer ? Legal::consentFor((int)$offer['id']) : null;
        return $consent && !$consent['early_start'] && $consent['withdrawal_until'] > date('Y-m-d') ? (string)$consent['withdrawal_until'] : null;
    }

    public static function markPaid(int $invoiceId): void
    {
        Db::exec("UPDATE invoices SET status = 'paid', paid_at = datetime('now') WHERE id = ? AND status = 'issued'", [$invoiceId]);
    }

    public static function cancel(int $invoiceId): void
    {
        Db::exec("UPDATE invoices SET status = 'cancelled', cancelled_at = datetime('now') WHERE id = ? AND status IN ('issued','paid')", [$invoiceId]);
    }

    private static function assertDraft(int $invoiceId): void
    {
        if (Db::value('SELECT status FROM invoices WHERE id = ?', [$invoiceId]) !== 'draft') {
            throw new RuntimeException('Invoice is locked');
        }
    }
}
